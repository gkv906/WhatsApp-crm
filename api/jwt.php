<?php
// ============================================================
//  jwt.php  —  Minimal JWT encode/decode (HS256, no library)
// ============================================================
require_once __DIR__ . '/config.php';

function jwt_encode(array $payload): string {
    $header  = base64url_encode(json_encode(['alg'=>'HS256','typ'=>'JWT']));
    $payload = base64url_encode(json_encode($payload));
    $sig     = base64url_encode(hash_hmac('sha256', "$header.$payload", JWT_SECRET, true));
    return "$header.$payload.$sig";
}

function jwt_decode(string $token): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$header, $payload, $sig] = $parts;
    $expected = base64url_encode(hash_hmac('sha256', "$header.$payload", JWT_SECRET, true));
    if (!hash_equals($expected, $sig)) return null;
    $data = json_decode(base64url_decode($payload), true);
    if (!$data) return null;
    if (isset($data['exp']) && $data['exp'] < time()) return null;
    return $data;
}

function base64url_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}
function base64url_decode(string $data): string {
    return base64_decode(strtr($data, '-_', '+/') . str_repeat('=', 3 - (3 + strlen($data)) % 4));
}

if (!function_exists('auth_user')) {
    function auth_user(): array {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (!$h) {
            $headers = getallheaders();
            $h = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        }
        if (!str_starts_with($h, 'Bearer ')) { 
            http_response_code(401); 
            die(json_encode(['error'=>'Unauthorized - No Bearer token'])); 
        }
        $payload = jwt_decode(substr($h, 7));
        if (!$payload) { 
            http_response_code(401); 
            die(json_encode(['error'=>'Invalid or expired token'])); 
        }
        return $payload;
    }
}
