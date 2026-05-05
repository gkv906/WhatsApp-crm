<?php
require_once __DIR__ . '/db.php';
$pdo = db();
$stmt = $pdo->query("SELECT CONSTRAINT_NAME, DELETE_RULE 
                     FROM information_schema.REFERENTIAL_CONSTRAINTS 
                     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'customers'");
$fks = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode($fks, JSON_PRETTY_PRINT);
