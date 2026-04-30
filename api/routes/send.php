<?php
// routes/send.php  — send WhatsApp message via Meta Graph API
$u = auth_user();
if ($method !== 'POST') json_err('Method not allowed', 405);

$b = body();
$customer_id = $b['customer_id'] ?? null;
$text        = $b['text'] ?? $b['body'] ?? null;
$type        = $b['type'] ?? 'text';
$media_url   = $b['media_url'] ?? null;
$template_id = $b['template_id'] ?? null;

if (!$customer_id || (!$text && !$media_url && !$template_id)) json_err('Content required');

$pdo = db();
$custStmt = $pdo->prepare('SELECT * FROM customers WHERE wa_user_id=?');
$custStmt->execute([$customer_id]);
$cust = $custStmt->fetch();
if (!$cust) json_err('Customer not found', 404);

$convStmt = $pdo->prepare('SELECT * FROM conversations WHERE customer_id=?');
$convStmt->execute([$customer_id]);
$conv = $convStmt->fetch();
if (!$conv) {
    $cid = bin2hex(random_bytes(16));
    $pdo->prepare('INSERT INTO conversations (id, customer_id) VALUES (?,?)')->execute([$cid, $customer_id]);
    $convStmt->execute([$customer_id]);
    $conv = $convStmt->fetch();
}

$settings = $pdo->query('SELECT * FROM whatsapp_settings WHERE id=1')->fetch();
$phoneId   = $settings['phone_number_id'] ?? null;
$token     = $settings['meta_access_token'] ?? null;

$demo = !$phoneId || !$token;
$metaMsgId = null;

if (!$demo) {
    $to = $cust['phone'] ?? $customer_id;
    $payload = ['messaging_product' => 'whatsapp', 'to' => $to, 'type' => $type];

    if ($type === 'text') {
        $payload['text'] = ['body' => $text];
    } elseif ($type === 'template') {
        $tStmt = $pdo->prepare('SELECT name, language FROM templates WHERE id=?');
        $tStmt->execute([$template_id]);
        $tmpl = $tStmt->fetch();
        if (!$tmpl) json_err('Template not found', 404);
        $payload['template'] = [
            'name' => $tmpl['name'],
            'language' => ['code' => $tmpl['language']]
        ];
    } elseif (in_array($type, ['image', 'video', 'audio', 'document'])) {
        $payload[$type] = ['link' => $media_url];
        if ($text) $payload[$type]['caption'] = $text;
    }

    $ch = curl_init("https://graph.facebook.com/v21.0/$phoneId/messages");
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ["Authorization: Bearer $token", 'Content-Type: application/json'],
    ]);
    $resStr = curl_exec($ch);
    $resp = json_decode($resStr, true);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // Debug log for outgoing messages
    file_put_contents(__DIR__ . '/../../send_log.txt', "[" . date('Y-m-d H:i:s') . "] POST messages HTTP $httpCode\nPayload: " . json_encode($payload) . "\nResponse: " . $resStr . "\n\n", FILE_APPEND);

    if ($httpCode !== 200 || !empty($resp['error'])) {
        $msg = $resp['error']['message'] ?? 'Meta API error';
        json_err("Meta API Error: " . $msg, 502);
    }
    $metaMsgId = $resp['messages'][0]['id'] ?? null;
}

$mid = bin2hex(random_bytes(16));
$body_to_save = $media_url ?: ($template_id ? "Template: $template_id" : $text);
$pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, status, sent_by)
               VALUES (?,?,?,?,?,?,?,?,?)')
   ->execute([$mid, $conv['id'], $customer_id, $metaMsgId, 'outbound', $type, $body_to_save, $demo ? 'queued' : 'sent', $u['sub']]);

$preview = $type === 'text' ? $text : "Sent $type";
$pdo->prepare('UPDATE conversations SET last_message_at=NOW(), last_message_preview=?, updated_at=NOW() WHERE id=?')
   ->execute([mb_substr($preview, 0, 100), $conv['id']]);

$stmt = $pdo->prepare('SELECT * FROM messages WHERE id=?');
$stmt->execute([$mid]);
json_ok(['message' => $stmt->fetch(), 'demo' => $demo]);
