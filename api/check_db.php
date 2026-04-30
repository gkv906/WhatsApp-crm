<?php
require_once __DIR__ . '/db.php';
$pdo = db();
$tables = ['company_info', 'shipping_charges', 'return_policies', 'refund_policies', 'wholesaler_guides', 'retailer_guides', 'reseller_guides', 'payment_settings', 'gst_settings', 'faqs'];
foreach ($tables as $t) {
    try {
        $count = $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
        echo "$t: $count rows<br>";
        if ($count > 0) {
            $row = $pdo->query("SELECT * FROM $t LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            echo "--- First row of $t: " . json_encode($row) . "<br>";
        }
    } catch (Exception $e) {
        echo "$t: ERROR " . $e->getMessage() . "<br>";
    }
}
?>
