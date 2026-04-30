<?php
require_once __DIR__ . '/api/db.php';
$pdo = db();

// Check if last_product_sku column exists
try {
    $r = $pdo->query("SELECT wa_user_id, name, last_product_sku FROM customers LIMIT 5")->fetchAll();
    echo "=== CUSTOMERS (last_product_sku) ===\n";
    print_r($r);
} catch(Exception $e) {
    echo "Column missing: " . $e->getMessage() . "\n";
    // Try to add it
    try {
        $pdo->exec('ALTER TABLE customers ADD COLUMN last_product_sku VARCHAR(100) DEFAULT NULL');
        echo "Column added!\n";
    } catch(Exception $e2) {
        echo "Add failed: " . $e2->getMessage() . "\n";
    }
}

// Check product gallery decode
$p = $pdo->query("SELECT sku, gallery_images, video FROM product_info WHERE active=1 LIMIT 1")->fetch();
echo "\n=== PRODUCT ===\n";
echo "SKU: " . $p['sku'] . "\n";
echo "gallery_images raw: " . $p['gallery_images'] . "\n";
echo "gallery_images decoded: "; var_dump(json_decode($p['gallery_images'], true));
echo "video: " . $p['video'] . "\n";
echo "hasGallery: "; var_dump(!empty($p['gallery_images']) && !empty(json_decode($p['gallery_images'], true)));
echo "hasVideo: "; var_dump(!empty($p['video']));
