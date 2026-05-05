<?php
// routes/messages.php
$u = auth_user();
$conv_id = $_GET['conversation_id'] ?? null;
$id = $_GET['id'] ?? null;

function backup_message($customer_id, $msg) {
    $dir = __DIR__ . '/../backup/' . preg_replace('/[^a-zA-Z0-9]/', '', $customer_id);
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    
    // Backup media file if it's a media message
    if (in_array($msg['type'], ['image', 'video', 'document', 'audio', 'sticker']) && !empty($msg['body'])) {
        $mediaDir = $dir . '/media';
        if (!is_dir($mediaDir)) mkdir($mediaDir, 0777, true);
        
        $url = $msg['body'];
        $filename = basename(parse_url($url, PHP_URL_PATH));
        
        $localUploadPath = __DIR__ . '/../uploads/' . $filename;
        $backupMediaPath = $mediaDir . '/' . $filename;
        if (file_exists($localUploadPath)) {
            @copy($localUploadPath, $backupMediaPath);
        }
    }

    $file = $dir . '/messages.json';
    $messages = [];
    if (file_exists($file)) {
        $messages = json_decode(file_get_contents($file), true) ?: [];
    }
    $messages[] = $msg;
    file_put_contents($file, json_encode($messages, JSON_PRETTY_PRINT));
}
$u = auth_user();
$conv_id = $_GET['conversation_id'] ?? null;

if ($method === 'GET') {
    if ($conv_id) {
        $stmt = db()->prepare('SELECT * FROM messages WHERE conversation_id = ? ORDER BY created_at ASC');
        $stmt->execute([$conv_id]);
        json_ok($stmt->fetchAll());
    }
    if ($id) {
        $stmt = db()->prepare('SELECT * FROM messages WHERE id = ?');
        $stmt->execute([$id]);
        $m = $stmt->fetch();
        if (!$m) json_err('Not found', 404);
        json_ok($m);
    }
    json_err('conversation_id required', 400);
}

if ($method === 'POST') {
    $action = $_GET['action'] ?? '';
    if ($action === 'clear' && $conv_id) {
        $stmt = db()->prepare('SELECT customer_id FROM conversations WHERE id = ?');
        $stmt->execute([$conv_id]);
        $c = $stmt->fetch();
        if ($c) {
            $dir = __DIR__ . '/../backup/' . preg_replace('/[^a-zA-Z0-9]/', '', $c['customer_id']);
            if (file_exists($dir . '/messages.json')) @unlink($dir . '/messages.json');
        }
        db()->prepare('DELETE FROM messages WHERE conversation_id = ?')->execute([$conv_id]);
        json_ok(['cleared' => true]);
    }

    $b  = body();
    $mid = bin2hex(random_bytes(16));
    db()->prepare('INSERT INTO messages (id, conversation_id, customer_id, direction, type, body, status, sent_by)
                   VALUES (?,?,?,?,?,?,?,?)')
       ->execute([
           $mid,
           $b['conversation_id'],
           $b['customer_id'],
           $b['direction'] ?? 'outbound',
           $b['type'] ?? 'text',
           $b['body'] ?? null,
           $b['status'] ?? 'queued',
           $u['sub'],
       ]);
    $stmt = db()->prepare('SELECT * FROM messages WHERE id = ?');
    $stmt->execute([$mid]);
    $msg = $stmt->fetch();
    if ($msg) backup_message($msg['customer_id'], $msg);
    json_ok($msg, 201);
}

if ($method === 'DELETE') {
    if ($id) {
        $stmt = db()->prepare('SELECT * FROM messages WHERE id = ?');
        $stmt->execute([$id]);
        $msg = $stmt->fetch();
        if ($msg) {
            db()->prepare('DELETE FROM messages WHERE id = ?')->execute([$id]);
            // Optional: Remove from backup if strictly required, but usually WhatsApp "Delete for me" or "Delete for everyone" applies here.
            // For now, we just remove from DB.
            json_ok(['deleted' => true]);
        }
    }
    json_err('id required', 400);
}

json_err('Not found', 404);
