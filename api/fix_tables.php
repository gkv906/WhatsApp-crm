<?php
// fix_tables.php — Emergency standalone DB fixer
// Run once: https://about.dtbrand.in/api/fix_tables.php
header('Content-Type: application/json');

$host = 'localhost';
$db   = 'u602484543_wcrm';
$user = 'u602484543_wcrm';
$pass = 'Gautam@9006';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (Exception $e) {
    echo json_encode(['error' => 'DB connect failed: ' . $e->getMessage()]);
    exit;
}

$results = [];

// 1. Ensure payment_settings table
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS payment_settings (
        id INT PRIMARY KEY DEFAULT 1,
        cod_available TINYINT(1) DEFAULT 1,
        prepaid_available TINYINT(1) DEFAULT 1,
        payment_methods TEXT,
        cod_extra_charge DECIMAL(10,2) DEFAULT 0.00,
        cod_rules TEXT,
        prepaid_discount TEXT,
        payment_details TEXT,
        payment_qr TEXT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("INSERT IGNORE INTO payment_settings (id) VALUES (1)");
    $results['payment_settings'] = 'OK';
} catch (Exception $e) {
    $results['payment_settings'] = 'ERR: ' . $e->getMessage();
}

// 2. Add payment_qr column if missing
try {
    $pdo->exec("ALTER TABLE payment_settings ADD COLUMN payment_qr TEXT");
    $results['payment_qr_column'] = 'Added';
} catch (Exception $e) {
    $results['payment_qr_column'] = 'Already exists (OK)';
}

// 3. Ensure gst_settings table
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS gst_settings (
        id INT PRIMARY KEY DEFAULT 1,
        gst_registered TINYINT(1) DEFAULT 0,
        gstin VARCHAR(20),
        gst_rate DECIMAL(5,2) DEFAULT 0.00,
        gst_invoice_available TINYINT(1) DEFAULT 0,
        gst_notes TEXT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("INSERT IGNORE INTO gst_settings (id) VALUES (1)");
    $results['gst_settings'] = 'OK';
} catch (Exception $e) {
    $results['gst_settings'] = 'ERR: ' . $e->getMessage();
}

// 4. Show all existing tables
try {
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $results['all_tables'] = $tables;
} catch (Exception $e) {
    $results['all_tables'] = 'ERR: ' . $e->getMessage();
}

// 5. Show current knowledge data (to prove it's there)
try {
    $results['company_info'] = $pdo->query("SELECT * FROM company_info WHERE id=1")->fetch() ?: 'empty';
} catch (Exception $e) {
    $results['company_info'] = 'ERR: ' . $e->getMessage();
}

echo json_encode(['status' => 'done', 'results' => $results], JSON_PRETTY_PRINT);
