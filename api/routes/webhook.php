<?php
// routes/webhook.php  — Meta WhatsApp webhook (verify + receive)
require_once dirname(__DIR__) . '/db.php';

$settings = db()->query('SELECT * FROM whatsapp_settings WHERE id=1')->fetch();
$verifyToken = $settings['webhook_verify_token'] ?? 'wcrm_verify_token';
$accessToken = $settings['meta_access_token'] ?? '';

// Helper to fetch and SAVE media locally (Meta URLs expire)
function getLocalMedia($mediaId, $token) {
    if (!$token || !$mediaId) return null;
    
    // 1. Get Meta's temporary URL
    $url = "https://graph.facebook.com/v21.0/{$mediaId}";
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer $token"]);
    $response = curl_exec($ch);
    $data = json_decode($response, true);
    curl_close($ch);
    
    $metaUrl = $data['url'] ?? null;
    if (!$metaUrl) return null;
    
    // 2. Download the file
    $ch = curl_init($metaUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer $token"]);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    $binary = curl_exec($ch);
    $mime = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    
    if (!$binary) return null;
    
    // 3. Save locally
    $ext = 'bin';
    if (strpos($mime, 'image/jpeg') !== false) $ext = 'jpg';
    if (strpos($mime, 'image/png') !== false) $ext = 'png';
    if (strpos($mime, 'video/mp4') !== false) $ext = 'mp4';
    if (strpos($mime, 'audio/') !== false) $ext = 'ogg';
    if (strpos($mime, 'image/webp') !== false) $ext = 'webp';
    
    $filename = "rec_{$mediaId}." . $ext;
    $uploadDir = dirname(__DIR__, 2) . '/api/uploads/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
    
    file_put_contents($uploadDir . $filename, $binary);
    
    // Return our local absolute URL
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
    $host = $_SERVER['HTTP_HOST'];
    return "{$protocol}://{$host}/api/uploads/{$filename}";
}

// Helper to send direct outbound text
function sendWhatsAppText($to, $text, $token, $phoneId) {
    if (!$token || !$phoneId || !$to) return;
    $url = "https://graph.facebook.com/v21.0/{$phoneId}/messages";
    $payload = [
        'messaging_product' => 'whatsapp',
        'recipient_type' => 'individual',
        'to' => $to,
        'type' => 'text',
        'text' => ['preview_url' => false, 'body' => $text]
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $token
    ]);
    curl_exec($ch);
    curl_close($ch);
}

function ensure_ai_tables($pdo) {
    try {
        $pdo->query('SELECT 1 FROM company_info LIMIT 1');
    } catch (Exception $e) {
        $schemaFile = dirname(__DIR__) . '/ai_schema.sql';
        if (file_exists($schemaFile)) {
            $sql = file_get_contents($schemaFile);
            $queries = explode(';', $sql);
            foreach ($queries as $q) {
                $q = trim($q);
                if ($q) {
                    try { $pdo->exec($q); } catch(Exception $ex){}
                }
            }
        }
    }
    try { $pdo->exec('ALTER TABLE customers ADD COLUMN role VARCHAR(100)'); } catch(Exception $x){}
    try { $pdo->exec('ALTER TABLE customers ADD COLUMN city VARCHAR(255)'); } catch(Exception $x){}
    try { $pdo->exec('ALTER TABLE ai_settings ADD COLUMN welcome_message TEXT'); } catch(Exception $x){}
    try { $pdo->exec('ALTER TABLE ai_settings ADD COLUMN global_knowledge TEXT'); } catch(Exception $x){}
}





// GET — webhook verification challenge
if ($method === 'GET') {
    $mode      = $_GET['hub_mode'] ?? '';
    $token     = $_GET['hub_verify_token'] ?? '';
    $challenge = $_GET['hub_challenge'] ?? '';
    if ($mode === 'subscribe' && $token === $verifyToken) {
        http_response_code(200);
        echo $challenge;
        exit;
    }
    http_response_code(403);
    echo 'Verification failed';
    exit;
}

// POST — incoming message
if ($method === 'POST') {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    // Log the raw webhook
    $logId = bin2hex(random_bytes(16));
    db()->prepare('INSERT INTO webhook_logs (id, event_type, payload, processed) VALUES (?,?,?,0)')
       ->execute([$logId, $data['object'] ?? 'unknown', $raw]);

    if (($data['object'] ?? '') !== 'whatsapp_business_account') {
        http_response_code(200); echo '{}'; exit;
    }

    $pdo = db();
    foreach (($data['entry'] ?? []) as $entry) {
        foreach (($entry['changes'] ?? []) as $change) {
            $val = $change['value'] ?? [];
            
            // Status updates
            foreach (($val['statuses'] ?? []) as $s) {
                $pdo->prepare('UPDATE messages SET status=? WHERE meta_message_id=?')
                   ->execute([$s['status'], $s['id']]);
            }

            // Inbound calls
            foreach (($val['calls'] ?? []) as $call) {
                $waUserId = $call['from'];
                $callId = $call['id'];
                $status = $call['status'] ?? 'missed'; // ringing, missed, etc
                
                // Find or create conversation
                $cvs = $pdo->prepare('SELECT id FROM conversations WHERE customer_id=?');
                $cvs->execute([$waUserId]);
                $conv = $cvs->fetch();
                if (!$conv) {
                    $cid = bin2hex(random_bytes(16));
                    $pdo->prepare('INSERT INTO conversations (id, customer_id, unread_count, last_message_preview) VALUES (?,?,1,?)')
                       ->execute([$cid, $waUserId, "📞 $status call"]);
                    $conv = ['id' => $cid];
                } else {
                    $pdo->prepare('UPDATE conversations SET unread_count=unread_count+1, last_message_at=NOW(), last_message_preview=? WHERE id=?')
                       ->execute(["📞 $status call", $conv['id']]);
                }

                $mid = bin2hex(random_bytes(16));
                $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, status)
                               VALUES (?,?,?,?,?,?,?,?)')
                   ->execute([$mid, $conv['id'], $waUserId, "call_$callId", 'inbound', 'text', "📞 Incoming/Missed Call: $status", 'delivered']);
            }
            
            // Inbound messages
            foreach (($val['messages'] ?? []) as $msg) {
                $waUserId = $msg['from'];
                $msgType  = $msg['type'] ?? 'text';
                $metaId   = $msg['id'];
                $text     = '';
                $payload  = null;

                // Handle different message types
                if ($msgType === 'text') {
                    $text = $msg['text']['body'] ?? '';
                } elseif (in_array($msgType, ['image', 'video', 'document', 'audio', 'sticker'])) {
                    $media = $msg[$msgType];
                    $mediaId = $media['id'] ?? '';
                    $realUrl = getLocalMedia($mediaId, $accessToken);
                    $text = $realUrl ?? '';
                    $payload = json_encode(['caption' => $media['caption'] ?? '', 'mime_type' => $media['mime_type'] ?? '']);
                } elseif ($msgType === 'reaction') {
                    $text = $msg['reaction']['emoji'] ?? '';
                } elseif ($msgType === 'location') {
                    $loc = $msg['location'];
                    $text = "https://www.google.com/maps?q={$loc['latitude']},{$loc['longitude']}";
                } elseif ($msgType === 'button') {
                    $text = $msg['button']['text'] ?? 'Button Clicked';
                } elseif ($msgType === 'interactive') {
                    $type = $msg['interactive']['type'] ?? '';
                    if ($type === 'button_reply') {
                        $text = $msg['interactive']['button_reply']['title'] ?? '';
                    } elseif ($type === 'list_reply') {
                        $text = $msg['interactive']['list_reply']['title'] ?? '';
                    }
                }

                // Get profile name from contacts
                $profileName = null;
                if (!empty($val['contacts'])) {
                    foreach ($val['contacts'] as $contact) {
                        if ($contact['wa_id'] === $waUserId) {
                            $profileName = $contact['profile']['name'] ?? null;
                            break;
                        }
                    }
                }

                // Upsert customer (Save name, phone, ai_enabled)
                $cs = $pdo->prepare('SELECT wa_user_id, name, phone, ai_enabled FROM customers WHERE wa_user_id=?');
                $cs->execute([$waUserId]);
                $customer = $cs->fetch();

                if (!$customer) {
                    $pdo->prepare('INSERT INTO customers (wa_user_id, phone, ai_enabled) VALUES (?,?,1)')
                       ->execute([$waUserId, $waUserId]);
                } else {
                    // Ensure phone is set
                    if (empty($customer['phone'])) {
                        $pdo->prepare('UPDATE customers SET phone=? WHERE wa_user_id=?')->execute([$waUserId, $waUserId]);
                    }
                }

                // Upsert conversation
                $cvs = $pdo->prepare('SELECT id FROM conversations WHERE customer_id=?');
                $cvs->execute([$waUserId]);
                $conv = $cvs->fetch();
                $isNew = false;
                if (!$conv) {
                    $cid = bin2hex(random_bytes(16));
                    $pdo->prepare('INSERT INTO conversations (id, customer_id, unread_count) VALUES (?,?,1)')
                       ->execute([$cid, $waUserId]);
                    $conv = ['id' => $cid];
                    $isNew = true;
                } else {
                    $preview = $msgType === 'text' ? $text : "Attachment: $msgType";
                    $pdo->prepare('UPDATE conversations SET unread_count=unread_count+1, last_message_at=NOW(), last_message_preview=? WHERE id=?')
                       ->execute([mb_substr($preview, 0, 100), $conv['id']]);
                }

                // Dedupe + insert message
                $dup = $pdo->prepare('SELECT id FROM messages WHERE meta_message_id=?');
                $dup->execute([$metaId]);
                if (!$dup->fetch()) {
                    $mid = bin2hex(random_bytes(16));
                    $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, payload, status)
                                   VALUES (?,?,?,?,?,?,?,?,?)')
                       ->execute([$mid, $conv['id'], $waUserId, $metaId, 'inbound', $msgType, $text, $payload, 'delivered']);
                    
                    // Send Welcome Greeting for new interactions
                    if ($isNew) {
                        $aiSettings = $pdo->query('SELECT welcome_message FROM ai_settings WHERE id=1')->fetch();
                        $welcomeText = trim($aiSettings['welcome_message'] ?? '');
                        
                        if (!empty($welcomeText)) {
                            $phoneId = $settings['phone_number_id'] ?? '';
                            sendWhatsAppText($waUserId, $welcomeText, $accessToken, $phoneId);
                            
                            $outMid = bin2hex(random_bytes(16));
                            $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, status)
                                           VALUES (?,?,?,?,?,?,?,?)')
                               ->execute([$outMid, $conv['id'], $waUserId, "welcome_$outMid", 'outbound', 'text', $welcomeText, 'sent']);
                        }
                    }

                    // AI Auto Reply Engine (Background Process)
                    $aiEnabled = $customer['ai_enabled'] ?? 1;
                    if ($aiEnabled == 1) {
                        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
                        $host = $_SERVER['HTTP_HOST'];
                        $aiUrl = "{$protocol}://{$host}/api/process_ai.php";
                        $ch = curl_init($aiUrl);
                        curl_setopt($ch, CURLOPT_POST, true);
                        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                            'waUserId' => $waUserId,
                            'convId' => $conv['id'],
                            'msgId' => $mid
                        ]));
                        curl_setopt($ch, CURLOPT_TIMEOUT_MS, 500);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_exec($ch);
                        curl_close($ch);
                    }
                }
            }
        }
    }

    $pdo->prepare('UPDATE webhook_logs SET processed=1 WHERE id=?')->execute([$logId]);
    http_response_code(200);
    echo '{}';
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);
