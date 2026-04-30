<?php
// routes/upload.php  — Handle file uploads for WhatsApp media
$u = auth_user();

if ($method !== 'POST') json_err('Method not allowed', 405);

if (empty($_FILES['file'])) {
    json_err('No file uploaded', 400);
}

$file = $_FILES['file'];

// Validate file size (max 16MB for WhatsApp)
if ($file['size'] > 16 * 1024 * 1024) {
    json_err('File too large. Max 16MB allowed.', 400);
}

$ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$name = bin2hex(random_bytes(8)) . '.' . $ext;

// Store in public_html/api/uploads so it is web-accessible
$dir = dirname(__DIR__, 2) . '/api/uploads';
if (!is_dir($dir)) {
    if (!mkdir($dir, 0777, true)) {
        json_err("Could not create directory: $dir", 500);
    }
}

// Check if directory is writable
if (!is_writable($dir)) {
    @chmod($dir, 0777);
    if (!is_writable($dir)) {
        json_err("Directory not writable: $dir", 500);
    }
}

$path = $dir . '/' . $name;

if (!move_uploaded_file($file['tmp_name'], $path)) {
    $error = error_get_last();
    $logMsg = date('Y-m-d H:i:s') . " | FAILED | File: {$file['name']} | Tmp: {$file['tmp_name']} | Dest: $path | Error: " . json_encode($error) . "\n";
    file_put_contents($dir . '/error.log', $logMsg, FILE_APPEND);
    json_err("Failed to save file to $path. Check server logs.", 500);
}

// Always build the URL from the server name
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host     = $_SERVER['HTTP_HOST'];
$url      = "$protocol://$host/api/uploads/$name";

json_ok(['url' => $url, 'name' => $name, 'type' => $file['type']]);
