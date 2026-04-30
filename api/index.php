<?php
// index.php — API Router
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

error_reporting(0);
ini_set('display_errors', 0);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/jwt.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = str_replace('/api/', '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$parts = explode('/', $path);

$resource = $parts[0] ?? '';
$id = (!empty($parts[1]) ? $parts[1] : ($_GET['id'] ?? null));

function body() { return json_decode(file_get_contents('php://input'), true) ?? []; }
function json_ok($data, $code = 200) { http_response_code($code); echo json_encode($data); exit; }
function json_err($msg, $code = 400) { http_response_code($code); echo json_encode(['error' => $msg]); exit; }

// Verify JWT helper (renamed to avoid conflict with jwt.php)
function verify_jwt_auth() {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!$h) {
        $headers = getallheaders();
        $h = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    if (!$h || !str_starts_with($h, 'Bearer ')) json_err('No valid token', 401);
    $t = str_replace('Bearer ', '', $h);
    $p = jwt_decode($t);
    if (!$p) json_err('Invalid or expired token', 401);
    return $p;
}

// In route files, we will use verify_jwt_auth() or auth_user()
// To be safe, I'll alias auth_user to verify_jwt_auth if needed, 
// but jwt.php already defines auth_user. 
// I will REMOVE the redeclaration here.

$routeFile = __DIR__ . "/routes/{$resource}.php";
if ($resource && file_exists($routeFile)) {
    require_once $routeFile;
} else {
    json_err("Resource '$resource' not found", 404);
}
