<?php
require_once __DIR__ . '/db.php';
$pdo = db();
$stmt = $pdo->query("SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME 
                     FROM information_schema.KEY_COLUMN_USAGE 
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers' AND REFERENCED_TABLE_NAME IS NOT NULL");
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_PRETTY_PRINT);
