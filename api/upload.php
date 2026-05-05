<?php
// api/upload.php — Standalone high-performance upload handler
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/jwt.php';

function json_err($msg, $code = 400) { 
    http_response_code($code); 
    echo json_encode(['error' => $msg]); 
    exit; 
}
function json_ok($data) { 
    echo json_encode($data); 
    exit; 
}

// Authenticate
$user = auth_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_err('Method not allowed', 405);
if (empty($_FILES['file'])) json_err('No file uploaded', 400);

$file = $_FILES['file'];
$ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$name = bin2hex(random_bytes(8)) . '.' . $ext;

$dir = __DIR__ . '/uploads';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}
@chmod($dir, 0777);

$path = $dir . '/' . $name;

if (!move_uploaded_file($file['tmp_name'], $path)) {
    $error = error_get_last();
    json_err("Failed to save file. Check permissions on $dir. " . ($error['message'] ?? ''), 500);
}

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host     = $_SERVER['HTTP_HOST'];
$url      = "$protocol://$host/api/uploads/$name";

json_ok(['url' => $url, 'name' => $name, 'type' => $file['type']]);
