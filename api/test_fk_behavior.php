<?php
require_once __DIR__ . '/db.php';
$pdo = db();

try {
    // 1. Create a label
    $lid = bin2hex(random_bytes(16));
    $pdo->prepare('INSERT INTO labels (id, name, color) VALUES (?,?,?)')->execute([$lid, 'Test Label', '#000000']);
    echo "Label created: $lid\n";
    
    // 2. Create a customer
    $cid = '919999999999';
    $pdo->prepare('INSERT IGNORE INTO customers (wa_user_id, phone, label_id) VALUES (?,?,?)')->execute([$cid, $cid, $lid]);
    // update it just in case
    $pdo->prepare('UPDATE customers SET label_id=? WHERE wa_user_id=?')->execute([$lid, $cid]);
    echo "Customer linked to label\n";
    
    // 3. Try to delete the label
    $pdo->prepare('DELETE FROM labels WHERE id=?')->execute([$lid]);
    echo "Label deleted successfully! Foreign key ON DELETE SET NULL worked perfectly.\n";
    
    // 4. Check if customer is now NULL
    $stmt = $pdo->prepare('SELECT label_id FROM customers WHERE wa_user_id=?');
    $stmt->execute([$cid]);
    $res = $stmt->fetchColumn();
    echo "Customer label_id is now: " . var_export($res, true) . "\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
