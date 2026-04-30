<?php
require_once __DIR__ . '/db.php';
$pdo = db();

try {
    // Drop existing foreign key on label_id
    // First, find the constraint name
    $stmt = $pdo->query("SELECT CONSTRAINT_NAME 
                         FROM information_schema.KEY_COLUMN_USAGE 
                         WHERE TABLE_SCHEMA = DATABASE() 
                           AND TABLE_NAME = 'customers' 
                           AND COLUMN_NAME = 'label_id' 
                           AND REFERENCED_TABLE_NAME IS NOT NULL");
    
    $fk = $stmt->fetchColumn();
    
    if ($fk) {
        $pdo->exec("ALTER TABLE customers DROP FOREIGN KEY `$fk`");
    }

    // Add it back with ON DELETE SET NULL
    $pdo->exec("ALTER TABLE customers ADD CONSTRAINT fk_customers_label 
                FOREIGN KEY (label_id) REFERENCES labels(id) ON DELETE SET NULL");

    echo "Fixed constraint!";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
