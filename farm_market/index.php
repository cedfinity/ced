<?php
session_start();
require __DIR__ . '/db.php';
require_once __DIR__ . '/schema_upgrade.php';
ensureAniDirectSchema($pdo);

function runStmt(PDO &$pdo, string $sql, array $params = []): PDOStatement {
    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st;
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), '2006') || str_contains($e->getMessage(), 'MySQL server has gone away')) {
            require __DIR__ . '/db.php';
            $st = $pdo->prepare($sql);
            $st->execute($params);
            return $st;
        }
        throw $e;
    }
}

$_SESSION['cart'] = is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
$user = $_SESSION['user'] ?? null;
$isBuyer = ($user && ($user['role'] ?? 'buyer') === 'buyer');
$isFarmer = ($user && ($user['role'] ?? 'buyer') === 'farmer');

$msg = '';
$err = false;
$showBasketView = $isBuyer && (isset($_GET['basket_view']) || isset($_POST['adjust_cart'], $_POST['reorder_order']) || isset($_GET['remove'], $_GET['clear_cart']));
$checkoutSellerKey = trim((string)($_POST['checkout_seller'] ?? ''));
$openCheckout = isset($_POST['checkout']) || $checkoutSellerKey !== '';
$ordersTab = (($_GET['orders_tab'] ?? 'active') === 'history') ? 'history' : 'active';
$openOrdersModal = (isset($_GET['orders_modal']) || isset($_POST['cancel_order'], $_POST['mark_order_received']))
    && !isset($_POST['add_to_cart'], $_POST['checkout'], $_POST['checkout_seller'], $_POST['adjust_cart'], $_POST['reorder_order'], $_POST['save_avatar']);

$cats = ['All', 'Vegetables', 'Fruits', 'Leafy Greens', 'Spices & Roots', 'Cut Flowers'];
$cat = in_array($_GET['category'] ?? 'All', $cats, true) ? ($_GET['category'] ?? 'All') : 'All';
$q = trim($_GET['q'] ?? '');
$fFilter = in_array($_GET['f_status'] ?? 'All', ['All', 'Pending', 'Out for Delivery', 'Completed', 'Cancelled'], true) ? ($_GET['f_status'] ?? 'All') : 'All';

if ($user && isset($_POST['save_avatar'])) {
    $av = trim((string)($_POST['avatar_data'] ?? ''));
    if ($av === '' || preg_match('#^(https?://|data:image/(png|jpeg|webp);base64,)[A-Za-z0-9+/=._~:/?\#\[\]@!$&\'()*+,;=%-]+$#', $av)) {
        $_SESSION['user']['avatar'] = $av;
        $user = $_SESSION['user'];
        $msg = $av !== '' ? "Profile picture updated." : "Profile picture removed.";
    } else {
        $msg = "Invalid image URL or file.";
        $err = true;
    }
}

if ($isFarmer) {
    if (isset($_POST['quick_restock'])) {
        $pid = (int)($_POST['product_id'] ?? 0);
        $addKg = max(0.5, (float)($_POST['add_kg'] ?? 5));
        runStmt($pdo, "UPDATE products SET stock_kg = stock_kg + ? WHERE id = ? AND farmer_name = ?", [$addKg, $pid, $user['name']]);
        $msg = "Added +{$addKg} kg to stock.";
    }
    if (isset($_POST['set_order_status'])) {
        $oid = (int)($_POST['order_id'] ?? 0);
        $nextSt = in_array($_POST['next_status'] ?? '', ['Pending', 'Out for Delivery', 'Completed'], true) ? $_POST['next_status'] : 'Pending';
        runStmt($pdo, "UPDATE orders SET status = ? WHERE id = ?", [$nextSt, $oid]);
        $msg = "Order #{$oid} marked as {$nextSt}.";
    }
}

if ($isBuyer) {
    if (isset($_POST['cancel_order'])) {
        try {
            $oid = (int)($_POST['order_id'] ?? 0);
            $pdo->beginTransaction();
            $stO = $pdo->prepare("SELECT status FROM orders WHERE id = ? AND buyer_name = ? FOR UPDATE");
            $stO->execute([$oid, $user['name']]);
            $curStatus = $stO->fetchColumn();
            if ($curStatus !== 'Pending') throw new Exception("Order #{$oid} cannot be cancelled ({$curStatus}).");
            foreach (runStmt($pdo, "SELECT product_id, quantity_kg FROM order_items WHERE order_id = ?", [$oid])->fetchAll() as $it) {
                runStmt($pdo, "UPDATE products SET stock_kg = stock_kg + ? WHERE id = ?", [(float)$it['quantity_kg'], (int)$it['product_id']]);
            }
            runStmt($pdo, "UPDATE orders SET status = 'Cancelled', cancel_reason = 'Cancelled by buyer' WHERE id = ?", [$oid]);
            $pdo->commit();
            $msg = "Order #{$oid} cancelled.";
            $ordersTab = 'history';
            $openOrdersModal = true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $msg = $e->getMessage();
            $err = true;
            $openOrdersModal = true;
        }
    }

    if (isset($_POST['add_to_cart'])) {
        $openOrdersModal = false;
        $pid = (int)($_POST['product_id'] ?? 0);
        $qty = (float)($_POST['quantity'] ?? 0);
        $p = runStmt($pdo, "SELECT * FROM products WHERE id = ?", [$pid])->fetch();
        $cur = (float)($_SESSION['cart'][$pid]['qty'] ?? 0);
        if ($p && $qty > 0 && ($cur + $qty) <= (float)$p['stock_kg']) {
            $_SESSION['cart'][$pid] = [
                'id' => $pid,
                'name' => $p['crop_name'],
                'farmer' => trim((string)($p['farmer_name'] ?? 'Canlaon Grower')) ?: 'Canlaon Grower',
                'price' => (float)$p['price_per_kg'],
                'qty' => $cur + $qty,
                'delivery_fee' => (float)($p['delivery_fee'] ?? 0),
                'max_stock' => (float)$p['stock_kg'],
            ];
            $msg = "Added {$qty} kg of {$p['crop_name']} to your basket.";
        } else {
            $msg = "Invalid quantity or stock.";
            $err = true;
        }
    }

    if (isset($_POST['adjust_cart'])) {
        $pid = (int)($_POST['product_id'] ?? 0);
        $delta = (float)($_POST['delta'] ?? 0);
        if (isset($_SESSION['cart'][$pid])) {
            $nextQty = (float)$_SESSION['cart'][$pid]['qty'] + $delta;
            $maxStk = (float)($_SESSION['cart'][$pid]['max_stock'] ?? 9999);
            if ($nextQty <= 0) unset($_SESSION['cart'][$pid]);
            elseif ($nextQty <= $maxStk) $_SESSION['cart'][$pid]['qty'] = $nextQty;
        }
        $showBasketView = true;
    }

    if (isset($_POST['mark_order_received'])) {
        runStmt($pdo, "UPDATE orders SET status = 'Order Received' WHERE id = ? AND buyer_name = ?", [(int)($_POST['order_id'] ?? 0), $user['name']]);
        $ordersTab = 'history';
        $openOrdersModal = true;
    }

    if (isset($_POST['reorder_order'])) {
        $oid = (int)($_POST['order_id'] ?? 0);
        foreach (runStmt($pdo, "SELECT oi.product_id, oi.quantity_kg, p.crop_name, p.farmer_name, p.price_per_kg, p.stock_kg, p.delivery_fee FROM order_items oi JOIN products p ON oi.product_id = p.id JOIN orders o ON oi.order_id = o.id WHERE oi.order_id = ? AND o.buyer_name = ?", [$oid, $user['name']])->fetchAll() as $pi) {
            $want = min((float)$pi['quantity_kg'], (float)$pi['stock_kg']);
            if ($want > 0) {
                $_SESSION['cart'][(int)$pi['product_id']] = [
                    'id' => (int)$pi['product_id'],
                    'name' => $pi['crop_name'],
                    'farmer' => trim((string)($pi['farmer_name'] ?? 'Canlaon Grower')) ?: 'Canlaon Grower',
                    'price' => (float)$pi['price_per_kg'],
                    'qty' => $want,
                    'delivery_fee' => (float)($pi['delivery_fee'] ?? 0),
                    'max_stock' => (float)$pi['stock_kg'],
                ];
            }
        }
        $msg = "Reordered items from Order #{$oid}.";
        $showBasketView = true;
    }

    if (isset($_GET['remove'])) { unset($_SESSION['cart'][(int)$_GET['remove']]); header("Location: index.php?basket_view=1"); exit; }
    if (isset($_GET['clear_cart'])) { $_SESSION['cart'] = []; header("Location: index.php?basket_view=1"); exit; }

    if (isset($_POST['checkout']) && !empty($_SESSION['cart'])) {
        try {
            $pdo->beginTransaction();
            $bName = trim($_POST['buyer_name'] ?? $user['name']);
            $bContact = trim($_POST['buyer_contact'] ?? '');
            $payMethod = trim($_POST['payment_method'] ?? 'Cash on Delivery (COD)');
            $sellerAddrs = $_POST['seller_address'] ?? [];
            $sellerFulfill = $_POST['seller_fulfillment'] ?? [];
            $onlyKey = trim((string)($_POST['only_seller_key'] ?? ''));

            $grouped = [];
            foreach ($_SESSION['cart'] as $pid => $i) {
                $fName = trim((string)($i['farmer'] ?? 'Canlaon Grower')) ?: 'Canlaon Grower';
                $k = md5($fName);
                if ($onlyKey !== '' && $k !== $onlyKey) continue;
                $grouped[$fName][] = $i + ['pid' => $pid];
            }
            if (!$grouped) throw new Exception("No seller items selected for checkout.");

            $ids = [];
            $insOrder = $pdo->prepare("INSERT INTO orders (buyer_name, buyer_contact, delivery_address, total_amount, delivery_fee, payment_method, fulfillment_type) VALUES (?,?,?,?,?,?,?)");
            $si = $pdo->prepare("INSERT INTO order_items (order_id, product_id, quantity_kg, subtotal) VALUES (?,?,?,?)");
            $ss = $pdo->prepare("UPDATE products SET stock_kg = stock_kg - ? WHERE id = ? AND stock_kg >= ?");

            foreach ($grouped as $fName => $fItems) {
                $k = md5($fName);
                $addr = trim((string)($sellerAddrs[$k] ?? ''));
                if ($addr === '') throw new Exception("Delivery address required for {$fName}.");
                $mode = trim((string)($sellerFulfill[$k] ?? 'Local Delivery'));
                $sub = array_sum(array_map(fn($x) => $x['price'] * $x['qty'], $fItems));
                $fee = ($mode === 'Local Delivery') ? max(array_map(fn($x) => (float)($x['delivery_fee'] ?? 0), $fItems)) : 0.0;
                $insOrder->execute([$bName, $bContact, "[{$fName}] {$addr}", $sub + $fee, $fee, $payMethod, $mode]);
                $oid = (int)$pdo->lastInsertId();
                $ids[] = "#{$oid}";
                foreach ($fItems as $i) {
                    $lineSub = $i['price'] * $i['qty'];
                    $si->execute([$oid, $i['id'], $i['qty'], $lineSub]);
                    $ss->execute([$i['qty'], $i['id'], $i['qty']]);
                    if (!$ss->rowCount()) throw new Exception("Not enough stock for {$i['name']}.");
                    unset($_SESSION['cart'][$i['pid']]);
                }
            }
            $pdo->commit();
            $openCheckout = false;
            $checkoutSellerKey = '';
            $showBasketView = !empty($_SESSION['cart']);
            $msg = "Orders placed: " . implode(', ', $ids);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $msg = $e->getMessage();
            $err = true;
            $openCheckout = true;
            $showBasketView = true;
        }
    }

    $sql = "SELECT * FROM products WHERE stock_kg > 0";
    $params = [];
    if ($cat !== 'All') { $sql .= " AND category = ?"; $params[] = $cat; }
    if ($q !== '') { $sql .= " AND (crop_name LIKE ? OR farmer_name LIKE ? OR location LIKE ?)"; $like = "%$q%"; $params = [$like, $like, $like]; }
    $products = runStmt($pdo, $sql . " ORDER BY id DESC", $params)->fetchAll();

    $ordWhere = $ordersTab === 'history' ? "status IN ('Order Received','Cancelled')" : "status NOT IN ('Order Received','Cancelled')";
    $orders = runStmt($pdo, "SELECT * FROM orders WHERE buyer_name = ? AND $ordWhere ORDER BY id DESC LIMIT 12", [$user['name']])->fetchAll();
    $cnt = runStmt($pdo, "SELECT SUM(status NOT IN ('Order Received','Cancelled')) AS a, SUM(status IN ('Order Received','Cancelled')) AS h FROM orders WHERE buyer_name = ?", [$user['name']])->fetch() ?: ['a' => 0, 'h' => 0];
    $activeOrderCnt = (int)($cnt['a'] ?? 0);
    $historyOrderCnt = (int)($cnt['h'] ?? 0);
} elseif ($isFarmer) {
    $allFarmerProducts = runStmt($pdo, "SELECT * FROM products WHERE farmer_name = ? ORDER BY id DESC", [$user['name']])->fetchAll();
    $allFarmerOrders = runStmt($pdo, "SELECT DISTINCT o.* FROM orders o JOIN order_items oi ON oi.order_id = o.id JOIN products p ON oi.product_id = p.id WHERE p.farmer_name = ? ORDER BY o.id DESC LIMIT 25", [$user['name']])->fetchAll();
    $farmerOrders = $fFilter === 'All' ? $allFarmerOrders : array_values(array_filter($allFarmerOrders, fn($o) => ($o['status'] ?? '') === $fFilter));
    $rev = (float)(runStmt($pdo, "SELECT COALESCE(SUM(oi.subtotal), 0) FROM order_items oi JOIN orders o ON oi.order_id = o.id JOIN products p ON oi.product_id = p.id WHERE p.farmer_name = ? AND o.status IN ('Completed', 'Order Received')", [$user['name']])->fetchColumn() ?? 0);
    $stockVal = array_sum(array_map(fn($p) => (float)$p['price_per_kg'] * (float)$p['stock_kg'], $allFarmerProducts));
    $lowStockCnt = count(array_filter($allFarmerProducts, fn($p) => (float)$p['stock_kg'] <= 2));
    $activeFarmerOrders = count(array_filter($allFarmerOrders, fn($o) => !in_array($o['status'] ?? '', ['Completed', 'Order Received', 'Cancelled'], true)));
}

$cartByFarmer = [];
$basketSubtotal = 0.0;
$basketFee = 0.0;
foreach ($_SESSION['cart'] as $pid => $item) {
    $fName = trim((string)($item['farmer'] ?? 'Canlaon Grower')) ?: 'Canlaon Grower';
    $sub = (float)$item['price'] * (float)$item['qty'];
    $fee = (float)($item['delivery_fee'] ?? 0);
    if (!isset($cartByFarmer[$fName])) $cartByFarmer[$fName] = ['key' => md5($fName), 'items' => [], 'subtotal' => 0.0, 'delivery_fee' => 0.0];
    $cartByFarmer[$fName]['items'][$pid] = $item + ['subtotal' => $sub];
    $cartByFarmer[$fName]['subtotal'] += $sub;
    $cartByFarmer[$fName]['delivery_fee'] = max($cartByFarmer[$fName]['delivery_fee'], $fee);
    $basketSubtotal += $sub;
}
foreach ($cartByFarmer as $fData) $basketFee += $fData['delivery_fee'];

$modalSellers = ($checkoutSellerKey !== '')
    ? array_filter($cartByFarmer, fn($d) => $d['key'] === $checkoutSellerKey)
    : $cartByFarmer;
$modalTotal = array_sum(array_map(fn($d) => $d['subtotal'] + $d['delivery_fee'], $modalSellers));
$avatarUrl = trim((string)($user['avatar'] ?? ''));
$userInitial = strtoupper(substr(trim((string)($user['name'] ?? 'A')), 0, 1)) ?: 'A';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AniDirect Canlaon</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-stone-100 text-stone-800 min-h-screen flex flex-col">
<nav class="bg-emerald-950 text-white sticky top-0 z-40 shadow-lg border-b border-emerald-800">
    <div class="max-w-7xl mx-auto px-4 py-3 flex flex-wrap justify-between items-center gap-3">
        <a href="index.php" class="text-xl font-black tracking-tight flex items-center gap-2">
            <span>AniDirect</span>
            <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-amber-400 text-stone-950">Kanlaon</span>
        </a>
        <div class="flex items-center gap-2 text-sm">
            <?php if ($isBuyer): ?>
                <a href="index.php" class="<?php echo !$showBasketView ? 'bg-white/20 text-white' : 'text-emerald-200 hover:text-white'; ?> font-bold px-3 py-1.5 rounded-xl transition">Market</a>
                <button type="button" onclick="toggleModal('orders-drawer', true)" class="bg-white/15 hover:bg-white/25 font-bold px-3 py-1.5 rounded-xl cursor-pointer transition">Orders (<?php echo $activeOrderCnt; ?>)</button>
                <a href="?basket_view=1" class="<?php echo $showBasketView ? 'ring-2 ring-white bg-amber-300' : 'bg-amber-400 hover:bg-amber-300'; ?> text-stone-950 font-extrabold px-3.5 py-1.5 rounded-xl transition">Basket (<?php echo count($_SESSION['cart']); ?>)</a>
                <a href="logout.php" class="bg-rose-600 hover:bg-rose-700 px-3 py-1.5 rounded-xl transition">Logout</a>
            <?php elseif ($isFarmer): ?>
                <a href="farmer_portal.php" class="bg-amber-400 hover:bg-amber-300 text-stone-950 font-extrabold px-3.5 py-1.5 rounded-xl transition">Manage Harvests</a>
                <a href="logout.php" class="bg-rose-600 hover:bg-rose-700 px-3 py-1.5 rounded-xl transition">Logout</a>
            <?php else: ?>
                <a href="auth.php?tab=login" class="px-3 py-1.5 hover:text-amber-300 font-semibold">Sign In</a>
                <a href="auth.php?tab=register" class="bg-amber-400 hover:bg-amber-300 text-stone-950 font-extrabold px-4 py-1.5 rounded-xl">Sign Up</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<div id="policy-modal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
    <div class="w-full max-w-2xl bg-white rounded-2xl shadow-2xl p-5 max-h-[85vh] overflow-y-auto space-y-4 text-sm">
        <div class="flex justify-between items-center border-b pb-3">
            <h2 id="policy-title" class="font-black text-lg text-emerald-950">Policy</h2>
            <button type="button" onclick="toggleModal('policy-modal', false)" class="text-xs font-bold bg-stone-100 hover:bg-stone-200 px-2.5 py-1 rounded-lg cursor-pointer">Close &times;</button>
        </div>
        <div id="policy-body" class="text-stone-600 space-y-3 leading-relaxed text-xs sm:text-sm"></div>
    </div>
</div>

<?php if ($user): ?>
<div id="avatar-modal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl p-5 space-y-4 text-sm">
        <div class="flex justify-between items-center border-b pb-3">
            <h2 class="font-black text-lg text-emerald-950">Profile Picture</h2>
            <button type="button" onclick="toggleModal('avatar-modal', false)" class="text-xs font-bold bg-stone-100 px-2.5 py-1 rounded-lg cursor-pointer">Close &times;</button>
        </div>
        <form method="POST" class="space-y-3">
            <div class="flex items-center gap-3">
                <?php if ($avatarUrl !== ''): ?>
                    <img id="av-preview" src="<?php echo htmlspecialchars($avatarUrl); ?>" alt="" class="w-16 h-16 rounded-2xl object-cover border bg-stone-100">
                <?php else: ?>
                    <img id="av-preview" src="" alt="" class="hidden w-16 h-16 rounded-2xl object-cover border bg-stone-100">
                    <div id="av-fallback" class="w-16 h-16 rounded-2xl bg-emerald-900 text-amber-300 font-black text-xl flex items-center justify-center"><?php echo htmlspecialchars($userInitial); ?></div>
                <?php endif; ?>
                <div class="flex-1 space-y-1">
                    <label class="block text-xs font-bold text-stone-600">Upload Photo</label>
                    <input type="file" accept="image/*" onchange="handleAvatarFile(this)" class="block w-full text-xs text-stone-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-50 file:text-emerald-900 hover:file:bg-emerald-100 cursor-pointer">
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-stone-600 mb-1">Or Image URL</label>
                <input id="av-input" type="text" name="avatar_data" value="<?php echo htmlspecialchars($avatarUrl); ?>" oninput="syncAvatarUrl(this.value)" placeholder="https://example.com/photo.jpg" class="w-full px-3 py-2 border rounded-xl text-xs">
            </div>
            <div class="flex justify-between items-center gap-2 pt-2 border-t">
                <button type="button" onclick="clearAvatarInput()" class="text-xs font-bold text-rose-600 hover:underline cursor-pointer">Remove Photo</button>
                <button name="save_avatar" class="bg-emerald-800 hover:bg-emerald-900 text-white font-bold px-5 py-2 rounded-xl text-xs cursor-pointer">Save Profile Picture</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if (!$user): ?>
<main class="max-w-7xl mx-auto px-4 py-6 space-y-6 flex-1 w-full">
    <section class="relative overflow-hidden rounded-3xl bg-gradient-to-b from-sky-950 via-emerald-950 to-emerald-900 text-white shadow-xl border border-emerald-800/70">
        <div class="grid lg:grid-cols-12 gap-6 items-center p-6 sm:p-8">
            <div class="lg:col-span-6 space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-[11px] font-extrabold uppercase tracking-wider bg-amber-400 text-stone-950 px-3 py-0.5 rounded-full">Mount Kanlaon Foothills</span>
                    <span class="text-xs text-emerald-200 font-semibold">Canlaon City &middot; Volcanic Rich Soil</span>
                </div>
                <h1 class="text-3xl sm:text-4xl font-black leading-tight">Where Kanlaon's Slopes Meet Local Tables</h1>
                <p class="text-emerald-100/90 text-sm">Cool highland breezes and mineral-rich volcanic soil around Mount Kanlaon nurture crisp greens, root crops, fruits, and blooms. Explore a barangay zone or test a harvest estimate below.</p>
                <div class="flex flex-wrap gap-3 pt-1">
                    <a href="auth.php?tab=login" class="bg-amber-400 hover:bg-amber-300 text-stone-950 font-extrabold px-5 py-2.5 rounded-xl text-sm shadow">Sign In to Marketplace</a>
                    <a href="auth.php?tab=register" class="bg-white/15 hover:bg-white/25 text-white font-bold px-5 py-2.5 rounded-xl text-sm border border-white/15">Register Account</a>
                </div>
            </div>

            <div class="lg:col-span-6 bg-black/25 border border-white/10 rounded-2xl p-3 space-y-2">
                <div class="flex justify-between items-center px-1 text-[11px]">
                    <span class="font-bold text-amber-300 uppercase tracking-wider">Interactive Kanlaon Ridge Map</span>
                    <span class="text-emerald-200">Click a marker</span>
                </div>
                <svg viewBox="0 0 600 225" class="w-full h-48 sm:h-52 rounded-xl overflow-hidden bg-gradient-to-b from-sky-900/70 via-teal-900/50 to-emerald-950">
                    <circle cx="485" cy="46" r="20" fill="#fbbf24" opacity="0.22"/><circle cx="485" cy="46" r="12" fill="#fcd34d" opacity="0.85"/>
                    <path d="M0 152 Q110 92 215 142 T430 138 T600 122 L600 225 L0 225 Z" fill="#065f46" opacity="0.45"/>
                    <path d="M125 182 L278 44 Q296 30 314 44 L468 182 Z" fill="#064e3b"/>
                    <path d="M278 44 Q296 30 314 44 L332 62 Q310 70 296 61 Q280 71 262 60 Z" fill="#d1fae5" opacity="0.75"/>
                    <path d="M296 28 Q306 16 320 13" stroke="#fde68a" stroke-width="2" stroke-linecap="round" fill="none" opacity="0.6"/>
                    <path d="M0 172 Q160 150 310 175 T600 162 L600 225 L0 225 Z" fill="#022c22"/>
                    <path d="M0 195 Q190 180 360 198 T600 188 L600 225 L0 225 Z" fill="#047857" opacity="0.55"/>
                    <?php foreach ([
                        ['malaiba', 215, 140, 126, '#fbbf24', 'Malaiba', '#fef3c7'],
                        ['pula', 378, 136, 122, '#fbbf24', 'Pula', '#fef3c7'],
                        ['bucalan', 135, 178, 196, '#34d399', 'Bucalan', '#d1fae5'],
                        ['masulog', 455, 176, 194, '#34d399', 'Masulog', '#d1fae5'],
                    ] as [$zk, $cx, $cy, $ty, $col, $lbl, $tcol]): ?>
                        <g class="cursor-pointer" onclick="selectZone('<?php echo $zk; ?>')">
                            <circle cx="<?php echo $cx; ?>" cy="<?php echo $cy; ?>" r="13" fill="<?php echo $col; ?>" opacity="0.28"/>
                            <circle cx="<?php echo $cx; ?>" cy="<?php echo $cy; ?>" r="6" fill="<?php echo $col; ?>" stroke="#022c22" stroke-width="2"/>
                            <text x="<?php echo $cx; ?>" y="<?php echo $ty; ?>" text-anchor="middle" fill="<?php echo $tcol; ?>" font-size="10" font-weight="800"><?php echo $lbl; ?></text>
                        </g>
                    <?php endforeach; ?>
                </svg>
                <div class="bg-emerald-950/90 border border-emerald-700/70 rounded-xl p-3 flex flex-wrap justify-between items-center gap-2 text-xs">
                    <div>
                        <span id="zone-badge" class="font-extrabold text-amber-300 uppercase">Brgy. Malaiba</span>
                        <p id="zone-desc" class="text-emerald-100 mt-0.5">Cool upper-slope plots known for crisp highland greens, brassicas, and morning mist harvests.</p>
                    </div>
                    <div class="flex gap-1">
                        <?php foreach (['malaiba' => 'Malaiba', 'pula' => 'Pula', 'bucalan' => 'Bucalan', 'masulog' => 'Masulog'] as $zk => $zl): ?>
                            <button type="button" onclick="selectZone('<?php echo $zk; ?>')" class="px-2 py-1 rounded-lg bg-white/10 hover:bg-white/20 font-bold cursor-pointer"><?php echo $zl; ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="grid lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 bg-white rounded-3xl border shadow-xs p-6 space-y-4">
            <div class="flex justify-between items-center border-b pb-3">
                <div><span class="text-[11px] font-bold uppercase text-emerald-800">Interactive Preview</span><h2 class="font-black text-xl">Harvest &amp; Fulfillment Estimator</h2></div>
                <span class="text-xs font-bold bg-emerald-50 text-emerald-900 border border-emerald-200 px-3 py-1 rounded-full">Canlaon Rates</span>
            </div>
            <div class="grid sm:grid-cols-3 gap-3 text-xs">
                <div>
                    <label class="block font-bold text-stone-600 mb-1">Produce Type</label>
                    <select id="sim-crop" onchange="updateSim()" class="w-full px-3 py-2 rounded-xl border bg-stone-50 font-semibold">
                        <option value="85|25|Highland Leafy Greens">Leafy Greens (~₱85/kg)</option>
                        <option value="70|30|Volcanic Root Crops">Spices &amp; Roots (~₱70/kg)</option>
                        <option value="110|25|Slope Vegetables">Vegetables (~₱110/kg)</option>
                        <option value="130|35|Kanlaon Fruits">Fruits (~₱130/kg)</option>
                        <option value="150|40|Cut Flowers">Cut Flowers (~₱150/bundle)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-stone-600 mb-1">Quantity: <span id="sim-kg-label" class="text-emerald-900 font-black">3.0</span></label>
                    <input id="sim-kg" type="range" min="0.5" max="25" step="0.5" value="3" oninput="updateSim()" class="w-full accent-emerald-800 mt-2 cursor-pointer">
                </div>
                <div>
                    <label class="block font-bold text-stone-600 mb-1">Fulfillment Mode</label>
                    <select id="sim-mode" onchange="updateSim()" class="w-full px-3 py-2 rounded-xl border bg-stone-50 font-semibold">
                        <option value="delivery">Local Delivery (Seller Fee)</option>
                        <option value="meetup">Canlaon Market Meetup (₱0)</option>
                        <option value="pickup">Farm Pickup (₱0)</option>
                    </select>
                </div>
            </div>
            <div class="bg-stone-50 border rounded-2xl p-4 flex flex-wrap justify-between items-center gap-4">
                <div class="space-y-0.5 text-xs">
                    <p id="sim-title" class="font-black text-sm text-emerald-950"></p>
                    <p id="sim-breakdown" class="text-stone-600"></p>
                    <p class="text-[11px] text-amber-800 font-semibold">Orders marked Out for Delivery are locked from cancellation.</p>
                </div>
                <div class="text-right"><p class="text-[11px] font-bold uppercase text-stone-400">Estimated Total</p><p id="sim-total" class="text-2xl font-black text-emerald-900"></p></div>
            </div>
            <div class="flex flex-wrap justify-between items-center gap-3 pt-1">
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" onclick="setSimPreset(1,'delivery')" class="text-xs font-bold px-3 py-1 rounded-full bg-stone-100 hover:bg-emerald-100 cursor-pointer">1 kg Trial</button>
                    <button type="button" onclick="setSimPreset(5,'delivery')" class="text-xs font-bold px-3 py-1 rounded-full bg-stone-100 hover:bg-emerald-100 cursor-pointer">5 kg Family</button>
                    <button type="button" onclick="setSimPreset(15,'meetup')" class="text-xs font-bold px-3 py-1 rounded-full bg-stone-100 hover:bg-emerald-100 cursor-pointer">15 kg Meetup</button>
                </div>
                <a href="auth.php?tab=login" class="bg-emerald-800 hover:bg-emerald-900 text-white font-bold px-4 py-2 rounded-xl text-xs">Proceed to Live Market &rarr;</a>
            </div>
        </div>

        <div class="lg:col-span-5 bg-white rounded-3xl border shadow-xs p-6 flex flex-col justify-between space-y-4">
            <div class="space-y-3">
                <span class="text-[11px] font-bold uppercase text-teal-800">Built for Canlaon</span>
                <h2 class="font-black text-xl">Why Local Trade Works Here</h2>
                <div class="space-y-2.5 text-xs">
                    <div class="p-3 rounded-2xl bg-emerald-50/70 border border-emerald-200/70"><b class="text-emerald-950">Volcanic Soil &amp; Elevation</b><p class="text-stone-600 mt-0.5">Kanlaon's mineral-rich slopes and cooler microclimates support flavorful crops and blooms.</p></div>
                    <div class="p-3 rounded-2xl bg-amber-50/70 border border-amber-200/70"><b class="text-amber-950">Dedicated Basket &amp; Per-Seller Checkout</b><p class="text-stone-600 mt-0.5">Check out one seller row on its own or combine all sellers in one go.</p></div>
                    <div class="p-3 rounded-2xl bg-stone-50 border"><b class="text-stone-900">Clear Order Lifecycle</b><p class="text-stone-600 mt-0.5">Track orders from <i>Pending</i> to <i>Out for Delivery</i>, <i>Completed</i>, and <i>Order Received</i>.</p></div>
                </div>
            </div>
            <div class="pt-3 border-t flex justify-between items-center text-xs"><span class="text-stone-500">Are you a Canlaon grower?</span><a href="auth.php?tab=register" class="font-extrabold text-emerald-900 hover:underline">Open Grower Account &rarr;</a></div>
        </div>
    </section>
</main>

<?php elseif ($isFarmer): ?>
<main class="max-w-7xl mx-auto px-4 py-6 space-y-6 flex-1 w-full">
    <div class="bg-gradient-to-r from-emerald-950 via-emerald-900 to-teal-900 text-white rounded-3xl p-6 shadow-md flex flex-wrap justify-between items-center gap-4 border border-emerald-800/70">
        <div class="flex items-center gap-4">
            <button type="button" onclick="toggleModal('avatar-modal', true)" title="Change profile picture" class="relative w-16 h-16 rounded-2xl shrink-0 cursor-pointer group focus:outline-none">
                <?php if ($avatarUrl !== ''): ?>
                    <img src="<?php echo htmlspecialchars($avatarUrl); ?>" alt="" class="w-16 h-16 rounded-2xl object-cover border-2 border-amber-400">
                <?php else: ?>
                    <div class="w-16 h-16 rounded-2xl bg-white/15 border border-amber-400/70 text-amber-300 font-black text-2xl flex items-center justify-center"><?php echo htmlspecialchars($userInitial); ?></div>
                <?php endif; ?>
                <span class="absolute -bottom-1 -right-1 w-6 h-6 rounded-full bg-amber-400 text-stone-950 font-black text-sm flex items-center justify-center shadow ring-2 ring-emerald-950 group-hover:scale-105 transition">+</span>
            </button>
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2"><span class="text-[11px] font-bold uppercase bg-amber-400 text-stone-950 px-2.5 py-0.5 rounded-full">Kanlaon Grower Studio</span><span class="text-xs text-emerald-200"><?php echo htmlspecialchars($user['location'] ?? 'Canlaon City'); ?></span></div>
                <h1 class="text-2xl sm:text-3xl font-black">Mabuhay, <?php echo htmlspecialchars($user['name']); ?></h1>
                <p class="text-xs sm:text-sm text-emerald-100/90">Quick-restock crops, track harvest value, and move orders through delivery.</p>
            </div>
        </div>
        <a href="farmer_portal.php" class="bg-amber-400 hover:bg-amber-300 text-stone-950 font-extrabold px-4 py-2.5 rounded-xl text-sm shadow">Full Harvest Manager &rarr;</a>
    </div>

    <?php if ($msg): ?><div class="p-3 rounded-xl text-sm font-semibold <?php echo $err ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900 border border-emerald-200'; ?>"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
        <div class="bg-white rounded-2xl border p-4 shadow-xs"><p class="text-[11px] font-bold uppercase text-stone-400">Completed Sales</p><p class="text-2xl font-black text-emerald-900 mt-1">&#8369;<?php echo number_format($rev, 2); ?></p></div>
        <div class="bg-white rounded-2xl border p-4 shadow-xs"><p class="text-[11px] font-bold uppercase text-stone-400">Stock Value</p><p class="text-2xl font-black text-teal-800 mt-1">&#8369;<?php echo number_format($stockVal, 2); ?></p></div>
        <div class="bg-white rounded-2xl border p-4 shadow-xs"><p class="text-[11px] font-bold uppercase text-stone-400">Active Orders</p><p class="text-2xl font-black text-amber-600 mt-1"><?php echo $activeFarmerOrders; ?></p></div>
        <div class="bg-white rounded-2xl border p-4 shadow-xs"><p class="text-[11px] font-bold uppercase text-stone-400">Low / Empty Stock</p><p class="text-2xl font-black <?php echo $lowStockCnt ? 'text-rose-600' : 'text-emerald-800'; ?> mt-1"><?php echo $lowStockCnt; ?> crop(s)</p></div>
    </div>

    <div class="grid lg:grid-cols-12 gap-6">
        <section class="lg:col-span-7 bg-white rounded-2xl border shadow-xs p-5 space-y-4">
            <div class="flex justify-between items-center border-b pb-3">
                <h2 class="font-black text-lg">My Crops (<?php echo count($allFarmerProducts); ?>)</h2>
                <a href="farmer_portal.php" class="text-xs font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-900 border border-emerald-200 px-3 py-1.5 rounded-xl">+ Add / Edit Crop</a>
            </div>
            <div class="grid sm:grid-cols-2 gap-3.5">
                <?php foreach ($allFarmerProducts as $fp): $stk = (float)$fp['stock_kg']; ?>
                    <div class="border rounded-2xl overflow-hidden bg-stone-50 flex flex-col justify-between hover:border-emerald-300 transition">
                        <div>
                            <div class="relative">
                                <img src="<?php echo htmlspecialchars($fp['image_url']); ?>" alt="" class="w-full h-28 object-cover bg-stone-200">
                                <span class="absolute top-2 right-2 text-[10px] font-extrabold px-2 py-0.5 rounded-full <?php echo $stk <= 0 ? 'bg-rose-600 text-white' : ($stk <= 2 ? 'bg-amber-400 text-stone-950' : 'bg-emerald-900/90 text-white'); ?>"><?php echo number_format($stk, 1); ?> kg</span>
                            </div>
                            <div class="p-3 space-y-0.5">
                                <p class="text-[10px] font-bold uppercase text-emerald-800"><?php echo htmlspecialchars($fp['location']); ?></p>
                                <h3 class="font-extrabold text-sm"><?php echo htmlspecialchars($fp['crop_name']); ?></h3>
                                <p class="text-sm font-black text-emerald-900">&#8369;<?php echo number_format((float)$fp['price_per_kg'], 2); ?>/kg <span class="text-[11px] font-normal text-stone-500">&middot; Fee &#8369;<?php echo number_format((float)($fp['delivery_fee'] ?? 0), 2); ?></span></p>
                            </div>
                        </div>
                        <form method="POST" class="px-3 py-2 bg-white border-t flex items-center gap-1.5 text-xs">
                            <input type="hidden" name="product_id" value="<?php echo (int)$fp['id']; ?>">
                            <input type="number" name="add_kg" step="0.5" min="0.5" value="5" class="w-16 px-2 py-1 border rounded-lg">
                            <button name="quick_restock" class="flex-1 bg-emerald-800 hover:bg-emerald-900 text-white font-bold py-1.5 rounded-lg cursor-pointer">+ Restock</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="lg:col-span-5 bg-white rounded-2xl border shadow-xs p-5 space-y-4">
            <div class="flex justify-between items-center gap-2 border-b pb-3">
                <h2 class="font-black text-lg">Orders (<?php echo count($farmerOrders); ?>)</h2>
                <form method="GET">
                    <select name="f_status" onchange="this.form.submit()" class="text-xs font-bold px-2.5 py-1.5 rounded-xl border bg-stone-50 cursor-pointer">
                        <?php foreach (['All', 'Pending', 'Out for Delivery', 'Completed', 'Cancelled'] as $fs): ?>
                            <option value="<?php echo $fs; ?>" <?php echo $fFilter === $fs ? 'selected' : ''; ?>><?php echo $fs; ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <?php if (!$farmerOrders): ?>
                <p class="text-sm text-stone-500 py-8 text-center">No orders in this filter.</p>
            <?php else: ?>
                <div class="space-y-2.5">
                    <?php foreach ($farmerOrders as $fo): $st = $fo['status'] ?? 'Pending'; $oid = (int)$fo['id']; ?>
                        <div class="border rounded-xl p-3 bg-stone-50 text-xs space-y-2">
                            <div class="flex justify-between items-center">
                                <b>#<?php echo $oid; ?> &middot; <?php echo htmlspecialchars($fo['buyer_name']); ?></b>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?php echo $st === 'Out for Delivery' ? 'bg-amber-100 text-amber-950' : ($st === 'Cancelled' ? 'bg-rose-100 text-rose-900' : 'bg-emerald-100 text-emerald-900'); ?>"><?php echo htmlspecialchars($st); ?></span>
                            </div>
                            <p class="text-stone-600"><?php echo htmlspecialchars($fo['fulfillment_type'] ?? 'Local Delivery'); ?> &middot; <b>&#8369;<?php echo number_format((float)$fo['total_amount'], 2); ?></b></p>
                            <p class="text-stone-500 truncate"><?php echo htmlspecialchars($fo['delivery_address'] ?? ''); ?></p>
                            <?php if ($st !== 'Cancelled'): ?>
                                <form method="POST" class="flex gap-1.5 pt-1">
                                    <input type="hidden" name="order_id" value="<?php echo $oid; ?>">
                                    <input type="hidden" name="next_status" value="<?php echo $st === 'Pending' ? 'Out for Delivery' : 'Completed'; ?>">
                                    <?php if ($st === 'Pending'): ?><button name="set_order_status" class="bg-amber-400 hover:bg-amber-300 text-stone-950 font-bold px-2.5 py-1 rounded-lg cursor-pointer">Mark Out for Delivery</button>
                                    <?php elseif ($st === 'Out for Delivery'): ?><button name="set_order_status" class="bg-emerald-700 hover:bg-emerald-800 text-white font-bold px-2.5 py-1 rounded-lg cursor-pointer">Mark Completed</button><?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<?php else: ?>
<div id="orders-drawer" class="<?php echo $openOrdersModal ? '' : 'hidden'; ?> fixed inset-0 z-50 bg-black/50 flex justify-end">
    <div class="w-full max-w-lg bg-white h-full p-5 overflow-y-auto space-y-4">
        <div class="flex justify-between items-center border-b pb-3"><h2 class="font-black text-lg">My Orders</h2><button type="button" onclick="toggleModal('orders-drawer', false)" class="text-xs font-bold bg-stone-100 px-2.5 py-1 rounded-lg cursor-pointer">Close &times;</button></div>
        <?php if ($msg && $openOrdersModal): ?><div class="p-2.5 rounded-xl text-xs font-bold <?php echo $err ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900'; ?>"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
        <div class="grid grid-cols-2 gap-2 bg-stone-100 p-1 rounded-xl text-xs font-bold">
            <a href="?orders_modal=1&orders_tab=active" class="text-center py-1.5 rounded-lg <?php echo $ordersTab === 'active' ? 'bg-emerald-800 text-white' : ''; ?>">Active (<?php echo $activeOrderCnt; ?>)</a>
            <a href="?orders_modal=1&orders_tab=history" class="text-center py-1.5 rounded-lg <?php echo $ordersTab === 'history' ? 'bg-emerald-800 text-white' : ''; ?>">History (<?php echo $historyOrderCnt; ?>)</a>
        </div>
        <?php foreach ($orders as $o): $oid = (int)$o['id']; $st = $o['status'] ?? 'Pending'; ?>
            <div class="border rounded-xl p-3 space-y-2 text-xs bg-stone-50">
                <div class="flex justify-between gap-2"><div><b>Order #<?php echo $oid; ?> &middot; <?php echo htmlspecialchars($st); ?></b><p class="text-stone-500 mt-0.5"><?php echo htmlspecialchars($o['delivery_address'] ?? ''); ?></p></div><b>&#8369;<?php echo number_format((float)$o['total_amount'], 2); ?></b></div>
                <div class="flex flex-wrap justify-between items-center gap-2 pt-1">
                    <?php if ($st === 'Pending'): ?>
                        <form method="POST" class="inline" onsubmit="return confirm('Cancel Order #<?php echo $oid; ?>?');"><input type="hidden" name="order_id" value="<?php echo $oid; ?>"><button name="cancel_order" class="bg-red-100 text-red-900 font-bold px-2.5 py-1 rounded cursor-pointer">Cancel Order</button></form>
                    <?php elseif ($st === 'Out for Delivery'): ?>
                        <span class="font-bold text-amber-900 bg-amber-100 border border-amber-300 px-2.5 py-1 rounded">Out for Delivery &mdash; cannot be cancelled</span>
                    <?php endif; ?>
                    <div class="flex gap-2">
                        <?php if ($st === 'Completed'): ?><form method="POST" class="inline"><input type="hidden" name="order_id" value="<?php echo $oid; ?>"><button name="mark_order_received" class="bg-emerald-700 text-white font-bold px-2.5 py-1 rounded cursor-pointer">Order Received</button></form><?php endif; ?>
                        <form method="POST" class="inline"><input type="hidden" name="order_id" value="<?php echo $oid; ?>"><button name="reorder_order" class="bg-white border border-emerald-300 text-emerald-900 font-bold px-2.5 py-1 rounded cursor-pointer">Reorder</button></form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<div id="checkout-modal" class="<?php echo $openCheckout ? '' : 'hidden'; ?> fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
    <div class="w-full max-w-2xl bg-white rounded-2xl shadow-2xl p-5 max-h-[90vh] overflow-y-auto space-y-4">
        <div class="flex justify-between items-center border-b pb-3">
            <h2 class="font-black text-lg"><?php echo $checkoutSellerKey !== '' ? 'Single-Seller Checkout' : 'Checkout All Sellers'; ?></h2>
            <button type="button" onclick="toggleModal('checkout-modal', false)" class="text-xs font-bold bg-stone-100 px-2.5 py-1 rounded-lg cursor-pointer">Close &times;</button>
        </div>
        <?php if ($msg && $openCheckout): ?><div class="p-2.5 rounded-xl text-xs font-bold <?php echo $err ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900'; ?>"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
        <?php if ($modalSellers): ?>
            <form method="POST" class="space-y-4 text-sm">
                <input type="hidden" name="only_seller_key" value="<?php echo htmlspecialchars($checkoutSellerKey); ?>">
                <div class="grid sm:grid-cols-2 gap-3">
                    <input type="text" name="buyer_name" required value="<?php echo htmlspecialchars($user['name']); ?>" placeholder="Full name" class="px-3 py-2 border rounded-xl">
                    <input type="text" name="buyer_contact" required placeholder="Contact number" class="px-3 py-2 border rounded-xl">
                </div>
                <div class="space-y-3">
                    <?php foreach ($modalSellers as $fName => $fData): $k = $fData['key']; ?>
                        <div class="border rounded-xl p-3 bg-stone-50 space-y-2 text-xs">
                            <div class="flex justify-between font-bold"><span><?php echo htmlspecialchars($fName); ?></span><span>Subtotal &#8369;<?php echo number_format($fData['subtotal'], 2); ?> &middot; Fee &#8369;<?php echo number_format($fData['delivery_fee'], 2); ?></span></div>
                            <select name="seller_fulfillment[<?php echo $k; ?>]" class="w-full px-2.5 py-1.5 border rounded-xl bg-white">
                                <option value="Local Delivery">Local Delivery (+&#8369;<?php echo number_format($fData['delivery_fee'], 2); ?>)</option>
                                <option value="Canlaon Market Meetup">Canlaon Market Meetup (Free)</option>
                                <option value="Farm Pickup">Farm Pickup (Free)</option>
                            </select>
                            <input type="text" name="seller_address[<?php echo $k; ?>]" required value="<?php echo htmlspecialchars($user['location'] ?? ''); ?>" placeholder="Delivery address for <?php echo htmlspecialchars($fName); ?>" class="w-full px-2.5 py-1.5 border rounded-xl bg-white">
                        </div>
                    <?php endforeach; ?>
                </div>
                <select name="payment_method" class="w-full px-3 py-2 border rounded-xl bg-white"><option>Cash on Delivery (COD)</option><option>Cash on Pickup</option><option>GCash</option><option>Maya</option></select>
                <div class="flex justify-between items-center border-t pt-3 font-black text-base"><span><?php echo $checkoutSellerKey !== '' ? 'Seller Checkout Total' : 'Combined Total'; ?></span><span class="text-emerald-900">&#8369;<?php echo number_format($modalTotal, 2); ?></span></div>
                <button name="checkout" class="w-full bg-amber-600 hover:bg-amber-700 text-white font-bold py-2.5 rounded-xl cursor-pointer">Place Order</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<main class="max-w-7xl mx-auto px-4 py-6 space-y-6 flex-1 w-full">
    <div class="bg-gradient-to-r from-emerald-950 via-emerald-900 to-teal-900 text-white rounded-3xl p-6 shadow-md flex flex-wrap justify-between items-center gap-4 border border-emerald-800/70">
        <div class="flex items-center gap-4">
            <button type="button" onclick="toggleModal('avatar-modal', true)" title="Change profile picture" class="relative w-16 h-16 rounded-2xl shrink-0 cursor-pointer group focus:outline-none">
                <?php if ($avatarUrl !== ''): ?>
                    <img src="<?php echo htmlspecialchars($avatarUrl); ?>" alt="" class="w-16 h-16 rounded-2xl object-cover border-2 border-amber-400">
                <?php else: ?>
                    <div class="w-16 h-16 rounded-2xl bg-white/15 border border-amber-400/70 text-amber-300 font-black text-2xl flex items-center justify-center"><?php echo htmlspecialchars($userInitial); ?></div>
                <?php endif; ?>
                <span class="absolute -bottom-1 -right-1 w-6 h-6 rounded-full bg-amber-400 text-stone-950 font-black text-sm flex items-center justify-center shadow ring-2 ring-emerald-950 group-hover:scale-105 transition">+</span>
            </button>
            <div>
                <span class="text-[11px] font-bold uppercase bg-amber-400 text-stone-950 px-2.5 py-0.5 rounded-full"><?php echo $showBasketView ? 'Dedicated Basket Interface' : 'Kanlaon Highland Picks'; ?></span>
                <h1 class="text-2xl sm:text-3xl font-black mt-1"><?php echo $showBasketView ? 'Your Seller Basket' : 'Fresh Harvests for ' . htmlspecialchars($user['name']); ?></h1>
                <p class="text-xs sm:text-sm text-emerald-100/90"><?php echo $showBasketView ? 'Each seller has their own row with item controls, seller total, and individual checkout.' : 'Direct from Canlaon growers · Open Basket in the top bar when ready to review'; ?></p>
            </div>
        </div>
        <?php if ($showBasketView): ?>
            <a href="index.php" class="bg-white/15 hover:bg-white/25 text-white font-bold px-4 py-2.5 rounded-xl text-sm border border-white/15">&larr; Back to Market</a>
        <?php else: ?>
            <a href="?basket_view=1" class="bg-amber-400 hover:bg-amber-300 text-stone-950 font-extrabold px-4 py-2.5 rounded-xl text-sm shadow">Open Basket (<?php echo count($_SESSION['cart']); ?>)</a>
        <?php endif; ?>
    </div>

    <?php if ($msg && !$openOrdersModal && !$openCheckout): ?>
        <div class="p-3 rounded-xl text-sm font-semibold flex flex-wrap justify-between items-center gap-2 <?php echo $err ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900'; ?>">
            <span><?php echo htmlspecialchars($msg); ?></span>
            <?php if (!$err && !$showBasketView && $_SESSION['cart']): ?><a href="?basket_view=1" class="underline font-extrabold text-xs">View Basket &rarr;</a><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($showBasketView): ?>
        <section class="bg-white rounded-3xl border shadow-xs p-6 space-y-4">
            <div class="flex flex-wrap justify-between items-center gap-2 border-b pb-3">
                <h2 class="font-extrabold text-xl">Seller Rows (<?php echo count($cartByFarmer); ?> farmer(s))</h2>
                <div class="flex gap-3 text-xs font-bold">
                    <a href="index.php" class="text-emerald-800 hover:underline">Continue Browsing</a>
                    <?php if ($_SESSION['cart']): ?><a href="?clear_cart=1" class="text-rose-600 hover:underline">Clear Basket</a><?php endif; ?>
                </div>
            </div>
            <?php if (!$_SESSION['cart']): ?>
                <div class="py-10 text-center space-y-3">
                    <p class="text-sm text-stone-500">Your basket is currently empty.</p>
                    <a href="index.php" class="inline-block bg-emerald-800 text-white font-bold px-4 py-2 rounded-xl text-xs">Browse Canlaon Harvests</a>
                </div>
            <?php else: ?>
                <div class="space-y-3.5">
                    <?php foreach ($cartByFarmer as $fName => $fData): $sellerTotal = $fData['subtotal'] + $fData['delivery_fee']; ?>
                        <div class="border rounded-2xl p-4 bg-stone-50 flex flex-col lg:flex-row justify-between gap-4">
                            <div class="flex-1 space-y-2">
                                <div class="flex items-center gap-2">
                                    <span class="text-[10px] font-bold uppercase bg-emerald-100 text-emerald-900 px-2 py-0.5 rounded-full">Seller Row</span>
                                    <h3 class="font-black text-base text-stone-900"><?php echo htmlspecialchars($fName); ?></h3>
                                </div>
                                <div class="divide-y bg-white rounded-xl border px-3">
                                    <?php foreach ($fData['items'] as $pid => $i): ?>
                                        <div class="flex flex-wrap justify-between items-center gap-2 text-sm py-2">
                                            <div><b><?php echo htmlspecialchars($i['name']); ?></b> <span class="text-xs text-stone-500">(&#8369;<?php echo number_format($i['price'], 2); ?>/kg)</span></div>
                                            <div class="flex items-center gap-1.5">
                                                <form method="POST" class="inline"><input type="hidden" name="product_id" value="<?php echo $pid; ?>"><input type="hidden" name="delta" value="-0.5"><button name="adjust_cart" class="w-6 h-6 rounded bg-stone-100 hover:bg-stone-200 border font-bold text-xs cursor-pointer">-</button></form>
                                                <span class="text-xs font-bold px-1"><?php echo $i['qty']; ?> kg</span>
                                                <form method="POST" class="inline"><input type="hidden" name="product_id" value="<?php echo $pid; ?>"><input type="hidden" name="delta" value="0.5"><button name="adjust_cart" class="w-6 h-6 rounded bg-stone-100 hover:bg-stone-200 border font-bold text-xs cursor-pointer">+</button></form>
                                                <b class="text-xs ml-1">&#8369;<?php echo number_format($i['subtotal'], 2); ?></b>
                                                <a href="?remove=<?php echo $pid; ?>" class="text-rose-600 text-xs font-bold ml-1">&times;</a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="lg:w-64 bg-white border rounded-2xl p-3.5 flex flex-col justify-between text-xs space-y-2.5 shrink-0">
                                <div class="space-y-1">
                                    <div class="flex justify-between text-stone-600"><span>Items Subtotal</span><b>&#8369;<?php echo number_format($fData['subtotal'], 2); ?></b></div>
                                    <div class="flex justify-between text-stone-600"><span>Local Delivery Fee</span><b>&#8369;<?php echo number_format($fData['delivery_fee'], 2); ?></b></div>
                                </div>
                                <div class="space-y-2 pt-2 border-t">
                                    <div class="flex justify-between font-black text-sm text-emerald-950"><span>Seller Total</span><span>&#8369;<?php echo number_format($sellerTotal, 2); ?></span></div>
                                    <form method="POST">
                                        <input type="hidden" name="checkout_seller" value="<?php echo htmlspecialchars($fData['key']); ?>">
                                        <button class="w-full bg-emerald-800 hover:bg-emerald-900 text-white font-bold py-1.5 rounded-xl text-xs cursor-pointer">Checkout This Seller</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="flex flex-wrap justify-between items-center gap-4 border-t pt-4">
                    <div class="text-sm"><span class="text-stone-600">Combined Total:</span><b class="text-xl text-emerald-900 ml-1">&#8369;<?php echo number_format($basketSubtotal + $basketFee, 2); ?></b></div>
                    <form method="POST">
                        <button name="checkout" class="bg-amber-600 hover:bg-amber-700 text-white font-bold px-6 py-2.5 rounded-xl text-sm cursor-pointer">Proceed to Checkout All</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <form method="GET" class="bg-white p-3.5 rounded-2xl border shadow-xs flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-1.5">
                <?php foreach ($cats as $c): ?>
                    <a href="?category=<?php echo urlencode($c); ?>&q=<?php echo urlencode($q); ?>" class="px-3 py-1.5 rounded-full text-xs font-bold <?php echo $cat === $c ? 'bg-emerald-800 text-white' : 'bg-stone-100 hover:bg-stone-200'; ?>"><?php echo htmlspecialchars($c); ?></a>
                <?php endforeach; ?>
            </div>
            <div class="flex gap-2">
                <input type="text" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="Search crop, grower, barangay..." class="px-3 py-1.5 border rounded-xl text-xs">
                <button class="bg-emerald-800 hover:bg-emerald-900 text-white font-bold px-3.5 py-1.5 rounded-xl text-xs cursor-pointer">Search</button>
            </div>
        </form>

        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
            <?php foreach ($products as $p): ?>
                <div class="bg-white rounded-2xl border shadow-xs overflow-hidden flex flex-col justify-between hover:border-emerald-400 transition">
                    <div>
                        <img src="<?php echo htmlspecialchars($p['image_url']); ?>" alt="" class="w-full h-36 object-cover bg-stone-100">
                        <div class="p-3.5 space-y-1">
                            <p class="text-[11px] font-bold text-emerald-800 truncate"><?php echo htmlspecialchars($p['farmer_name']); ?> &middot; <?php echo htmlspecialchars($p['location']); ?></p>
                            <h3 class="font-extrabold text-sm truncate"><?php echo htmlspecialchars($p['crop_name']); ?></h3>
                            <p class="text-base font-black text-emerald-900">&#8369;<?php echo number_format((float)$p['price_per_kg'], 2); ?><span class="text-xs font-normal text-stone-500">/kg</span></p>
                            <p class="text-[11px] text-stone-500"><?php echo number_format((float)$p['stock_kg'], 1); ?> kg left &middot; Fee &#8369;<?php echo number_format((float)($p['delivery_fee'] ?? 0), 2); ?></p>
                        </div>
                    </div>
                    <form method="POST" class="bg-stone-50 px-3 py-2.5 border-t flex gap-1.5">
                        <input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
                        <input type="number" name="quantity" step="0.5" min="0.5" max="<?php echo (float)$p['stock_kg']; ?>" value="1" class="w-16 px-2 py-1 border rounded-lg text-xs bg-white">
                        <button name="add_to_cart" class="flex-1 bg-emerald-800 hover:bg-emerald-900 text-white text-xs font-bold py-1.5 rounded-lg cursor-pointer">+ Basket</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php endif; ?>

<footer class="bg-white border-t mt-10">
    <div class="max-w-7xl mx-auto px-4 py-4 flex flex-wrap justify-between items-center gap-3 text-xs text-stone-500">
        <span>AniDirect Canlaon &middot; Canlaon City Farm-to-Table Marketplace</span>
        <div class="flex gap-4 font-semibold text-emerald-900">
            <button type="button" onclick="openPolicy('privacy')" class="hover:underline cursor-pointer">Privacy Policy</button>
            <button type="button" onclick="openPolicy('terms')" class="hover:underline cursor-pointer">Terms of Service</button>
            <button type="button" onclick="openPolicy('cookies')" class="hover:underline cursor-pointer">Cookie Policy</button>
        </div>
    </div>
</footer>

<script>
const toggleModal = (id, show) => document.getElementById(id)?.classList.toggle('hidden', !show);

function syncAvatarUrl(val) {
    const img = document.getElementById('av-preview'), fb = document.getElementById('av-fallback');
    if (!img) return;
    const v = (val || '').trim();
    if (v) { img.src = v; img.classList.remove('hidden'); fb?.classList.add('hidden'); }
    else { img.src = ''; img.classList.add('hidden'); fb?.classList.remove('hidden'); }
}
function handleAvatarFile(input) {
    const file = input.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => {
        const im = new Image();
        im.onload = () => {
            const c = document.createElement('canvas');
            const s = Math.min(1, 240 / Math.max(im.width, im.height));
            c.width = Math.max(1, Math.round(im.width * s));
            c.height = Math.max(1, Math.round(im.height * s));
            c.getContext('2d').drawImage(im, 0, 0, c.width, c.height);
            const data = c.toDataURL('image/jpeg', 0.82);
            document.getElementById('av-input').value = data;
            syncAvatarUrl(data);
        };
        im.src = reader.result;
    };
    reader.readAsDataURL(file);
}
function clearAvatarInput() {
    if (document.getElementById('av-input')) document.getElementById('av-input').value = '';
    syncAvatarUrl('');
}

const zones = {
    malaiba: { badge: 'Brgy. Malaiba', desc: 'Cool upper-slope plots known for crisp highland greens, brassicas, and morning mist harvests.' },
    pula: { badge: 'Brgy. Pula', desc: 'Fertile Kanlaon foothills producing sturdy root crops, tubers, and seasonal upland vegetables.' },
    bucalan: { badge: 'Brgy. Bucalan', desc: 'Sun-dappled highland terraces suited to cut flowers, berries, and specialty farm produce.' },
    masulog: { badge: 'Brgy. Masulog', desc: 'Steady agricultural belt supporting everyday staple crops and reliable local grower lots.' }
};
function selectZone(k) {
    if (!zones[k]) return;
    document.getElementById('zone-badge').textContent = zones[k].badge;
    document.getElementById('zone-desc').textContent = zones[k].desc;
}
function updateSim() {
    const sel = document.getElementById('sim-crop'), kgEl = document.getElementById('sim-kg'), modeEl = document.getElementById('sim-mode');
    if (!sel || !kgEl || !modeEl) return;
    const [r, f, lbl] = sel.value.split('|');
    const rate = +r || 0, baseFee = +f || 0, kg = +kgEl.value || 0, mode = modeEl.value;
    const fee = mode === 'delivery' ? baseFee : 0, prod = rate * kg, total = prod + fee;
    const mLbl = mode === 'delivery' ? 'Local Delivery' : (mode === 'meetup' ? 'Canlaon Market Meetup' : 'Farm Pickup');
    document.getElementById('sim-kg-label').textContent = kg.toFixed(1);
    document.getElementById('sim-title').textContent = `${lbl} · ${kg.toFixed(1)}`;
    document.getElementById('sim-breakdown').textContent = `Produce: ₱${prod.toFixed(2)} + ${mLbl}: ₱${fee.toFixed(2)}`;
    document.getElementById('sim-total').textContent = `₱${total.toFixed(2)}`;
}
function setSimPreset(kg, mode) {
    if (document.getElementById('sim-kg')) document.getElementById('sim-kg').value = kg;
    if (document.getElementById('sim-mode')) document.getElementById('sim-mode').value = mode;
    updateSim();
}
updateSim();

const policies = {
    privacy: {
        title: 'AniDirect Canlaon — Privacy Policy',
        html: `<p><b>1. Information We Collect:</b> Account name, contact number, role (buyer or farmer), barangay/delivery address, optional profile photo, and order/stock records in Canlaon City.</p><p><b>2. How Your Data Is Used:</b> Shared only as needed between buyer and seller to coordinate local deliveries, Canlaon market meetups, farm pickups, and order fulfillment.</p><p><b>3. Data Protection:</b> Stored locally in your AniDirect database without selling personal details to third-party advertisers.</p>`
    },
    terms: {
        title: 'AniDirect Canlaon — Terms of Service',
        html: `<p><b>1. Grower Listings &amp; Pricing:</b> Farmers set crop prices, stock weights (kg), and local delivery fees.</p><p><b>2. Multi-Seller &amp; Single-Seller Checkout:</b> Baskets with multiple farmers can be checked out per seller row or all together.</p><p><b>3. Cancellation &amp; Dispatch Lock:</b> Buyers can cancel <i>Pending</i> orders to restore stock, but orders marked <b>Out for Delivery</b> cannot be cancelled.</p>`
    },
    cookies: {
        title: 'AniDirect Canlaon — Cookie Policy',
        html: `<p><b>1. Session Cookies:</b> Uses essential PHP session cookies (<code>PHPSESSID</code>) to keep you signed in, remember your role, and keep basket items intact.</p><p><b>2. No Ad Trackers:</b> No third-party behavioral advertising cookies are used; clearing cookies ends your session.</p>`
    }
};
function openPolicy(k) {
    if (!policies[k]) return;
    document.getElementById('policy-title').textContent = policies[k].title;
    document.getElementById('policy-body').innerHTML = policies[k].html;
    toggleModal('policy-modal', true);
}
</script>
</body>
</html>