<?php
// Auto-upgrades tables/columns safely for AniDirect Canlaon
function ensureAniDirectSchema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS product_reviews (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        order_id INT DEFAULT NULL,
        buyer_name VARCHAR(120) NOT NULL,
        rating TINYINT NOT NULL,
        comment TEXT NOT NULL,
        image_url VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_product (product_id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS order_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        order_id INT NOT NULL,
        sender_name VARCHAR(120) NOT NULL,
        sender_role VARCHAR(30) NOT NULL,
        message TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_order (order_id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS stock_alerts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        buyer_name VARCHAR(120) NOT NULL,
        buyer_contact VARCHAR(80) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_alert (product_id, buyer_name)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS farmer_profiles (
        farmer_name VARCHAR(120) PRIMARY KEY,
        barangay VARCHAR(120) DEFAULT 'Canlaon City',
        bio TEXT,
        specialty VARCHAR(160) DEFAULT 'Highland Crops',
        is_verified TINYINT(1) DEFAULT 1,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");

    $addCol = function (string $table, string $col, string $def) use ($pdo): void {
        $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $st->execute([$col]);
        if (!$st->fetch()) {
            $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$col` $def");
        }
    };

    // Products upgrades: freshness + fulfillment
    $addCol('products', 'harvest_date', "DATE DEFAULT NULL");
    $addCol('products', 'shelf_life_days', "INT DEFAULT 4");
    $addCol('products', 'fulfillment_mode', "VARCHAR(80) DEFAULT 'Pickup / Meetup / Delivery'");
    $addCol('products', 'delivery_fee', "DECIMAL(10,2) DEFAULT 0.00");

    // Orders upgrades: payment, delivery option, cancellation & dispute
    $addCol('orders', 'payment_method', "VARCHAR(50) DEFAULT 'Cash on Delivery (COD)'");
    $addCol('orders', 'payment_ref', "VARCHAR(120) DEFAULT ''");
    $addCol('orders', 'fulfillment_type', "VARCHAR(60) DEFAULT 'Local Delivery'");
    $addCol('orders', 'delivery_fee', "DECIMAL(10,2) DEFAULT 0.00");
    $addCol('orders', 'cancel_reason', "VARCHAR(255) DEFAULT ''");
    $addCol('orders', 'issue_report', "TEXT DEFAULT NULL");
}