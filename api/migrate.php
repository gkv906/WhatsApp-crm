<?php
require_once __DIR__ . '/db.php';
$pdo = db();

try {
    // Add new columns if they don't exist
    $pdo->exec("ALTER TABLE customers ADD COLUMN IF NOT EXISTS city VARCHAR(100) AFTER notes");
    $pdo->exec("ALTER TABLE customers ADD COLUMN IF NOT EXISTS state VARCHAR(100) AFTER city");
    $pdo->exec("ALTER TABLE customers ADD COLUMN IF NOT EXISTS customer_type ENUM('retailer', 'wholesaler', 'reseller') DEFAULT 'retailer' AFTER state");
    echo "Database updated successfully!";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
