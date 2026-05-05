<?php
// debug_ai.php — Debug why ai?action=knowledge fails
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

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
    echo json_encode(['step' => 'db_connect', 'error' => $e->getMessage()]);
    exit;
}

$results = [];

// Test each table query individually
$queries = [
    'company'   => 'SELECT * FROM company_info WHERE id=1',
    'shipping'  => 'SELECT * FROM shipping_charges WHERE id=1',
    'return'    => 'SELECT * FROM return_policies WHERE id=1',
    'refund'    => 'SELECT * FROM refund_policies WHERE id=1',
    'wholesaler'=> 'SELECT * FROM wholesaler_guides WHERE id=1',
    'retailer'  => 'SELECT * FROM retailer_guides WHERE id=1',
    'reseller'  => 'SELECT * FROM reseller_guides WHERE id=1',
    'payment'   => 'SELECT * FROM payment_settings WHERE id=1',
    'gst'       => 'SELECT * FROM gst_settings WHERE id=1',
    'faqs'      => 'SELECT * FROM faqs ORDER BY created_at DESC LIMIT 2',
];

foreach ($queries as $key => $sql) {
    try {
        $r = $pdo->query($sql);
        $data = $r->fetchAll();
        $results[$key] = ['ok' => true, 'rows' => count($data), 'sample' => array_keys($data[0] ?? [])];
    } catch (Exception $e) {
        $results[$key] = ['ok' => false, 'error' => $e->getMessage()];
    }
}

// Also check ai_settings
try {
    $r = $pdo->query('SELECT id, provider, gemini_model FROM ai_settings WHERE id=1');
    $results['ai_settings'] = $r->fetch();
} catch (Exception $e) {
    $results['ai_settings'] = ['error' => $e->getMessage()];
}

// Check if ai.php has a syntax error by including it with error catching
echo json_encode(['status' => 'queries_ok', 'results' => $results], JSON_PRETTY_PRINT);
