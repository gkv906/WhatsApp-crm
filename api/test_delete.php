<?php
require_once __DIR__ . '/db.php';
$pdo = db();

try {
    $stmt = $pdo->query("SELECT * FROM labels");
    $labels = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "Current Labels:\n";
    print_r($labels);
    
    if (count($labels) > 0) {
        $id = $labels[0]['id'];
        echo "\nAttempting to delete label: $id\n";
        $pdo->prepare('DELETE FROM labels WHERE id=?')->execute([$id]);
        echo "Deleted successfully!";
    }
} catch (Exception $e) {
    echo "\nError deleting: " . $e->getMessage();
}
