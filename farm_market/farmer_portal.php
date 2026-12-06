<?php
session_start();
require 'db.php';
require_once 'schema_upgrade.php';
ensureAniDirectSchema($pdo);

$user = $_SESSION['user'] ?? null;
if (!$user || ($user['role'] ?? '') !== 'farmer') {
    header("Location: auth.php?tab=login");
    exit;
}

$farmerName = $user['name'];
$cats = ['Vegetables', 'Fruits', 'Leafy Greens', 'Spices & Roots', 'Cut Flowers'];
$msg = '';
$err = false;

function resolveCropImage(?array $file, string $urlInput): string {
    $fallback = 'https://images.unsplash.com/photo-1542838132-92c53300491e?w=800';
    $cleanUrl = trim($urlInput);

    if (!empty($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
            throw new Exception("Photo upload failed with code " . (int)$file['error'] . ".");
        }
        if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
            throw new Exception("Photo must be 5MB or smaller.");
        }

        $imgInfo = @getimagesize($file['tmp_name']);
        $ext = match ($imgInfo['mime'] ?? '') {
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            default      => ''
        };
        if ($ext === '') {
            throw new Exception("Please upload a JPG, PNG, WEBP, or GIF image.");
        }

        $uploadDir = __DIR__ . '/uploads/products';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            throw new Exception("Could not create uploads/products folder.");
        }

        $fileName = 'crop_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $fileName)) {
            throw new Exception("Failed to move uploaded photo to uploads/products.");
        }

        return 'uploads/products/' . $fileName;
    }

    if ($cleanUrl !== '') {
        if (!preg_match('#^https?://#i', $cleanUrl)) {
            throw new Exception("Image URL must start with http:// or https://.");
        }
        return $cleanUrl;
    }

    return $fallback;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_farmer_profile'])) {
    $pBrgy = trim($_POST['profile_barangay'] ?? ($user['location'] ?? 'Canlaon City'));
    $pSpec = trim($_POST['profile_specialty'] ?? 'Highland Crops');
    $pBio  = trim($_POST['profile_bio'] ?? '');
    $pdo->prepare("
        INSERT INTO farmer_profiles (farmer_name, barangay, specialty, bio, is_verified)
        VALUES (?, ?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE barangay = VALUES(barangay), specialty = VALUES(specialty), bio = VALUES(bio)
    ")->execute([$farmerName, $pBrgy, $pSpec, $pBio]);
    $msg = "Updated your Verified Canlaon Grower profile.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_product'])) {
    try {
        $cropName   = trim($_POST['crop_name'] ?? '');
        $category   = in_array($_POST['category'] ?? '', $cats, true) ? $_POST['category'] : 'Vegetables';
        $location   = trim($_POST['location'] ?? ($user['location'] ?? 'Canlaon City'));
        $pricePerKg = (float)($_POST['price_per_kg'] ?? 0);
        $stockKg    = (float)($_POST['stock_kg'] ?? 0);
        $harvestDt  = trim($_POST['harvest_date'] ?? '') ?: date('Y-m-d');
        $shelfDays  = max(1, (int)($_POST['shelf_life_days'] ?? 4));
        $fulfill    = trim($_POST['fulfillment_mode'] ?? 'Pickup / Meetup / Delivery');
        $delivFee   = max(0.0, (float)($_POST['delivery_fee'] ?? 0));

        if ($cropName === '') throw new Exception("Crop name is required.");
        if ($pricePerKg <= 0) throw new Exception("Price per kg must be greater than 0.");
        if ($stockKg < 0) throw new Exception("Stock kg cannot be less than 0.");

        $imageUrl = resolveCropImage($_FILES['product_photo'] ?? null, $_POST['image_url'] ?? '');

        $stmt = $pdo->prepare("
            INSERT INTO products (crop_name, category, farmer_name, location, price_per_kg, stock_kg, image_url, harvest_date, shelf_life_days, fulfillment_mode, delivery_fee)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $cropName, $category, $farmerName,
            $location !== '' ? $location : 'Canlaon City',
            $pricePerKg, $stockKg, $imageUrl,
            $harvestDt, $shelfDays, $fulfill, $delivFee
        ]);

        $msg = "Published {$cropName} to your farm listings.";
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        $err = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_product'])) {
    $pid   = (int)($_POST['product_id'] ?? 0);
    $price = (float)($_POST['price_per_kg'] ?? 0);
    $stock = max(0.0, (float)($_POST['stock_kg'] ?? 0));
    $hDate = trim($_POST['harvest_date'] ?? '') ?: date('Y-m-d');

    $st = $pdo->prepare("UPDATE products SET price_per_kg = ?, stock_kg = ?, harvest_date = ? WHERE id = ? AND farmer_name = ?");
    $st->execute([$price, $stock, $hDate, $pid, $farmerName]);
    if ($st->rowCount() > 0) {
        $msg = "Updated your product listing.";
    } else {
        $msg = "No changes saved.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['quick_stock'])) {
    $pid = (int)($_POST['product_id'] ?? 0);
    $mode = $_POST['quick_stock'];
    if ($mode === 'sold_out') {
        $pdo->prepare("UPDATE products SET stock_kg = 0 WHERE id = ? AND farmer_name = ?")->execute([$pid, $farmerName]);
        $msg = "Marked product as Sold Out (0 kg).";
    } elseif ($mode === 'add_10') {
        $pdo->prepare("UPDATE products SET stock_kg = stock_kg + 10, harvest_date = CURDATE() WHERE id = ? AND farmer_name = ?")->execute([$pid, $farmerName]);
        $msg = "Restocked +10 kg and refreshed harvest date to today.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_product'])) {
    $pid = (int)($_POST['product_id'] ?? 0);
    try {
        $st = $pdo->prepare("DELETE FROM products WHERE id = ? AND farmer_name = ?");
        $st->execute([$pid, $farmerName]);
        if ($st->rowCount() > 0) {
            $msg = "Removed your product listing.";
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            $pdo->prepare("UPDATE products SET stock_kg = 0 WHERE id = ? AND farmer_name = ?")
                ->execute([$pid, $farmerName]);
            $msg = "This crop is part of past orders, so it was set to Sold Out (0 kg) instead of deleted to preserve order records.";
        } else {
            $msg = "Could not delete product: " . $e->getMessage();
            $err = true;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order_status'])) {
    $oid = (int)($_POST['order_id'] ?? 0);
    $newStatus = $_POST['status'] ?? 'Pending';
    $allowed = ['Pending', 'Ready for Pickup', 'Out for Delivery', 'Completed'];
    if (in_array($newStatus, $allowed, true)) {
        $chk = $pdo->prepare("
            SELECT 1 FROM order_items oi
            JOIN products p ON oi.product_id = p.id
            WHERE oi.order_id = ? AND p.farmer_name = ?
            LIMIT 1
        ");
        $chk->execute([$oid, $farmerName]);
        if ($chk->fetch()) {
            $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?")->execute([$newStatus, $oid]);
            $msg = "Order #{$oid} status updated to {$newStatus}.";
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['portal_send_msg'])) {
    $oid = (int)($_POST['order_id'] ?? 0);
    $txt = trim($_POST['order_message'] ?? '');
    if ($oid > 0 && $txt !== '') {
        $pdo->prepare("INSERT INTO order_messages (order_id, sender_name, sender_role, message) VALUES (?,?,?,?)")
            ->execute([$oid, $farmerName, 'Farmer', $txt]);
        $msg = "Message sent on Order #{$oid}.";
    }
}

$stProf = $pdo->prepare("SELECT * FROM farmer_profiles WHERE farmer_name = ?");
$stProf->execute([$farmerName]);
$myProfile = $stProf->fetch() ?: ['barangay' => ($user['location'] ?? 'Canlaon City'), 'specialty' => 'Highland Crops', 'bio' => ''];

$stMy = $pdo->prepare("SELECT * FROM products WHERE farmer_name = ? ORDER BY id DESC");
$stMy->execute([$farmerName]);
$myProducts = $stMy->fetchAll();

$stOrd = $pdo->prepare("
    SELECT DISTINCT o.* FROM orders o
    JOIN order_items oi ON oi.order_id = o.id
    JOIN products p ON oi.product_id = p.id
    WHERE p.farmer_name = ?
    ORDER BY o.id DESC
");
$stOrd->execute([$farmerName]);
$myOrders = $stOrd->fetchAll();

$portalMsgsByOrd = [];
if ($myOrders) {
    $mOids = array_column($myOrders, 'id');
    $inM = implode(',', array_fill(0, count($mOids), '?'));
    $stPm = $pdo->prepare("SELECT * FROM order_messages WHERE order_id IN ($inM) ORDER BY id ASC");
    $stPm->execute($mOids);
    foreach ($stPm->fetchAll() as $pm) $portalMsgsByOrd[(int)$pm['order_id']][] = $pm;
}

$totalStockKg = array_sum(array_column($myProducts, 'stock_kg'));
$totalCatalogVal = array_sum(array_map(fn($p) => (float)$p['price_per_kg'] * (float)$p['stock_kg'], $myProducts));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Farmer Portal · AniDirect</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-b from-emerald-50/50 via-stone-50 to-amber-50/40 text-stone-800 font-sans">
<nav class="bg-emerald-950 text-white px-4 py-3 flex justify-between items-center shadow">
    <a href="index.php" class="font-black text-lg">← My Farm Board (<?= htmlspecialchars($farmerName) ?>)</a>
    <a href="logout.php" class="bg-red-600 hover:bg-red-700 text-xs font-bold px-3 py-1.5 rounded-xl">Logout</a>
</nav>

<main class="max-w-7xl mx-auto px-4 py-7 space-y-8">
    <?php if ($msg): ?>
        <div class="p-3.5 rounded-xl text-sm font-semibold <?= $err ? 'bg-red-100 text-red-900' : 'bg-emerald-100 text-emerald-900' ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <div class="grid sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-xs uppercase font-bold text-stone-500">My Listed Crops</p>
            <p class="text-2xl font-black text-stone-900 mt-1"><?= count($myProducts) ?></p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-xs uppercase font-bold text-stone-500">My Available Stock</p>
            <p class="text-2xl font-black text-emerald-900 mt-1"><?= number_format($totalStockKg, 1) ?> kg</p>
        </div>
        <div class="bg-white rounded-2xl border p-4 shadow-sm">
            <p class="text-xs uppercase font-bold text-stone-500">Est. Stock Value</p>
            <p class="text-2xl font-black text-amber-700 mt-1">₱<?= number_format($totalCatalogVal, 2) ?></p>
        </div>
    </div>

    <section class="bg-white rounded-2xl border p-5 shadow-sm space-y-3">
        <div class="flex justify-between items-center">
            <h2 class="font-black text-lg">Verified Canlaon Grower Profile</h2>
            <span class="text-xs font-bold bg-emerald-100 text-emerald-900 px-2.5 py-0.5 rounded-full">Visible to Buyers</span>
        </div>
        <form method="POST" class="grid sm:grid-cols-4 gap-2.5 text-sm">
            <input type="text" name="profile_barangay" value="<?= htmlspecialchars($myProfile['barangay'] ?? '') ?>" placeholder="Farm Barangay" class="px-3 py-2 border rounded-xl">
            <input type="text" name="profile_specialty" value="<?= htmlspecialchars($myProfile['specialty'] ?? '') ?>" placeholder="Specialty crops" class="px-3 py-2 border rounded-xl">
            <input type="text" name="profile_bio" value="<?= htmlspecialchars($myProfile['bio'] ?? '') ?>" placeholder="Short farm story for buyers..." class="px-3 py-2 border rounded-xl">
            <button type="submit" name="save_farmer_profile" class="bg-emerald-800 hover:bg-emerald-900 text-white font-bold py-2 px-4 rounded-xl cursor-pointer">Save Grower Profile</button>
        </form>
    </section>

    <section class="bg-white rounded-2xl border p-5 shadow-sm space-y-4">
        <h1 class="font-black text-xl">Add New Crop (Sold by <?= htmlspecialchars($farmerName) ?>)</h1>
        <form method="POST" enctype="multipart/form-data" class="grid lg:grid-cols-12 gap-4 items-start text-sm">
            <div class="lg:col-span-9 grid sm:grid-cols-6 gap-2.5">
                <input type="text" name="crop_name" required placeholder="Crop name" class="sm:col-span-2 px-3 py-2 border rounded-xl">
                <select name="category" class="px-3 py-2 border rounded-xl bg-white">
                    <?php foreach ($cats as $c): ?><option><?= htmlspecialchars($c) ?></option><?php endforeach; ?>
                </select>
                <input type="text" name="location" value="<?= htmlspecialchars($user['location'] ?? 'Canlaon City') ?>" placeholder="Barangay" class="px-3 py-2 border rounded-xl">
                <input type="number" step="0.01" min="0.5" name="price_per_kg" required placeholder="₱ / kg" class="px-3 py-2 border rounded-xl">
                <input type="number" step="0.5" min="0" name="stock_kg" required placeholder="Stock kg" class="px-3 py-2 border rounded-xl">

                <div class="sm:col-span-2 flex items-center gap-1.5">
                    <label class="text-xs font-bold text-stone-500 shrink-0">Harvest:</label>
                    <input type="date" name="harvest_date" value="<?= date('Y-m-d') ?>" class="w-full px-2.5 py-2 border rounded-xl text-xs">
                </div>
                <input type="number" min="1" max="30" name="shelf_life_days" value="4" placeholder="Fresh days" title="Shelf life (days)" class="px-3 py-2 border rounded-xl">
                <select name="fulfillment_mode" class="sm:col-span-2 px-3 py-2 border rounded-xl bg-white">
                    <option value="Pickup / Meetup / Delivery">Pickup / Meetup / Delivery</option>
                    <option value="Farm Pickup & Market Meetup">Farm Pickup &amp; Market Meetup</option>
                    <option value="Farm Pickup Only">Farm Pickup Only</option>
                </select>
                <input type="number" step="1" min="0" name="delivery_fee" value="0" placeholder="Delivery ₱" title="Local delivery fee" class="px-3 py-2 border rounded-xl">

                <input type="url" id="img-url-inp" name="image_url" oninput="previewUrl(this.value)" placeholder="Paste image URL (optional)" class="sm:col-span-3 px-3 py-2 border rounded-xl">
                <label class="sm:col-span-2 flex items-center justify-between px-3 py-2 border rounded-xl bg-stone-50 text-xs cursor-pointer">
                    <span class="font-bold text-emerald-900">Upload Photo</span>
                    <input type="file" name="product_photo" accept="image/*" onchange="previewFile(this)" class="text-[11px] w-36">
                </label>
                <button type="submit" name="add_product" class="bg-emerald-800 hover:bg-emerald-900 text-white font-bold py-2 px-4 rounded-xl cursor-pointer">+ Publish Crop</button>
            </div>

            <div class="lg:col-span-3 bg-stone-50 border rounded-xl p-2.5 flex items-center gap-3">
                <img id="crop-preview" src="https://images.unsplash.com/photo-1542838132-92c53300491e?w=800"
                     alt="Crop preview" class="w-20 h-20 object-cover rounded-lg border bg-white shrink-0">
                <div class="text-xs space-y-0.5">
                    <p class="font-extrabold text-stone-900">Product Photo Preview</p>
                    <p class="text-stone-500">Shown on buyer marketplace cards.</p>
                </div>
            </div>
        </form>
    </section>

    <section class="bg-white rounded-2xl border p-5 shadow-sm space-y-4">
        <div class="flex justify-between items-center">
            <h2 class="font-black text-lg">My Products Only (<?= count($myProducts) ?>)</h2>
            <span class="text-xs font-semibold text-stone-500">Only items sold by <?= htmlspecialchars($farmerName) ?></span>
        </div>

        <?php if (!$myProducts): ?>
            <p class="text-xs text-stone-500 py-4">You have no products listed yet.</p>
        <?php else: ?>
            <div class="grid md:grid-cols-2 gap-4">
                <?php foreach ($myProducts as $mp):
                    $stVal = (float)$mp['stock_kg'];
                    $prVal = (float)$mp['price_per_kg'];
                    $lineVal = $stVal * $prVal;
                    $soldOut = $stVal <= 0;
                    $low = !$soldOut && $stVal <= 15;
                ?>
                    <div class="border rounded-2xl p-3.5 bg-stone-50/70 flex gap-3.5 items-start">
                        <img src="<?= htmlspecialchars($mp['image_url']) ?>" alt="<?= htmlspecialchars($mp['crop_name']) ?>"
                             class="w-24 h-24 object-cover rounded-xl border bg-white shrink-0">
                        <div class="flex-1 min-w-0 space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <h3 class="font-extrabold text-base text-stone-900 truncate"><?= htmlspecialchars($mp['crop_name']) ?></h3>
                                    <p class="text-xs text-stone-500"><?= htmlspecialchars($mp['category']) ?> · <?= htmlspecialchars($mp['location']) ?></p>
                                </div>
                                <span class="text-[11px] font-bold px-2 py-0.5 rounded-full shrink-0 <?= $soldOut ? 'bg-red-100 text-red-900' : ($low ? 'bg-amber-100 text-amber-900' : 'bg-emerald-100 text-emerald-900') ?>">
                                    <?= $soldOut ? 'Sold Out' : ($low ? 'Low Stock' : 'In Stock') ?>
                                </span>
                            </div>

                            <p class="text-xs font-semibold text-emerald-900">
                                Value: ₱<?= number_format($lineVal, 2) ?> <span class="text-stone-400 font-normal">(<?= number_format($stVal, 1) ?> kg × ₱<?= number_format($prVal, 2) ?>)</span>
                            </p>

                            <form method="POST" class="flex flex-wrap items-center gap-1.5 pt-1">
                                <input type="hidden" name="product_id" value="<?= (int)$mp['id'] ?>">
                                <input type="number" step="0.01" name="price_per_kg" value="<?= htmlspecialchars((string)$mp['price_per_kg']) ?>"
                                       class="w-20 px-2 py-1 border rounded-lg text-xs bg-white" title="Price per kg">
                                <input type="number" step="0.5" name="stock_kg" value="<?= htmlspecialchars((string)$mp['stock_kg']) ?>"
                                       class="w-20 px-2 py-1 border rounded-lg text-xs bg-white" title="Stock in kg">
                                <input type="date" name="harvest_date" value="<?= htmlspecialchars((string)($mp['harvest_date'] ?: date('Y-m-d'))) ?>"
                                       class="px-2 py-1 border rounded-lg text-xs bg-white" title="Harvest date">
                                <button type="submit" name="update_product" class="bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold px-2.5 py-1 rounded-lg cursor-pointer">Save</button>
                                <button type="submit" name="quick_stock" value="add_10" class="bg-sky-100 hover:bg-sky-200 text-sky-900 text-xs font-bold px-2 py-1 rounded-lg cursor-pointer">+10kg</button>
                                <button type="submit" name="quick_stock" value="sold_out" class="bg-amber-100 hover:bg-amber-200 text-amber-900 text-xs font-bold px-2 py-1 rounded-lg cursor-pointer">0kg</button>
                                <button type="submit" name="delete_product" onclick="return confirm('Delete this crop?')"
                                        class="bg-red-600 hover:bg-red-700 text-white text-xs font-bold px-2 py-1 rounded-lg cursor-pointer">Delete</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="bg-white rounded-2xl border p-5 shadow-sm space-y-3">
        <h2 class="font-black text-lg">Orders Containing My Products</h2>
        <?php if (!$myOrders): ?>
            <p class="text-xs text-stone-500">No orders yet.</p>
        <?php else: ?>
            <div class="divide-y text-sm">
                <?php foreach ($myOrders as $mo):
                    $moid = (int)$mo['id'];
                    $mStatus = $mo['status'] ?? 'Pending';
                    $pMsgs = $portalMsgsByOrd[$moid] ?? [];
                ?>
                    <div class="py-3.5 space-y-2">
                        <div class="flex flex-wrap justify-between items-start gap-3">
                            <div>
                                <b>Order #<?= $moid ?></b> · <?= htmlspecialchars($mo['buyer_name']) ?>
                                <span class="text-xs font-bold px-2 py-0.5 rounded-full ml-1 <?= $mStatus === 'Cancelled' ? 'bg-red-100 text-red-900' : 'bg-amber-100 text-amber-900' ?>">
                                    <?= htmlspecialchars($mStatus) ?>
                                </span>
                                <p class="text-xs text-stone-500 mt-0.5">
                                    <?= htmlspecialchars($mo['fulfillment_type'] ?? 'Local Delivery') ?> · <?= htmlspecialchars($mo['payment_method'] ?? 'COD') ?>
                                    <?= !empty($mo['payment_ref']) ? ' · Ref: ' . htmlspecialchars($mo['payment_ref']) : '' ?>
                                    · <?= htmlspecialchars($mo['delivery_address']) ?>
                                </p>
                                <?php if (!empty($mo['issue_report'])): ?>
                                    <p class="text-xs bg-red-50 text-red-900 border border-red-200 rounded-lg px-2.5 py-1 mt-1">
                                        <b>Buyer Issue:</b> <?= htmlspecialchars($mo['issue_report']) ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <?php if ($mStatus !== 'Cancelled'): ?>
                                <form method="POST" class="flex items-center gap-2">
                                    <input type="hidden" name="order_id" value="<?= $moid ?>">
                                    <select name="status" class="px-2.5 py-1 border rounded-lg text-xs bg-white">
                                        <?php foreach (['Pending', 'Ready for Pickup', 'Out for Delivery', 'Completed'] as $stOpt): ?>
                                            <option value="<?= $stOpt ?>" <?= $mStatus === $stOpt ? 'selected' : '' ?>><?= $stOpt ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" name="update_order_status" class="bg-amber-600 text-white text-xs font-bold px-3 py-1 rounded-lg cursor-pointer">Update</button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <div class="bg-stone-50 border rounded-xl p-2.5 text-xs space-y-1.5">
                            <?php foreach ($pMsgs as $pm): ?>
                                <div class="flex justify-between gap-2">
                                    <span><b><?= htmlspecialchars($pm['sender_name']) ?>:</b> <?= htmlspecialchars($pm['message']) ?></span>
                                    <span class="text-[10px] text-stone-400"><?= htmlspecialchars($pm['sender_role']) ?></span>
                                </div>
                            <?php endforeach; ?>
                            <form method="POST" class="flex gap-1.5">
                                <input type="hidden" name="order_id" value="<?= $moid ?>">
                                <input type="text" name="order_message" required placeholder="Message buyer about pickup or delivery..." class="flex-1 px-2.5 py-1 border rounded-lg bg-white">
                                <button type="submit" name="portal_send_msg" class="bg-emerald-800 text-white font-bold px-3 py-1 rounded-lg cursor-pointer">Send</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<script>
function previewUrl(url) {
    const img = document.getElementById('crop-preview');
    if (img && url.trim()) img.src = url.trim();
}
function previewFile(inp) {
    const img = document.getElementById('crop-preview');
    if (inp.files && inp.files[0] && img) {
        img.src = URL.createObjectURL(inp.files[0]);
    }
}
</script>
</body>
</html>