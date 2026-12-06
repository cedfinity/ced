<?php
if (isset($_POST['notify_restock'])) {
    $pid = (int)($_POST['product_id'] ?? 0);
    if ($pid > 0) {
        $pdo->prepare("INSERT IGNORE INTO stock_alerts (product_id, buyer_name, buyer_contact) VALUES (?,?,?)")
            ->execute([$pid, $user['name'], $user['location'] ?? '']);
        $msg = "You'll be alerted when this crop is restocked.";
    }
}

if (isset($_POST['send_order_msg'])) {
    $oid = (int)($_POST['order_id'] ?? 0);
    $txt = trim($_POST['order_message'] ?? '');
    $chk = $pdo->prepare("SELECT id FROM orders WHERE id = ? AND buyer_name = ?");
    $chk->execute([$oid, $user['name']]);
    if ($chk->fetch() && $txt !== '') {
        $pdo->prepare("INSERT INTO order_messages (order_id, sender_name, sender_role, message) VALUES (?,?,?,?)")
            ->execute([$oid, $user['name'], 'Buyer', $txt]);
        $msg = "Message sent on Order #{$oid}.";
    }
}

if (isset($_POST['cancel_order'])) {
    try {
        $oid = (int)($_POST['order_id'] ?? 0);
        $pdo->beginTransaction();
        $stO = $pdo->prepare("SELECT status FROM orders WHERE id = ? AND buyer_name = ? FOR UPDATE");
        $stO->execute([$oid, $user['name']]);
        $curStatus = $stO->fetchColumn();
        if (!$curStatus) {
            throw new Exception("Order not found.");
        }
        if ($curStatus !== 'Pending') {
            throw new Exception("Order #{$oid} is {$curStatus} and can no longer be cancelled.");
        }
        $stItems = $pdo->prepare("SELECT product_id, quantity_kg FROM order_items WHERE order_id = ?");
        $stItems->execute([$oid]);
        $restore = $pdo->prepare("UPDATE products SET stock_kg = stock_kg + ? WHERE id = ?");
        foreach ($stItems->fetchAll() as $it) {
            $restore->execute([(float)$it['quantity_kg'], (int)$it['product_id']]);
        }
        $pdo->prepare("UPDATE orders SET status = 'Cancelled', cancel_reason = 'Cancelled by buyer' WHERE id = ?")->execute([$oid]);
        $pdo->commit();
        $msg = "Order #{$oid} cancelled and stock restored.";
        $ordersTab = 'history';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $msg = $e->getMessage();
        $err = true;
    }
}

if (isset($_POST['report_issue'])) {
    $oid = (int)($_POST['order_id'] ?? 0);
    $issueText = trim($_POST['issue_report'] ?? '');
    if ($oid > 0 && $issueText !== '') {
        $st = $pdo->prepare("UPDATE orders SET issue_report = ? WHERE id = ? AND buyer_name = ?");
        $st->execute([$issueText, $oid, $user['name']]);
        if ($st->rowCount()) $msg = "Issue logged on Order #{$oid}.";
    }
}

if (isset($_POST['submit_review'])) {
    try {
        $pid = (int)($_POST['product_id'] ?? 0);
        $oid = (int)($_POST['order_id'] ?? 0);
        $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $comment = trim($_POST['comment'] ?? '');
        $stOrdChk = $pdo->prepare("SELECT status FROM orders WHERE id = ? AND buyer_name = ?");
        $stOrdChk->execute([$oid, $user['name']]);
        $ordStatus = $stOrdChk->fetchColumn();
        if (!in_array($ordStatus, ['Completed', 'Order Received'], true)) {
            throw new Exception("Reviews open once the order is Completed.");
        }
        if ($comment === '') throw new Exception("Please write a review.");
        $img = function_exists('saveReviewImg') ? saveReviewImg($_FILES['review_image'] ?? null) : null;
        $pdo->prepare("INSERT INTO product_reviews (product_id, order_id, buyer_name, rating, comment, image_url) VALUES (?,?,?,?,?,?)")
            ->execute([$pid, $oid ?: null, $user['name'], $rating, $comment, $img]);
        $msg = "Review posted!";
        $ordersTab = ($ordStatus === 'Order Received') ? 'history' : 'active';
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        $err = true;
    }
}

if (isset($_POST['add_to_cart'])) {
    $pid = (int)($_POST['product_id'] ?? 0);
    $qty = (float)($_POST['quantity'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $st->execute([$pid]);
    $p = $st->fetch();
    $cur = (float)($_SESSION['cart'][$pid]['qty'] ?? 0);
    if ($p && $qty > 0 && ($cur + $qty) <= (float)$p['stock_kg']) {
        $_SESSION['cart'][$pid] = [
            'id' => $pid,
            'name' => $p['crop_name'],
            'farmer' => $p['farmer_name'],
            'price' => (float)$p['price_per_kg'],
            'qty' => $cur + $qty,
            'delivery_fee' => (float)($p['delivery_fee'] ?? 0),
        ];
        $msg = "Added {$qty} kg of {$p['crop_name']} to basket.";
    } else {
        $msg = "Invalid quantity or stock.";
        $err = true;
    }
}

if (isset($_POST['mark_order_received'])) {
    $oid = (int)($_POST['order_id'] ?? 0);
    $st = $pdo->prepare("UPDATE orders SET status = 'Order Received' WHERE id = ? AND buyer_name = ?");
    $st->execute([$oid, $user['name']]);
    if ($st->rowCount()) {
        $msg = "Order #{$oid} marked as Order Received.";
        $ordersTab = 'history';
    }
}

if (isset($_POST['reorder_order'])) {
    $oid = (int)($_POST['order_id'] ?? 0);
    $re = $pdo->prepare("SELECT oi.product_id, oi.quantity_kg, p.crop_name, p.farmer_name, p.price_per_kg, p.stock_kg, p.delivery_fee FROM order_items oi JOIN products p ON oi.product_id = p.id JOIN orders o ON oi.order_id = o.id WHERE oi.order_id = ? AND o.buyer_name = ?");
    $re->execute([$oid, $user['name']]);
    $added = 0;
    foreach ($re->fetchAll() as $pi) {
        $pid = (int)$pi['product_id'];
        $want = min((float)$pi['quantity_kg'], (float)$pi['stock_kg']);
        if ($want > 0) {
            $_SESSION['cart'][$pid] = [
                'id' => $pid,
                'name' => $pi['crop_name'],
                'farmer' => $pi['farmer_name'],
                'price' => (float)$pi['price_per_kg'],
                'qty' => $want,
                'delivery_fee' => (float)($pi['delivery_fee'] ?? 0),
            ];
            $added++;
        }
    }
    $msg = $added ? "Re-added {$added} item(s) from Order #{$oid}." : "Items out of stock.";
    $err = !$added;
}

if (isset($_GET['remove'])) {
    unset($_SESSION['cart'][(int)$_GET['remove']]);
    header("Location: index.php#basket");
    exit;
}

if (isset($_GET['clear_cart'])) {
    $_SESSION['cart'] = [];
    header("Location: index.php#basket");
    exit;
}

if (isset($_POST['checkout']) && !empty($_SESSION['cart'])) {
    try {
        $pdo->beginTransaction();
        $bName = trim($_POST['buyer_name']);
        $bContact = trim($_POST['buyer_contact']);
        $bAddr = trim($_POST['delivery_address']);
        $payMethod = trim($_POST['payment_method'] ?? 'Cash on Delivery (COD)');
        $payRef = trim($_POST['payment_ref'] ?? '');
        $fulfillType = trim($_POST['fulfillment_type'] ?? 'Local Delivery');
        $itemsSub = array_sum(array_map(fn($i) => $i['price'] * $i['qty'], $_SESSION['cart']));
        $delivFee = ($fulfillType === 'Local Delivery') ? max(array_map(fn($i) => (float)($i['delivery_fee'] ?? 0), $_SESSION['cart'])) : 0.0;
        $total = $itemsSub + $delivFee;
        $pdo->prepare("INSERT INTO orders (buyer_name, buyer_contact, delivery_address, total_amount, payment_method, payment_ref, fulfillment_type, delivery_fee) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$bName, $bContact, $bAddr, $total, $payMethod, $payRef, $fulfillType, $delivFee]);
        $oid = (int)$pdo->lastInsertId();
        $si = $pdo->prepare("INSERT INTO order_items (order_id, product_id, quantity_kg, subtotal) VALUES (?,?,?,?)");
        $ss = $pdo->prepare("UPDATE products SET stock_kg = stock_kg - ? WHERE id = ? AND stock_kg >= ?");
        $items = [];
        foreach ($_SESSION['cart'] as $i) {
            $sub = $i['price'] * $i['qty'];
            $si->execute([$oid, $i['id'], $i['qty'], $sub]);
            $ss->execute([$i['qty'], $i['id'], $i['qty']]);
            if (!$ss->rowCount()) throw new Exception("Not enough stock for {$i['name']}.");
            $items[] = ['name' => $i['name'], 'qty' => (float)$i['qty'], 'subtotal' => (float)$sub];
        }
        $pdo->commit();
        $_SESSION['cart'] = [];
        $_SESSION['last_order_receipt'] = [
            'id' => $oid,
            'delivery_address' => $bAddr,
            'total' => (float)$total,
            'status' => 'Pending',
            'payment_method' => $payMethod,
            'fulfillment_type' => $fulfillType,
            'items' => $items,
        ];
        header("Location: index.php?ordered=1#order-confirmation");
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $msg = $e->getMessage();
        $err = true;
    }
}

$receipt = $_SESSION['last_order_receipt'] ?? null;
$sql = $showSoldOut ? "SELECT * FROM products WHERE 1=1" : "SELECT * FROM products WHERE stock_kg > 0";
$params = [];
if ($cat !== 'All') {
    $sql .= " AND category = ?";
    $params[] = $cat;
}
if ($q !== '') {
    $sql .= " AND (crop_name LIKE ? OR farmer_name LIKE ? OR location LIKE ?)";
    $like = "%$q%";
    $params = array_merge($params, [$like, $like, $like]);
}
$st = $pdo->prepare($sql . " ORDER BY (stock_kg > 0) DESC, id DESC");
$st->execute($params);
$products = $st->fetchAll();

$ordSql = "SELECT * FROM orders WHERE buyer_name = ? AND status " . ($ordersTab === 'history' ? "IN ('Order Received','Cancelled')" : "NOT IN ('Order Received','Cancelled')");
$ordParams = [$user['name']];
if ($orderSearch !== '') {
    $ordSql .= " AND (CAST(id AS CHAR) LIKE ? OR status LIKE ?)";
    $like = "%" . ltrim($orderSearch, '#') . "%";
    $ordParams[] = $like;
    $ordParams[] = "%$orderSearch%";
}
$so = $pdo->prepare($ordSql . " ORDER BY id DESC LIMIT 12");
$so->execute($ordParams);
$orders = $so->fetchAll();

$sc = $pdo->prepare("SELECT SUM(status NOT IN ('Order Received','Cancelled')) AS a, SUM(status IN ('Order Received','Cancelled')) AS h FROM orders WHERE buyer_name = ?");
$sc->execute([$user['name']]);
$cnt = $sc->fetch() ?: ['a' => 0, 'h' => 0];
$activeOrderCnt = (int)($cnt['a'] ?? 0);
$historyOrderCnt = (int)($cnt['h'] ?? 0);

$itemsByOrd = [];
$msgsByOrd = [];
if ($orders) {
    $oids = array_column($orders, 'id');
    $in = implode(',', array_fill(0, count($oids), '?'));
    $sd = $pdo->prepare("SELECT oi.order_id, oi.product_id, oi.quantity_kg, oi.subtotal, p.crop_name, p.price_per_kg FROM order_items oi JOIN products p ON oi.product_id = p.id WHERE oi.order_id IN ($in)");
    $sd->execute($oids);
    foreach ($sd->fetchAll() as $row) {
        $itemsByOrd[(int)$row['order_id']][] = $row;
    }
    $sm = $pdo->prepare("SELECT * FROM order_messages WHERE order_id IN ($in) ORDER BY id ASC");
    $sm->execute($oids);
    foreach ($sm->fetchAll() as $mRow) {
        $msgsByOrd[(int)$mRow['order_id']][] = $mRow;
    }
}