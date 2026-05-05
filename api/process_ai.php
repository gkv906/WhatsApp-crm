<?php
// process_ai.php — Fast asynchronous AI worker
ignore_user_abort(true);
set_time_limit(0);
header('Connection: close');
ob_start();
echo json_encode(['status' => 'processing']);
header('Content-Length: ' . ob_get_length());
ob_end_flush();
ob_flush();
flush();
if (session_id()) session_write_close();

require_once __DIR__ . '/db.php';

$waUserId = $_POST['waUserId'] ?? '';
$convId = $_POST['convId'] ?? '';
$msgId = $_POST['msgId'] ?? '';

if (!$waUserId || !$convId || !$msgId) exit;

// ─── HELPER: Call Gemini with retry + fallback models ──────────────────────
function callGemini($apiKey, $parts, $systemPrompt = '', $jsonMode = false) {
    // Try models in order — fallback if overloaded (fastest first)
    $models = ['gemini-2.0-flash', 'gemini-2.5-flash', 'gemini-1.5-flash-8b'];

    foreach ($models as $model) {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        $contents = [];
        if ($systemPrompt) {
            $contents[] = ['role' => 'model', 'parts' => [['text' => $systemPrompt]]];
        }
        $contents[] = ['role' => 'user', 'parts' => $parts];

        $body = ['contents' => $contents];
        if ($jsonMode) $body['generationConfig'] = ['responseMimeType' => 'application/json'];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        $res = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) continue; // try next model

        $json = json_decode($res, true);

        // If overloaded or rate limited, try next model
        if (isset($json['error'])) {
            $errMsg = strtolower($json['error']['message'] ?? '');
            if (strpos($errMsg, 'high demand') !== false
             || strpos($errMsg, 'overload') !== false
             || strpos($errMsg, 'quota') !== false
             || strpos($errMsg, 'rate') !== false
             || strpos($errMsg, 'temporarily') !== false
             || strpos($errMsg, 'no longer available') !== false) {
                usleep(300000); // 300ms wait before trying next model
                continue;
            }
            throw new Exception("Gemini Error [{$model}]: " . $json['error']['message']);
        }

        $text = $json['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if ($text) return $text;
    }

    throw new Exception("All Gemini models are currently overloaded. Please try again in a moment.");
}


// ─── HELPER: RGB to nearest color name ──────────────────────────────────────
function rgbToColorName($r, $g, $b) {
    $map = [
        'red'    =>[220,50,50],'pink'   =>[255,100,150],'orange' =>[255,140,0],
        'yellow' =>[255,220,0],'green'  =>[50,180,50],  'blue'   =>[50,100,220],
        'purple' =>[150,50,200],'maroon'=>[128,0,0],    'navy'   =>[0,0,128],
        'white'  =>[255,255,255],'black'=>[20,20,20],   'grey'   =>[150,150,150],
        'golden' =>[218,165,32],'cream' =>[255,253,208],'teal'   =>[0,128,128],
        'brown'  =>[139,90,43],'magenta'=>[255,0,200],
    ];
    $best='unknown'; $minD=PHP_INT_MAX;
    foreach($map as $name=>$rgb){
        $d=abs($r-$rgb[0])+abs($g-$rgb[1])+abs($b-$rgb[2]);
        if($d<$minD){$minD=$d;$best=$name;}
    }
    return $best;
}

// ─── HELPER: Search product catalogue with relevance scoring ────────────────
function searchCatalogue($pdo, $keywords) {
    try {
        $words = array_values(array_filter(array_map('trim', explode(' ', strtolower($keywords)))));

        // EXACT SKU CHECK FIRST
        foreach ($words as $word) {
            $stmt = $pdo->prepare('SELECT sku, name, price, stock, color, main_image, gallery_images, video, description FROM product_info WHERE active=1 AND LOWER(sku)=? LIMIT 1');
            $stmt->execute([$word]);
            $exactMatch = $stmt->fetchAll();
            if (!empty($exactMatch)) return $exactMatch;
        }

        // SCORED FULL CATALOGUE SCAN — color=5, sku=3, name=3, desc=1
        $allStmt = $pdo->query('SELECT sku, name, price, stock, color, main_image, gallery_images, video, description FROM product_info WHERE active=1 LIMIT 500');
        $allProducts = $allStmt->fetchAll();
        if (empty($allProducts)) return [];

        $scored = [];
        foreach ($allProducts as $p) {
            $score = 0;
            $pColor = strtolower($p['color'] ?? '');
            $pName  = strtolower($p['name']  ?? '');
            $pDesc  = strtolower($p['description'] ?? '');
            $pSku   = strtolower($p['sku']   ?? '');
            foreach ($words as $word) {
                if (strlen($word) < 3) continue;
                if (strpos($pColor, $word) !== false) $score += 5;
                if (strpos($pSku,   $word) !== false) $score += 3;
                if (strpos($pName,  $word) !== false) $score += 3;
                if (strpos($pDesc,  $word) !== false) $score += 1;
            }
            if ($score > 0) { $p['_score'] = $score; $scored[] = $p; }
        }
        if (empty($scored)) return [];
        usort($scored, function($a,$b){ return $b['_score']-$a['_score']; });
        return array_slice($scored, 0, 5);
    } catch (Exception $e) { return []; }
}

// ─── HELPER: Build product result reply (text summary) ─────────────────────
function buildProductReply($products) {
    if (empty($products)) return null;
    $reply = "🛍️ *Products Found:*\n\n";
    foreach ($products as $i => $p) {
        $num = $i + 1;
        $reply .= "*{$num}. {$p['name']}*\n";
        $reply .= "🏷 SKU: `{$p['sku']}`\n";
        $reply .= "💰 Price: ₹" . number_format($p['price'], 0) . "\n";
        if (!empty($p['color'])) $reply .= "🎨 Colors: {$p['color']}\n";
        if (!empty($p['stock'])) $reply .= "📦 Stock: {$p['stock']} units\n";
        $reply .= "\n";
    }
    $reply .= "📩 Reply with SKU to place an order!";
    return $reply;
}

// ─── HELPER: Send WhatsApp image message ────────────────────────────────────
function sendWhatsAppImage($to, $imageUrl, $caption, $token, $phoneId) {
    if (empty($imageUrl)) return;
    $url = "https://graph.facebook.com/v21.0/{$phoneId}/messages";
    $payload = [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $to,
        'type'              => 'image',
        'image'             => ['link' => $imageUrl, 'caption' => mb_substr($caption, 0, 1024)]
    ];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Authorization: Bearer ' . $token]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_exec($ch);
    curl_close($ch);
}

// ─── HELPER: Send WhatsApp video message ────────────────────────────────────
function sendWhatsAppVideo($to, $videoUrl, $caption, $token, $phoneId) {
    if (empty($videoUrl)) return;
    $url = "https://graph.facebook.com/v21.0/{$phoneId}/messages";
    $payload = [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $to,
        'type'              => 'video',
        'video'             => ['link' => $videoUrl, 'caption' => mb_substr($caption, 0, 1024)]
    ];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Authorization: Bearer ' . $token]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_exec($ch);
    curl_close($ch);
}

// ─── HELPER: Send product — main + ALL gallery + video + detail card ───────
function sendProductsAsMedia($products, $to, $token, $phoneId, $pdo = null, $convId = null, $waUserId = null) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST']
          : (!empty($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'about.dtbrand.in');
    $baseUrl = "{$protocol}://{$host}";

    foreach ($products as $p) {
        $caption  = "*{$p['name']}*
";
        $caption .= "SKU: {$p['sku']} | Rs." . number_format($p['price'], 0);
        if (!empty($p['color'])) $caption .= " | " . mb_substr($p['color'], 0, 60);

        // 1. MAIN PHOTO with caption
        if (!empty($p['main_image'])) {
            $imgUrl = strpos($p['main_image'],'http')===0 ? $p['main_image'] : $baseUrl.'/'.ltrim($p['main_image'],'/');
            sendWhatsAppImage($to, $imgUrl, $caption, $token, $phoneId);
            if ($pdo && $convId && $waUserId) {
                $mid = bin2hex(random_bytes(16));
                $pdo->prepare('INSERT INTO messages (id,conversation_id,customer_id,meta_message_id,direction,type,body,payload,status) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$mid,$convId,$waUserId,"ai_main_{$mid}",'outbound','image',$imgUrl,json_encode(['caption'=>$caption,'mime_type'=>'image/jpeg']),'sent']);
            }
            usleep(300000);
        }

        // 2. ALL GALLERY PHOTOS (no caption)
        if (!empty($p['gallery_images'])) {
            $gallery = is_array($p['gallery_images']) ? $p['gallery_images'] : json_decode($p['gallery_images'], true);
            if (is_array($gallery)) {
                foreach ($gallery as $img) {
                    if (empty($img)) continue;
                    $imgUrl = strpos($img,'http')===0 ? $img : $baseUrl.'/'.ltrim($img,'/');
                    sendWhatsAppImage($to, $imgUrl, '', $token, $phoneId);
                    if ($pdo && $convId && $waUserId) {
                        $mid = bin2hex(random_bytes(16));
                        $pdo->prepare('INSERT INTO messages (id,conversation_id,customer_id,meta_message_id,direction,type,body,payload,status) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$mid,$convId,$waUserId,"ai_gal_{$mid}",'outbound','image',$imgUrl,json_encode(['mime_type'=>'image/jpeg']),'sent']);
                    }
                    usleep(250000);
                }
            }
        }

        // 3. VIDEO (no caption)
        if (!empty($p['video'])) {
            $vidUrl = strpos($p['video'],'http')===0 ? $p['video'] : $baseUrl.'/'.ltrim($p['video'],'/');
            sendWhatsAppVideo($to, $vidUrl, '', $token, $phoneId);
            if ($pdo && $convId && $waUserId) {
                $mid = bin2hex(random_bytes(16));
                $pdo->prepare('INSERT INTO messages (id,conversation_id,customer_id,meta_message_id,direction,type,body,payload,status) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$mid,$convId,$waUserId,"ai_vid_{$mid}",'outbound','video',$vidUrl,json_encode(['mime_type'=>'video/mp4']),'sent']);
            }
            usleep(400000);
        }

        // 4. DETAIL CARD
        $colorList  = !empty($p['color']) ? array_filter(array_map('trim', preg_split('/[,\/|]+/', $p['color']))) : [];
        $colorCount = count($colorList);
        $dm  = "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
";
        $dm .= "  *{$p['name']}*
";
        $dm .= "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
";
        $dm .= "*SKU:*   `{$p['sku']}`
";
        $dm .= "*Price:* Rs." . number_format($p['price'], 0) . "
";
        if ($colorCount > 0) {
            $dm .= "*Colors:* {$colorCount} " . ($colorCount>1?'shades':'colour') . "
";
            foreach (array_slice($colorList,0,6) as $c) $dm .= "  • {$c}
";
            if ($colorCount>6) $dm .= "  + ".($colorCount-6)." more
";
        }
        if (!empty($p['stock'])) $dm .= "*Stock:* {$p['stock']} pcs
";
        if (!empty($p['description'])) $dm .= "
" . mb_substr(strip_tags($p['description']),0,300) . "
";
        $dm .= "
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
";
        $dm .= "*Order:* Reply *{$p['sku']} + Color*
";
        $dm .= "E.g. *{$p['sku']} Red*  |  *COD Bill* or *Prepaid Bill*";

        sendWhatsAppText($to, $dm, $token, $phoneId);
        if ($pdo && $convId && $waUserId) {
            $mid = bin2hex(random_bytes(16));
            $pdo->prepare('INSERT INTO messages (id,conversation_id,customer_id,meta_message_id,direction,type,body,status) VALUES (?,?,?,?,?,?,?,?)')->execute([$mid,$convId,$waUserId,"ai_detail_{$mid}",'outbound','text',$dm,'sent']);
            try { $pdo->prepare('ALTER TABLE customers ADD COLUMN last_product_sku VARCHAR(100) DEFAULT NULL')->execute(); } catch(Exception $e) {}
            $pdo->prepare('UPDATE customers SET last_product_sku=? WHERE wa_user_id=?')->execute([$p['sku'], $waUserId]);
        }
        usleep(300000);
    }
}

// ─── HELPER: STEP 2 — Send ALL gallery photos + video (NO captions) ──────────
function sendProductFullMedia($products, $to, $token, $phoneId, $pdo = null, $convId = null, $waUserId = null) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST']
          : (!empty($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'about.dtbrand.in');
    $baseUrl = "{$protocol}://{$host}";

    foreach ($products as $p) {
        // Send ALL gallery images — NO captions
        if (!empty($p['gallery_images'])) {
            $gallery = is_array($p['gallery_images']) ? $p['gallery_images'] : json_decode($p['gallery_images'], true);
            if (is_array($gallery)) {
                foreach ($gallery as $img) {
                    if (empty($img)) continue;
                    $imgUrl = strpos($img, 'http') === 0 ? $img : $baseUrl . '/' . ltrim($img, '/');
                    sendWhatsAppImage($to, $imgUrl, '', $token, $phoneId);
                    if ($pdo && $convId && $waUserId) {
                        $mid = bin2hex(random_bytes(16));
                        $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, payload, status) VALUES (?,?,?,?,?,?,?,?,?)')
                           ->execute([$mid, $convId, $waUserId, "ai_gal_{$mid}", 'outbound', 'image', $imgUrl, json_encode(['mime_type'=>'image/jpeg']), 'sent']);
                    }
                    usleep(500000);
                }
            }
        }

        // Send VIDEO — NO caption
        if (!empty($p['video'])) {
            $vidUrl = strpos($p['video'], 'http') === 0 ? $p['video'] : $baseUrl . '/' . ltrim($p['video'], '/');
            sendWhatsAppVideo($to, $vidUrl, '', $token, $phoneId);
            if ($pdo && $convId && $waUserId) {
                $mid = bin2hex(random_bytes(16));
                $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, payload, status) VALUES (?,?,?,?,?,?,?,?,?)')
                   ->execute([$mid, $convId, $waUserId, "ai_vid_{$mid}", 'outbound', 'video', $vidUrl, json_encode(['mime_type'=>'video/mp4']), 'sent']);
            }
            usleep(700000);
        }
    }
}

// ─── HELPER: Text → Speech (Google Translate TTS - FREE, no API key needed) ──────
// Tries Google Cloud TTS first (high quality), falls back to Google Translate TTS (free)
function textToVoice($text, $apiKey) {
    $uploadDir = dirname(__DIR__, 2) . '/api/uploads/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];

    // Auto-detect language
    $isHindi = preg_match('/[\x{0900}-\x{097F}]/u', $text);
    $langCode = $isHindi ? 'hi' : 'en';
    $cloudLang  = $isHindi ? 'hi-IN' : 'en-IN';
    $cloudVoice = $isHindi ? 'hi-IN-Wavenet-D' : 'en-IN-Wavenet-D';

    // ── OPTION 1: Google Cloud TTS (Wavenet quality) — only try if TTS-specific key configured ─
    $ttsDedicatedKey = getenv('GOOGLE_TTS_KEY') ?: ''; // separate TTS key env var
    if ($ttsDedicatedKey) {
        $cloudUrl    = "https://texttospeech.googleapis.com/v1/text:synthesize?key={$ttsDedicatedKey}";
        $cloudBody   = [
            'input'       => ['text' => mb_substr(strip_tags($text), 0, 2000)],
            'voice'       => ['languageCode' => $cloudLang, 'name' => $cloudVoice, 'ssmlGender' => 'FEMALE'],
            'audioConfig' => ['audioEncoding' => 'OGG_OPUS', 'speakingRate' => 1.0]
        ];
        $ch = curl_init($cloudUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cloudBody));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $cloudRes = curl_exec($ch);
        curl_close($ch);
        $cloudJson = json_decode($cloudRes, true);
        if (!empty($cloudJson['audioContent'])) {
            $filename = 'voice_' . bin2hex(random_bytes(8)) . '.ogg';
            file_put_contents($uploadDir . $filename, base64_decode($cloudJson['audioContent']));
            return ['path' => $uploadDir . $filename, 'mime' => 'audio/ogg', 'url' => "{$protocol}://{$host}/api/uploads/{$filename}"];
        }
    }

    // ── OPTION 2: Google Translate TTS (Free, no key needed) ─────────────────
    // Split into chunks (max 200 chars each for Google Translate)
    $cleanText = preg_replace('/[*_`#>\[\]()]/', '', strip_tags($text));
    $cleanText = mb_substr($cleanText, 0, 600);
    $sentences = preg_split('/(?<=[.!?।])\s+/u', $cleanText);
    $chunks = [];
    $current = '';
    foreach ($sentences as $sentence) {
        if (mb_strlen($current . ' ' . $sentence) <= 180) {
            $current .= ' ' . $sentence;
        } else {
            if ($current) $chunks[] = trim($current);
            $current = $sentence;
        }
    }
    if ($current) $chunks[] = trim($current);
    if (empty($chunks)) $chunks = [mb_substr($cleanText, 0, 180)];

    $allAudio = '';
    foreach ($chunks as $chunk) {
        if (empty(trim($chunk))) continue;
        $ttsUrl = 'https://translate.googleapis.com/translate_tts?ie=UTF-8&tl=' . $langCode . '&client=gtx&q=' . urlencode(trim($chunk));
        $ch = curl_init($ttsUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Linux; Android 12; Pixel 6) AppleWebKit/537.36');
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Referer: https://translate.google.com/', 'Accept: audio/mpeg,audio/*']);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $audio = curl_exec($ch);
        curl_close($ch);
        if ($audio && strlen($audio) > 500) {
            $allAudio .= $audio;
        }
        usleep(50000); // 50ms gap between chunks
    }

    if (!empty($allAudio)) {
        $filename = 'voice_' . bin2hex(random_bytes(8)) . '.mp3';
        file_put_contents($uploadDir . $filename, $allAudio);
        return ['path' => $uploadDir . $filename, 'mime' => 'audio/mpeg', 'url' => "{$protocol}://{$host}/api/uploads/{$filename}"];
    }

    return null;
}

// ─── HELPER: Upload media to WhatsApp & get media ID ──────────────────────
function uploadToWhatsApp($filePath, $mimeType, $token, $phoneId) {
    if (!file_exists($filePath)) return null;

    $url = "https://graph.facebook.com/v21.0/{$phoneId}/media";
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, [
        'messaging_product' => 'whatsapp',
        'type'              => $mimeType,
        'file'              => new CURLFile($filePath, $mimeType, basename($filePath))
    ]);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $token]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $res = curl_exec($ch);
    curl_close($ch);

    $json = json_decode($res, true);
    return $json['id'] ?? null;
}

// ─── HELPER: Send WhatsApp audio message ───────────────────────────────────
function sendWhatsAppVoice($to, $mediaId, $token, $phoneId) {
    $url = "https://graph.facebook.com/v21.0/{$phoneId}/messages";
    $payload = [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $to,
        'type'              => 'audio',
        'audio'             => ['id' => $mediaId]
    ];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Authorization: Bearer ' . $token]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_exec($ch);
    curl_close($ch);
}

// ─── HELPER: Send WhatsApp text message ────────────────────────────────────
function sendWhatsAppText($to, $text, $token, $phoneId) {
    $url = "https://graph.facebook.com/v21.0/{$phoneId}/messages";
    $payload = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to, 'type' => 'text', 'text' => ['preview_url' => false, 'body' => $text]];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Authorization: Bearer ' . $token]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_exec($ch);
    curl_close($ch);
}

try {
    $pdo = db();
    try { $pdo->exec("ALTER TABLE customers ADD COLUMN state VARCHAR(100)"); } catch (Exception $e) {}
    try { $pdo->exec("ALTER TABLE customers ADD COLUMN language VARCHAR(50)"); } catch (Exception $e) {}

    $settings = $pdo->query('SELECT * FROM whatsapp_settings WHERE id=1')->fetch();
    $ai = $pdo->query('SELECT * FROM ai_settings WHERE id=1')->fetch();
    if (!$ai) exit;

    $apiKey   = trim($ai['gemini_api_key'] ?? '');
    $visionKey = trim($ai['google_vision_api_key'] ?? '');
    if (!$apiKey) exit;

    // Fetch original message
    $msgStmt = $pdo->prepare('SELECT body, type FROM messages WHERE id=?');
    $msgStmt->execute([$msgId]);
    $msg = $msgStmt->fetch();
    if (!$msg) exit;

    $text = $msg['body'];
    $msgType = $msg['type'];

    $token = $settings['meta_access_token'] ?? '';
    $phoneId = $settings['phone_number_id'] ?? '';

    // ══════════════════════════════════════════════════════════════════════════
    // 🚦 STRICT ONBOARDING GATE — Runs FIRST for ALL message types
    //    New customers MUST complete profile before AI does anything else.
    // ══════════════════════════════════════════════════════════════════════════
    $custStmt = $pdo->prepare('SELECT name, phone, role, city, state, language FROM customers WHERE wa_user_id=?');
    $custStmt->execute([$waUserId]);
    $cData = $custStmt->fetch() ?: [];

    $isOnboarding = (
        empty($cData['language']) ||
        empty($cData['name'])     ||
        empty($cData['city'])     ||
        empty($cData['state'])    ||
        empty($cData['role'])
    );

    if ($isOnboarding) {
        // ── PHP-LEVEL DIRECT SAVES (before AI, 100% reliable) ────────────────
        $langMap = [
            '1'=>'Hindi','2'=>'English','3'=>'Gujarati','4'=>'Marathi',
            '5'=>'Bengali','6'=>'Tamil','7'=>'Telugu','8'=>'Kannada',
            '9'=>'Malayalam','10'=>'Punjabi','11'=>'Urdu','12'=>'Odia','13'=>'Assamese',
            // Also match language names directly (case-insensitive)
            'hindi'=>'Hindi','english'=>'English','gujarati'=>'Gujarati','marathi'=>'Marathi',
            'bengali'=>'Bengali','tamil'=>'Tamil','telugu'=>'Telugu','kannada'=>'Kannada',
            'malayalam'=>'Malayalam','punjabi'=>'Punjabi','urdu'=>'Urdu','odia'=>'Odia',
            'assamese'=>'Assamese','हिंदी'=>'Hindi','ગુજરાતી'=>'Gujarati','मराठी'=>'Marathi'
        ];

        $trimmedText = trim($text);

        // Save language directly from number or name if language is still missing
        if (empty($cData['language']) && $msgType === 'text') {
            $lookupKey = strtolower($trimmedText);
            if (isset($langMap[$trimmedText]) || isset($langMap[$lookupKey])) {
                $resolvedLang = $langMap[$trimmedText] ?? $langMap[$lookupKey];
                $pdo->prepare('UPDATE customers SET language=? WHERE wa_user_id=?')->execute([$resolvedLang, $waUserId]);
                $cData['language'] = $resolvedLang; // update in-memory so prompt reflects it
                // Refresh onboarding check
                $isOnboarding = (empty($cData['language']) || empty($cData['name']) || empty($cData['city']) || empty($cData['state']) || empty($cData['role']));
            }
        }

        // Determine what the customer actually sent so AI can acknowledge it
        $mediaNote = '';
        if ($msgType !== 'text') {
            $typeLabel = ['image'=>'photo','video'=>'video','audio'=>'voice note','document'=>'file/PDF'][$msgType] ?? $msgType;
            $mediaNote = "(The customer sent a {$typeLabel}. Acknowledge it warmly but explain you need to collect their details first before you can help.)";
        }

        // Build strict onboarding prompt
        $custLang = $cData['language'] ?? '';

        $langMenu = "🌐 *Apni Language Select Karein / Choose Your Language:*\n\n"
            . "1️⃣  हिंदी (Hindi)\n"
            . "2️⃣  English\n"
            . "3️⃣  ગુજરાતી (Gujarati)\n"
            . "4️⃣  मराठी (Marathi)\n"
            . "5️⃣  বাংলা (Bengali)\n"
            . "6️⃣  தமிழ் (Tamil)\n"
            . "7️⃣  తెలుగు (Telugu)\n"
            . "8️⃣  ಕನ್ನಡ (Kannada)\n"
            . "9️⃣  മലയാളം (Malayalam)\n"
            . "🔟  ਪੰਜਾਬੀ (Punjabi)\n"
            . "1️⃣1️⃣  اردو (Urdu)\n"
            . "1️⃣2️⃣  ଓଡ଼ିଆ (Odia)\n"
            . "1️⃣3️⃣  অসমীয়া (Assamese)\n\n"
            . "Reply with number or language name 👆";

        $onboardPrompt  = "You are a warm, professional WhatsApp support agent.\n";
        $onboardPrompt .= "CRITICAL: You MUST reply in the customer's chosen language: " . ($custLang ?: "detect from their message, default Hindi+English mix") . ".\n";
        $onboardPrompt .= "The customer's profile is INCOMPLETE. Collect ONE BY ONE in this EXACT order:\n";
        $onboardPrompt .= "1. Language\n2. Full Name\n3. City and State\n4. Business Role: Wholesaler, Retailer, or Reseller\n\n";
        $onboardPrompt .= "Current status:\n";
        $onboardPrompt .= "Language: " . (empty($cData['language']) ? '❌ Missing' : '✅ ' . $cData['language']) . "\n";
        $onboardPrompt .= "Name: "     . (empty($cData['name'])     ? '❌ Missing' : '✅ ' . $cData['name'])     . "\n";
        $onboardPrompt .= "City: "     . (empty($cData['city'])     ? '❌ Missing' : '✅ ' . $cData['city'])     . "\n";
        $onboardPrompt .= "State: "    . (empty($cData['state'])    ? '❌ Missing' : '✅ ' . $cData['state'])    . "\n";
        $onboardPrompt .= "Role: "     . (empty($cData['role'])     ? '❌ Missing' : '✅ ' . $cData['role'])     . "\n\n";
        $onboardPrompt .= "RULES:\n";
        $onboardPrompt .= "- Ask ONLY for the NEXT missing item.\n";
        $onboardPrompt .= "- For LANGUAGE step: Do NOT make up your own message — instead output EXACTLY this token: [[LANG_MENU]] so the system inserts the language menu.\n";
        $onboardPrompt .= "- For NAME step: Ask warmly in their language e.g. Hindi: 'Aapka naam kya hai? 😊'\n";
        $onboardPrompt .= "- For CITY/STATE: Ask in their language e.g. 'Aap kis city/state mein hain?'\n";
        $onboardPrompt .= "- For ROLE: Ask in their language but only accept: Wholesaler, Retailer, or Reseller.\n";
        $onboardPrompt .= "- If the customer's message contains their answer, acknowledge warmly in their language.\n";
        $onboardPrompt .= "- CRITICAL FOR PROFILE_UPDATE: Always save ALL values in ENGLISH ROMAN SCRIPT only (transliterate if needed).\n";
        $onboardPrompt .= "  Examples: 'राज' → 'Raj', 'मुंबई' → 'Mumbai', 'महाराष्ट्र' → 'Maharashtra', 'ગુજરાત' → 'Gujarat'\n";
        $onboardPrompt .= "  Language field: save the English name e.g. 'Hindi', 'Gujarati', 'Tamil' (NOT 'हिंदी' or 'ગુજરાતી')\n";
        $onboardPrompt .= "  Then add :::PROFILE_UPDATE={\"name\":\"\",\"city\":\"\",\"state\":\"\",\"language\":\"\",\"role\":\"\"}::: at the very end with English values.\n";
        $onboardPrompt .= "- Map number replies to language: 1=Hindi, 2=English, 3=Gujarati, 4=Marathi, 5=Bengali, 6=Tamil, 7=Telugu, 8=Kannada, 9=Malayalam, 10=Punjabi, 11=Urdu, 12=Odia, 13=Assamese.\n";
        if ($mediaNote) $onboardPrompt .= $mediaNote . "\n";

        $onboardInput = ($msgType === 'text') ? ("Customer said: " . $text) : (!empty($mediaNote) ? $mediaNote : "Customer sent a {$msgType}");
        $onboardParts = [['text' => $onboardInput]];
        $aiReply = callGemini($apiKey, $onboardParts, $onboardPrompt);

        // Replace [[LANG_MENU]] token with the actual formatted language menu
        $aiReply = str_replace('[[LANG_MENU]]', $langMenu, $aiReply);

        // Parse and save PROFILE_UPDATE
        $finalReply = $aiReply;
        if (preg_match('/:::PROFILE_UPDATE=(.*?):::/s', $aiReply, $pm)) {
            $finalReply = trim(str_replace($pm[0], '', $aiReply));
            $pData = json_decode($pm[1], true);
            if ($pData) {
                if (!empty($pData['name']))     $pdo->prepare('UPDATE customers SET name=? WHERE wa_user_id=?')->execute([$pData['name'], $waUserId]);
                if (!empty($pData['city']))     $pdo->prepare('UPDATE customers SET city=? WHERE wa_user_id=?')->execute([$pData['city'], $waUserId]);
                if (!empty($pData['state']))    $pdo->prepare('UPDATE customers SET state=? WHERE wa_user_id=?')->execute([$pData['state'], $waUserId]);
                if (!empty($pData['language'])) $pdo->prepare('UPDATE customers SET language=? WHERE wa_user_id=?')->execute([$pData['language'], $waUserId]);
                if (!empty($pData['role']) && in_array(ucfirst(strtolower($pData['role'])), ['Retailer','Wholesaler','Reseller'])) {
                    $roleName = ucfirst(strtolower($pData['role']));
                    try { $pdo->prepare('UPDATE customers SET role=?, customer_type=? WHERE wa_user_id=?')->execute([$roleName, strtolower($roleName), $waUserId]); } catch(Exception $e){}
                    // Auto-create and assign label
                    try {
                        $lStmt = $pdo->prepare('SELECT id FROM labels WHERE LOWER(name)=?');
                        $lStmt->execute([strtolower($roleName)]);
                        $lbl = $lStmt->fetch();
                        $lblId = $lbl ? $lbl['id'] : bin2hex(random_bytes(16));
                        if (!$lbl) {
                            $color = $roleName==='Wholesaler' ? '#3b82f6' : ($roleName==='Reseller' ? '#a855f7' : '#25D366');
                            $pdo->prepare('INSERT INTO labels (id, name, color) VALUES (?,?,?)')->execute([$lblId, $roleName, $color]);
                        }
                        $pdo->prepare('UPDATE customers SET label_id=? WHERE wa_user_id=?')->execute([$lblId, $waUserId]);
                    } catch(Exception $e){}
                }
            }
        }

        if (!empty(trim($finalReply))) {
            sendWhatsAppText($waUserId, $finalReply, $token, $phoneId);
            $outMid = bin2hex(random_bytes(16));
            $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, status) VALUES (?,?,?,?,?,?,?,?)')
               ->execute([$outMid, $convId, $waUserId, "ai_ob_$outMid", 'outbound', 'text', $finalReply, 'sent']);
        }
        exit;
    }

    // ══════════════════════════════════════════════════════════════════════════
    // 🎤  VOICE MESSAGE — Transcribe → Generate Reply → Reply with Voice Note
    // ══════════════════════════════════════════════════════════════════════════
    if ($msgType === 'audio' && !empty($text)) {
        $audioData = @file_get_contents($text);
        $audioB64  = $audioData ? base64_encode($audioData) : null;

        // Determine mime type from file extension
        $ext = strtolower(pathinfo($text, PATHINFO_EXTENSION));
        $mimeMap = ['ogg' => 'audio/ogg', 'mp3' => 'audio/mpeg', 'mp4' => 'audio/mp4', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'opus' => 'audio/ogg'];
        $audioMime = $mimeMap[$ext] ?? 'audio/ogg';

        if ($audioB64) {
            // Build context for voice reply
            $company  = $pdo->query('SELECT brand_name, about_company FROM company_info WHERE id=1')->fetch() ?: [];
            $custStmt = $pdo->prepare('SELECT name, role, city FROM customers WHERE wa_user_id=?');
            $custStmt->execute([$waUserId]);
            $cData = $custStmt->fetch() ?: [];
            $global = $pdo->query('SELECT global_knowledge FROM ai_settings WHERE id=1')->fetch();

            // Single call: transcribe + generate reply at once (saves one full round-trip)
            $combinedPrompt  = "You are a professional WhatsApp support agent for " . ($company['brand_name'] ?: 'our brand') . ".\n";
            $combinedPrompt .= "Customer: " . ($cData['name'] ?: 'Unknown') . " | Role: " . ($cData['role'] ?: 'Unknown') . " | City: " . ($cData['city'] ?: 'Unknown') . "\n";
            if (!empty($global['global_knowledge'])) $combinedPrompt .= "Company Rules:\n" . mb_substr($global['global_knowledge'], 0, 3000) . "\n";
            $combinedPrompt .= "\nThe customer sent the attached voice message. Do TWO things:\n";
            $combinedPrompt .= "1) Transcribe what they said (key: \"transcript\")\n";
            $combinedPrompt .= "2) Write a warm, SHORT voice reply (max 3-4 sentences, no bullets, no emojis, natural speech) (key: \"reply\")\n";
            $combinedPrompt .= "Return valid JSON only: {\"transcript\": \"...\", \"reply\": \"...\"}";

            $transcribeParts = [
                ['inline_data' => ['mime_type' => $audioMime, 'data' => $audioB64]],
                ['text' => $combinedPrompt]
            ];
            $combinedResult = callGemini($apiKey, $transcribeParts, '', true);
            $parsed = @json_decode($combinedResult, true);
            $transcript = $parsed['transcript'] ?? 'Voice message received';
            $textReply  = isset($parsed['reply']) ? trim(strip_tags($parsed['reply'])) : '';

            // If JSON parse failed, fall back to treating full response as reply
            if (empty($textReply)) {
                $textReply = trim(preg_replace('/[*_`#>]/', '', strip_tags($combinedResult)));
            }
            $textReply = preg_replace('/[*_`#>]/', '', $textReply);

            // UPDATE incoming message payload with transcript for conversation history
            $pStmt = $pdo->prepare('SELECT payload FROM messages WHERE id=?');
            $pStmt->execute([$msgId]);
            $pArr = json_decode($pStmt->fetchColumn(), true) ?: [];
            $pArr['transcript'] = $transcript;
            $pdo->prepare('UPDATE messages SET payload=? WHERE id=?')->execute([json_encode($pArr), $msgId]);
            $text = "[Voice: $transcript]";

            // Convert reply to voice (Google Translate TTS → text fallback)
            $voiceFile = textToVoice($textReply, $apiKey);

            $replySent = false;
            if ($voiceFile && file_exists($voiceFile['path'])) {
                // Step 4: Upload audio to WhatsApp (use correct mime type)
                $mime = $voiceFile['mime'] ?? 'audio/mpeg';
                $mediaId = uploadToWhatsApp($voiceFile['path'], $mime, $token, $phoneId);
                if ($mediaId) {
                    // Step 5: Send as voice note
                    sendWhatsAppVoice($waUserId, $mediaId, $token, $phoneId);
                    $replySent = true;
                }
                // Clean up local file
                @unlink($voiceFile['path']);
            }

            // Fallback ONLY if ALL TTS methods failed
            if (!$replySent) {
                sendWhatsAppText($waUserId, $textReply, $token, $phoneId);
            }

            // Save to DB
            $outMid = bin2hex(random_bytes(16));
            $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, status) VALUES (?,?,?,?,?,?,?,?)')
               ->execute([$outMid, $convId, $waUserId, "ai_voice_$outMid", 'outbound', 'audio', $textReply, 'sent']);

            // Log
            $logId = bin2hex(random_bytes(16));
            $pdo->prepare('INSERT INTO ai_logs (id, customer_id, customer_message, ai_reply, provider, model) VALUES (?,?,?,?,?,?)')
               ->execute([$logId, $waUserId, '[Voice] ' . mb_substr($transcript, 0, 500), $textReply, 'gemini', 'gemini-2.0-flash']);

            exit;
        }
    }

    // ══════════════════════════════════════════════════════════════════════════
    // 🖼️  IMAGE SEARCH — Google Cloud Vision API + Gemini fallback
    // ══════════════════════════════════════════════════════════════════════════
    if ($msgType === 'image' && !empty($text)) {
        $imageData = @base64_encode(@file_get_contents($text));

        if ($imageData) {

            $keywords = '';
            $visionMethod = 'gemini'; // track which method was used

                // STEP 1A: Google Cloud Vision — Labels + Web Entities + Colors + OCR
            if (!empty($visionKey)) {
                $visionBody = [
                    'requests' => [[
                        'image'    => ['content' => $imageData],
                        'features' => [
                            ['type' => 'LABEL_DETECTION',     'maxResults' => 15],
                            ['type' => 'OBJECT_LOCALIZATION', 'maxResults' =>  5],
                            ['type' => 'IMAGE_PROPERTIES',    'maxResults' =>  5],
                            ['type' => 'WEB_DETECTION',       'maxResults' => 10],
                            ['type' => 'TEXT_DETECTION',      'maxResults' =>  5],
                        ]
                    ]]
                ];
                $ch = curl_init("https://vision.googleapis.com/v1/images:annotate?key={$visionKey}");
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($visionBody));
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
                curl_setopt($ch, CURLOPT_TIMEOUT, 10);
                $visionRes  = curl_exec($ch);
                curl_close($ch);

                $resp = @json_decode($visionRes, true)['responses'][0] ?? [];
                $labels = [];
                foreach (($resp['labelAnnotations'] ?? []) as $l) {
                    if (($l['score']??0) >= 0.55) $labels[] = strtolower($l['description']);
                }
                foreach (($resp['localizedObjectAnnotations'] ?? []) as $o) {
                    if (($o['score']??0) >= 0.5)  $labels[] = strtolower($o['name']);
                }
                // Web entities — most specific product names
                foreach (($resp['webDetection']['webEntities'] ?? []) as $we) {
                    if (($we['score']??0) >= 0.4 && !empty($we['description']))
                        $labels[] = strtolower($we['description']);
                }
                // Dominant colors
                foreach (($resp['imagePropertiesAnnotation']['dominantColors']['colors'] ?? []) as $c) {
                    if (($c['score']??0) >= 0.1) {
                        $cn = rgbToColorName(intval($c['color']['red']??0), intval($c['color']['green']??0), intval($c['color']['blue']??0));
                        if ($cn !== 'unknown') $labels[] = $cn;
                    }
                }
                // OCR text (catch brand name / SKU printed on image)
                $ocrRaw = $resp['textAnnotations'][0]['description'] ?? '';
                if (!empty($ocrRaw)) {
                    foreach (preg_split('/\s+/', strtolower(trim($ocrRaw))) as $w)
                        if (strlen($w) >= 3) $labels[] = $w;
                }
                if (!empty($labels)) {
                    $keywords = implode(' ', array_unique($labels));
                    $visionMethod = 'google_vision';
                }
            }

            // STEP 1B: Gemini deep visual analysis (ALWAYS runs alongside Vision)
            try {
                $gemParts = [
                    ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => $imageData]],
                    ['text' => 'Analyze this product photo. Extract comma-separated search keywords covering:
1. Product type (saree/kurti/lehenga/suit/dupatta/dress)
2. ALL colors (be exact: multicolor, pink-green, red with golden border)
3. Pattern/print (bandhani/banarasi/printed/embroidered/plain/floral/geometric/checks)
4. Border (golden border/zari border/contrast border/no border)
5. Fabric if visible (silk/cotton/georgette/chiffon/net/crepe)
6. Any text or brand or SKU visible on the image
Reply ONLY with comma-separated keywords. No sentences.']
                ];
                $gemKw = callGemini($apiKey, $gemParts);
                $gemKw = preg_replace('/[^\w\s,\x{0900}-\x{097F}]/u', ' ', $gemKw);
                $keywords = trim($keywords . ' ' . str_replace(',', ' ', $gemKw));
                $visionMethod = ($visionMethod === 'google_vision') ? 'vision+gemini' : 'gemini';
            } catch(Exception $e) {}

            // Sanitize
            $keywords = trim(preg_replace('/\s+/', ' ', preg_replace('/[^\w\s\x{0900}-\x{097F}]/u', ' ', $keywords)));

            // Save to message payload
            $pStmt = $pdo->prepare('SELECT payload FROM messages WHERE id=?');
            $pStmt->execute([$msgId]);
            $pArr = json_decode($pStmt->fetchColumn(), true) ?: [];
            $pArr['vision_desc'] = mb_substr($keywords, 0, 300);
            $pdo->prepare('UPDATE messages SET payload=? WHERE id=?')->execute([json_encode($pArr), $msgId]);
            $text = "[Image Search: " . mb_substr($keywords, 0, 200) . "]";

            // STEP 2: Scored catalogue search
            $products = searchCatalogue($pdo, $keywords);

            // STEP 2B: Gemini AI re-ranks — picks EXACT best visual match
            if (!empty($products) && count($products) > 1) {
                try {
                    $pList = '';
                    foreach ($products as $i => $p) {
                        $pList .= ($i+1).". SKU:{$p['sku']} | {$p['name']} | Colors:{$p['color']} | ".mb_substr(strip_tags($p['description']??''),0,100)."\n";
                    }
                    $rankParts = [
                        ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => $imageData]],
                        ['text' => "Look at the customer's image.\n\nCatalogue products:\n{$pList}\nWhich number (1,2,3...) BEST matches the image? Compare colors and pattern.\nReply with ONLY the number."]
                    ];
                    $rankReply = trim(callGemini($apiKey, $rankParts));
                    $bestIdx = (int)$rankReply - 1;
                    if ($bestIdx >= 0 && isset($products[$bestIdx])) {
                        $best = array_splice($products, $bestIdx, 1);
                        array_unshift($products, $best[0]);
                    }
                    $products = [$products[0]]; // Send only the best match
                } catch(Exception $e) {
                    $products = array_slice($products, 0, 1);
                }
            }



            // ── STEP 3: Send products or clear NOT FOUND response ──────────────────────
            if (!empty($products)) {
                // Send warm intro
                $custStmt = $pdo->prepare('SELECT name FROM customers WHERE wa_user_id=?');
                $custStmt->execute([$waUserId]);
                $cData = $custStmt->fetch();
                $name = $cData['name'] ?? '';
                $introText = "👀 " . ($name ? "{$name}, aapki" : "Aapki") . " photo dekh li! Catalogue mein matching products mile hain ❤️";
                sendWhatsAppText($waUserId, $introText, $token, $phoneId);
                usleep(300000);

                // Send each product — main photo + gallery + video + description
                sendProductsAsMedia($products, $waUserId, $token, $phoneId, $pdo, $convId, $waUserId);
                // Update conversation preview
                $pdo->prepare('UPDATE conversations SET last_message_at=NOW(), last_message_preview=? WHERE id=?')
                   ->execute(['📸 Product photos sent', $convId]);
                $finalReply = $introText . ' [' . count($products) . ' products sent]';

            } else {
                // ❌ CLEAR "NOT AVAILABLE" RESPONSE — fast, helpful, no confusion
                $notFoundMsg  = "❌ *Product Not Found in Catalogue*\n\n";
                $notFoundMsg .= "Sorry, is photo se koi matching product abhi catalogue mein nahi mila. 🙏\n\n";
                $notFoundMsg .= "💡 *Kya try kar sakte hain?*\n";
                $notFoundMsg .= "• Product ka *naam ya SKU* type karein\n";
                $notFoundMsg .= "• *Category* batayein: Saree / Kurti / Lehenga / Suit\n";
                $notFoundMsg .= "• *Color* ya *fabric* mention karein\n\n";
                $notFoundMsg .= "📞 Hamare team se directly baat karein: +918780336211";
                sendWhatsAppText($waUserId, $notFoundMsg, $token, $phoneId);
                $finalReply = $notFoundMsg;
            }

            // Save outbound + log
            $outMid = bin2hex(random_bytes(16));
            $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, status) VALUES (?,?,?,?,?,?,?,?)')
               ->execute([$outMid, $convId, $waUserId, "ai_img_$outMid", 'outbound', 'text', $finalReply, 'sent']);
            $logId = bin2hex(random_bytes(16));
            $pdo->prepare('INSERT INTO ai_logs (id, customer_id, customer_message, ai_reply, provider, model) VALUES (?,?,?,?,?,?)')
               ->execute([$logId, $waUserId, '[Image/' . $visionMethod . ': ' . mb_substr($keywords, 0, 150) . ']', $finalReply, 'gemini', 'gemini-2.0-flash']);

            exit;
        }
    }

    // ══════════════════════════════════════════════════════════════════════════
    // 💬  TEXT MESSAGE — Smart context-aware reply
    // ══════════════════════════════════════════════════════════════════════════

    // Fetch Knowledge Base — consolidated queries for speed
    $company    = $pdo->query('SELECT brand_name, about_company, business_hours FROM company_info WHERE id=1')->fetch() ?: [];
    $shipping   = $pdo->query('SELECT prepaid_charge, cod_charge, min_order_charge, free_shipping_rule, delivery_time FROM shipping_charges WHERE id=1')->fetch() ?: [];
    $return_p   = $pdo->query('SELECT return_allowed, return_days, return_conditions, damage_product_rule FROM return_policies WHERE id=1')->fetch() ?: [];
    $refund_p   = $pdo->query('SELECT refund_conditions, refund_time FROM refund_policies WHERE id=1')->fetch() ?: [];
    $wholesaler = $pdo->query('SELECT min_order_qty, wholesale_price_rule, payment_rule, dispatch_rule, gst_requirement FROM wholesaler_guides WHERE id=1')->fetch() ?: [];
    $retailer   = $pdo->query('SELECT how_to_order, payment_process, delivery_process FROM retailer_guides WHERE id=1')->fetch() ?: [];
    $reseller   = $pdo->query('SELECT booking_format, reseller_margin_rule, cod_prepaid_rule FROM reseller_guides WHERE id=1')->fetch() ?: [];
    $payment    = $pdo->query('SELECT * FROM payment_settings WHERE id=1')->fetch() ?: [];
    $gst        = $pdo->query('SELECT * FROM gst_settings WHERE id=1')->fetch() ?: [];
    $faqs       = $pdo->query("SELECT question, answer FROM faqs WHERE status=1 LIMIT 10")->fetchAll() ?: [];

    // Customer info (already fetched at top — reuse $cData)
    // Refresh from DB after any onboarding updates
    $custStmt = $pdo->prepare('SELECT name, phone, role, city, state, language FROM customers WHERE wa_user_id=?');
    $custStmt->execute([$waUserId]);
    $cData = $custStmt->fetch() ?: [];

    // Conversation history — last 6 messages for speed
    $hStmt = $pdo->prepare('SELECT direction, body, payload FROM messages WHERE conversation_id=? AND id != ? AND direction IN ("inbound","outbound") ORDER BY created_at DESC LIMIT 6');
    $hStmt->execute([$convId, $msgId]);
    $historyRows = array_reverse($hStmt->fetchAll());
    
    $history = [];
    foreach ($historyRows as $row) {
        $histText = $row['body'];
        if (!empty($row['payload'])) {
            $p = json_decode($row['payload'], true);
            if (!empty($p['vision_desc'])) {
                $histText = "[Image Search: " . $p['vision_desc'] . "]";
            } elseif (!empty($p['transcript'])) {
                $histText = "[Voice: " . $p['transcript'] . "]";
            }
        }
        $history[] = ['direction' => $row['direction'], 'body' => $histText];
    }

    // Build System Prompt
    $sysPrompt  = "You are a friendly, professional, human-like WhatsApp support agent for " . ($company['brand_name'] ?: 'our brand') . ".\n";
    $sysPrompt .= "Your goal: fast, accurate, conversational replies. Never sound like a robot.\n\n";

    $sysPrompt .= "=== COMPANY INFO ===\n" . ($company['about_company'] ?: '') . "\n";
    $sysPrompt .= "Business Hours: " . ($company['business_hours'] ?: 'Not specified') . "\n\n";

    $sysPrompt .= "=== SHIPPING ===\n";
    $sysPrompt .= "Prepaid: ₹" . ($shipping['prepaid_charge'] ?: '0') . " | COD: ₹" . ($shipping['cod_charge'] ?: '0') . " | Min Order: ₹" . ($shipping['min_order_charge'] ?: '0') . "\n";
    if (!empty($shipping['free_shipping_rule'])) $sysPrompt .= "Free Shipping: " . $shipping['free_shipping_rule'] . "\n";
    if (!empty($shipping['delivery_time'])) $sysPrompt .= "Delivery Time: " . $shipping['delivery_time'] . "\n\n";

    $sysPrompt .= "=== RETURN POLICY ===\n";
    $sysPrompt .= "Return Allowed: " . ($return_p['return_allowed'] ? 'Yes' : 'No') . " | Days: " . ($return_p['return_days'] ?: '7') . "\n";
    if (!empty($return_p['return_conditions'])) $sysPrompt .= "Conditions: " . $return_p['return_conditions'] . "\n";
    if (!empty($return_p['damage_product_rule'])) $sysPrompt .= "Damage: " . $return_p['damage_product_rule'] . "\n\n";

    $sysPrompt .= "=== REFUND POLICY ===\n";
    if (!empty($refund_p['refund_conditions'])) $sysPrompt .= $refund_p['refund_conditions'] . "\n";
    if (!empty($refund_p['refund_time'])) $sysPrompt .= "Refund Time: " . $refund_p['refund_time'] . "\n\n";

    $sysPrompt .= "=== WHOLESALER RULES ===\n";
    if (!empty($wholesaler['min_order_qty'])) $sysPrompt .= "Min Qty: " . $wholesaler['min_order_qty'] . "\n";
    if (!empty($wholesaler['wholesale_price_rule'])) $sysPrompt .= "Pricing: " . $wholesaler['wholesale_price_rule'] . "\n";
    if (!empty($wholesaler['payment_rule'])) $sysPrompt .= "Payment: " . $wholesaler['payment_rule'] . "\n";
    if (!empty($wholesaler['dispatch_rule'])) $sysPrompt .= "Dispatch: " . $wholesaler['dispatch_rule'] . "\n";
    if (!empty($wholesaler['gst_requirement'])) $sysPrompt .= "GST: " . $wholesaler['gst_requirement'] . "\n\n";

    $sysPrompt .= "=== RETAILER RULES ===\n";
    if (!empty($retailer['how_to_order'])) $sysPrompt .= "How to Order: " . $retailer['how_to_order'] . "\n";
    if (!empty($retailer['payment_process'])) $sysPrompt .= "Payment: " . $retailer['payment_process'] . "\n";
    if (!empty($retailer['delivery_process'])) $sysPrompt .= "Delivery: " . $retailer['delivery_process'] . "\n\n";

    $sysPrompt .= "=== RESELLER RULES ===\n";
    if (!empty($reseller['booking_format'])) $sysPrompt .= "Booking: " . $reseller['booking_format'] . "\n";
    if (!empty($reseller['reseller_margin_rule'])) $sysPrompt .= "Margin: " . $reseller['reseller_margin_rule'] . "\n";
    if (!empty($reseller['cod_prepaid_rule'])) $sysPrompt .= "COD/Prepaid: " . $reseller['cod_prepaid_rule'] . "\n\n";

    if (!empty($faqs)) {
        $sysPrompt .= "=== FAQs ===\n";
        foreach ($faqs as $f) $sysPrompt .= "Q: {$f['question']}\nA: {$f['answer']}\n";
        $sysPrompt .= "\n";
    }

    // === ENTIRE CATALOGUE KNOWLEDGE ===
    $allProducts = $pdo->query('SELECT sku, name, price, stock FROM product_info WHERE active=1 LIMIT 300')->fetchAll();
    if (!empty($allProducts)) {
        $sysPrompt .= "=== PRODUCT CATALOGUE (Use this to answer price/stock/SKU queries) ===\n";
        foreach ($allProducts as $p) {
            $sysPrompt .= "SKU: {$p['sku']} | Name: {$p['name']} | Price: ₹{$p['price']} | Stock: {$p['stock']}\n";
        }
        $sysPrompt .= "\n";
    }

    if (!empty($ai['global_knowledge'])) $sysPrompt .= "=== GLOBAL GUIDELINES ===\n" . $ai['global_knowledge'] . "\n\n";

    // === PAYMENT (COD / PREPAID) ===
    if (!empty($payment)) {
        $sysPrompt .= "=== PAYMENT METHODS ===\n";
        $sysPrompt .= "COD: " . ($payment['cod_available'] ? 'Available ✅' : 'Not Available ❌') . "\n";
        $sysPrompt .= "Prepaid: " . (($payment['prepaid_available'] ?? 1) ? 'Available ✅' : 'Not Available ❌') . "\n";
        if (!empty($payment['payment_methods'])) $sysPrompt .= "Accepted Methods: " . $payment['payment_methods'] . "\n";
        if (!empty($payment['cod_extra_charge'])) $sysPrompt .= "COD Extra Charge: ₹" . $payment['cod_extra_charge'] . "\n";
        if (!empty($payment['cod_rules'])) $sysPrompt .= "COD Rules: " . $payment['cod_rules'] . "\n";
        if (!empty($payment['prepaid_discount'])) $sysPrompt .= "Prepaid Benefit: " . $payment['prepaid_discount'] . "\n";
        if (!empty($payment['payment_details'])) $sysPrompt .= "Payment Details: " . $payment['payment_details'] . "\n";
        $sysPrompt .= "\n";
    }

    // === GST SUPPORT ===
    if (!empty($gst)) {
        $sysPrompt .= "=== GST & TAX INFO ===\n";
        $sysPrompt .= "GST Registered: " . ($gst['gst_registered'] ? 'Yes ✅' : 'No ❌') . "\n";
        if (!empty($gst['gstin'])) $sysPrompt .= "GSTIN: " . $gst['gstin'] . "\n";
        if (!empty($gst['gst_rate'])) $sysPrompt .= "GST Rate: " . $gst['gst_rate'] . "%\n";
        $sysPrompt .= "Invoice Available: " . ($gst['gst_invoice_available'] ? 'Yes ✅' : 'No ❌') . "\n";
        if (!empty($gst['gst_notes'])) $sysPrompt .= "GST Notes: " . $gst['gst_notes'] . "\n";
        $sysPrompt .= "\n";
    }

    // Check if this is a media request — if YES, send product media directly
    $isProductSearch = preg_match('/show me|send me|catalogue|catalog|dikhao|bhejo|share karo|photo|image|pic/i', $text);
    if ($isProductSearch) {
        $products = searchCatalogue($pdo, $text);
        if (!empty($products)) {
            // Send AI intro message first
            $introText = "🛍️ Aapke liye humne catalogue check kiya! Yeh matching products mile hain ❤️";
            sendWhatsAppText($waUserId, $introText, $token, $phoneId);
            usleep(300000);

            // Send each product with all photos, gallery, video, description
            sendProductsAsMedia($products, $waUserId, $token, $phoneId, $pdo, $convId, $waUserId);
            // Update conversation preview
            $pdo->prepare('UPDATE conversations SET last_message_at=NOW(), last_message_preview=? WHERE id=?')
               ->execute(['📸 Product photos sent', $convId]);

            // Save & log
            $outMid = bin2hex(random_bytes(16));
            $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, status) VALUES (?,?,?,?,?,?,?,?)')
               ->execute([$outMid, $convId, $waUserId, "ai_prod_$outMid", 'outbound', 'text', $introText, 'sent']);
            $logId = bin2hex(random_bytes(16));
            $pdo->prepare('INSERT INTO ai_logs (id, customer_id, customer_message, ai_reply, provider, model) VALUES (?,?,?,?,?,?)')
               ->execute([$logId, $waUserId, mb_substr($text, 0, 500), $introText . ' [+ product media sent]', 'gemini', 'gemini-2.0-flash']);
            exit;
        }
        // No products found — fall through to normal AI reply
        $productSection = "\n=== NOTE ===\nCustomer asked about a product but nothing found in catalogue. Tell them you'll check and get back.\n";
        $sysPrompt .= $productSection;
    }

    $sysPrompt .= "=== CUSTOMER PROFILE ===\n";
    $sysPrompt .= "Name: " . ($cData['name'] ?: 'Unknown') . "\n";
    $sysPrompt .= "Language: " . ($cData['language'] ?: 'Unknown') . "\n";
    $sysPrompt .= "City: " . ($cData['city'] ?: 'Unknown') . "\n";
    $sysPrompt .= "State: " . ($cData['state'] ?: 'Unknown') . "\n";
    $sysPrompt .= "Role: " . ($cData['role'] ?: 'Unknown') . "\n\n";

    if (empty($cData['language']) || empty($cData['name']) || empty($cData['city']) || empty($cData['state']) || empty($cData['role'])) {
        $sysPrompt .= "=== ONBOARDING FLOW (CRITICAL) ===\n";
        $sysPrompt .= "The customer's profile is incomplete. You MUST ask them for the missing details ONE BY ONE in this EXACT order:\n";
        if (empty($cData['language'])) {
            $sysPrompt .= "1. Ask for their preferred Language (We support ALL Indian languages: Hindi, English, Gujarati, Marathi, Bengali, Tamil, Telugu, Kannada, Malayalam, etc.). Do not ask anything else yet.\n";
        } elseif (empty($cData['name'])) {
            $sysPrompt .= "1. Ask for their Name. Do not ask anything else yet.\n";
        } elseif (empty($cData['city']) || empty($cData['state'])) {
            $sysPrompt .= "1. Ask for their City and State. Do not ask anything else yet.\n";
        } elseif (empty($cData['role'])) {
            $sysPrompt .= "1. Ask if they are a Wholesaler, Retailer, or Reseller. Do not ask anything else yet.\n";
        }
        $sysPrompt .= "DO NOT answer other queries until onboarding is complete. Be polite and welcoming.\n";
    }

    $sysPrompt .= "=== CONVERSATION HISTORY ===\n";
    foreach ($history as $h) {
        $role = $h['direction'] === 'inbound' ? 'Customer' : 'You (Agent)';
        $hBody = trim($h['body']);
        
        // If it's a raw media URL, sanitize for cleaner context
        if (preg_match('/\.(ogg|mp3|mp4|m4a|wav|opus|jpg|jpeg|png|webp)/i', $hBody) && strpos($hBody, 'http') === 0) {
            $hBody = "[Sent a media file]";
        }
        
        // Purge the outdated AI statement about not hearing audio
        if (strpos($hBody, 'ऑडियो मैसेज नहीं सुन पाता') !== false || strpos($hBody, 'audio message') !== false) {
            continue;
        }
        
        $sysPrompt .= "$role: {$hBody}\n";
    }

    $sysPrompt .= "\n=== STRICT INSTRUCTIONS ===\n";
    $sysPrompt .= "1. TONE: Warm, human, WhatsApp-style. Use 1-2 emojis. Short paragraphs. Bullet points for lists.\n";
    $sysPrompt .= "2. LANGUAGE: You MUST reply in the customer's preferred Language (" . ($cData['language'] ?: 'detect from their message') . "). You are fluent in ALL Indian languages.\n";
    $sysPrompt .= "3. KNOWLEDGE: Only use info from KNOWLEDGE BASE above. If not found, say our team will get back shortly.\n";
    $sysPrompt .= "4. IMPORTANT: You CAN hear voice notes perfectly now. Never tell the customer 'I cannot hear audio' or similar excuses.\n";
    $sysPrompt .= "5. If catalogue products are listed above, mention them naturally with name + price.\n";
    $sysPrompt .= "6. PROFILE: If customer provides Name, City, State, Language, or Role, add :::PROFILE_UPDATE={\"name\":\"\",\"city\":\"\",\"state\":\"\",\"language\":\"\",\"role\":\"\"}::: at very end.\n";
    // GST billing rule — read live rate from DB
    $gstRate = !empty($gst['gst_rate']) ? (float)$gst['gst_rate'] : 5.0;
    $sysPrompt .= "7. BILLING RULE (MANDATORY): Whenever you create any bill, quote, or order summary, you MUST always add {$gstRate}% GST on the product price.\n";
    $sysPrompt .= "   Bill format (ALWAYS follow this):\n";
    $sysPrompt .= "   - Product Price: ₹X\n";
    $sysPrompt .= "   - GST ({$gstRate}%): ₹Y  (= X × {$gstRate}/100, rounded to nearest rupee)\n";
    $sysPrompt .= "   - Delivery Charge: ₹Z  (from shipping settings)\n";
    $sysPrompt .= "   - COD Charge: ₹W  (only if COD, from payment settings)\n";
    $sysPrompt .= "   - *Total: ₹(X+Y+Z+W)*\n";
    $sysPrompt .= "   Always calculate GST correctly. Do NOT skip GST. NEVER show total without GST added.\n";

    $parts = [['text' => "Customer's message: " . $text]];

    // ── MORE PHOTOS / VIDEO TRIGGER ───────────────────────────────────────────
    $isMorePhotosReq = preg_match('/more photo|more colour|more color|sab photo|all photo|gallery|video bhejo|video send|full catalogue|sabhi rang|aur photo|aur rang|more image|send all|video isaka|video dikhao|video dekh|video chahiye|video dena|video wala|photos chahiye|sab rang|dikhao|dikha do/i', $text);
    if ($isMorePhotosReq) {
        $foundProducts = [];

        // ── LOOKUP 1: last_product_sku in customers table (fastest) ───────────
        try {
            // Add column if not exists (safe)
            try { $pdo->exec('ALTER TABLE customers ADD COLUMN last_product_sku VARCHAR(100) DEFAULT NULL'); } catch(Exception $ex) {}
            $skuRow = $pdo->prepare('SELECT last_product_sku FROM customers WHERE wa_user_id=?');
            $skuRow->execute([$waUserId]);
            $lastSku = $skuRow->fetchColumn();
            if ($lastSku) {
                $skuStmt = $pdo->prepare('SELECT sku, name, price, stock, color, main_image, gallery_images, video, description FROM product_info WHERE active=1 AND sku=? LIMIT 1');
                $skuStmt->execute([$lastSku]);
                $foundProducts = $skuStmt->fetchAll();
            }
        } catch(Exception $ex) {}

        // ── LOOKUP 2: Parse SKU from recent outbound detail messages ─────────
        if (empty($foundProducts)) {
            $outboundStmt = $pdo->prepare(
                "SELECT body FROM messages WHERE conversation_id=? AND direction='outbound' AND body LIKE '%SKU:%' ORDER BY created_at DESC LIMIT 5"
            );
            $outboundStmt->execute([$convId]);
            foreach ($outboundStmt->fetchAll() as $om) {
                if (preg_match('/`([A-Za-z0-9\-_]+)`/', $om['body'], $skuMatch)) {
                    $skuStmt = $pdo->prepare('SELECT sku, name, price, stock, color, main_image, gallery_images, video, description FROM product_info WHERE active=1 AND sku=? LIMIT 1');
                    $skuStmt->execute([$skuMatch[1]]);
                    $foundProducts = $skuStmt->fetchAll();
                    if (!empty($foundProducts)) break;
                }
            }
        }

        // ── LOOKUP 3: Search recent inbound text messages ────────────────────
        if (empty($foundProducts)) {
            $lastProdStmt = $pdo->prepare(
                "SELECT body FROM messages WHERE conversation_id=? AND direction='inbound' AND created_at > DATE_SUB(NOW(), INTERVAL 60 MINUTE) ORDER BY created_at DESC LIMIT 10"
            );
            $lastProdStmt->execute([$convId]);
            foreach ($lastProdStmt->fetchAll() as $rm) {
                if (empty(trim($rm['body'])) || strlen(trim($rm['body'])) < 3) continue;
                $rmProds = searchCatalogue($pdo, $rm['body']);
                if (!empty($rmProds)) { $foundProducts = $rmProds; break; }
            }
        }

        if (!empty($foundProducts)) {
            $p0 = $foundProducts[0];
            $gallery = !empty($p0['gallery_images']) ? (is_array($p0['gallery_images']) ? $p0['gallery_images'] : json_decode($p0['gallery_images'], true)) : [];
            $hasGallery = !empty($gallery);
            $hasVideo   = !empty(trim($p0['video'] ?? ''));

            if (!$hasGallery && !$hasVideo) {
                $noMediaMsg = "Sorry, is product ki abhi sirf main photo available hai. Gallery aur video jald hi add kiya jayega! 🙏";
                sendWhatsAppText($waUserId, $noMediaMsg, $token, $phoneId);
                $outMid = bin2hex(random_bytes(16));
                $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, status) VALUES (?,?,?,?,?,?,?,?)')
                   ->execute([$outMid, $convId, $waUserId, "ai_nomedia_{$outMid}", 'outbound', 'text', $noMediaMsg, 'sent']);
            } else {
                $ackMsg = "📸 " . $p0['name'] . " ki saari photos" . ($hasVideo ? " aur video" : "") . " bhej raha hoon!";
                sendWhatsAppText($waUserId, $ackMsg, $token, $phoneId);
                usleep(300000);
                sendProductFullMedia($foundProducts, $waUserId, $token, $phoneId, $pdo, $convId, $waUserId);
                $pdo->prepare('UPDATE conversations SET last_message_at=NOW(), last_message_preview=? WHERE id=?')->execute(['📸 All photos sent', $convId]);
                $outMid = bin2hex(random_bytes(16));
                $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, status) VALUES (?,?,?,?,?,?,?,?)')
                   ->execute([$outMid, $convId, $waUserId, "ai_more_{$outMid}", 'outbound', 'text', $ackMsg, 'sent']);
            }
            exit;
        }
    }

    $aiReply = callGemini($apiKey, $parts, $sysPrompt);
    // Strip any [Simulated ...] or fake placeholders the AI might generate
    $aiReply = preg_replace('/\[Simulated[^\]]*\]/i', '', $aiReply);
    $aiReply = trim($aiReply);

    // ── SMART PAYMENT QR DISPATCH ──────────────────────────────────────────
    $paymentIntent = preg_match('/payment|pay|how to pay|pay kaise karein|qr code|qr bhenjo|details|confirm|order|upi|gpay|bank transfer|account/i', $text);
    $qrSent = false;
    if ($paymentIntent && !empty($payment['payment_qr'])) {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'];
        $baseUrl = "{$protocol}://{$host}";
        $qrUrl = (strpos($payment['payment_qr'], 'http') === 0) ? $payment['payment_qr'] : $baseUrl . '/' . ltrim($payment['payment_qr'], '/');
        
        $qrCaption = "🏷️ *Payment Details*\n\n";
        if (!empty($payment['payment_details'])) $qrCaption .= $payment['payment_details'] . "\n\n";
        $qrCaption .= "Scan this QR code to complete your payment. 🙏";
        
        sendWhatsAppImage($waUserId, $qrUrl, $qrCaption, $token, $phoneId);
        usleep(300000);
        $qrSent = true;
    }

    $finalReply = $aiReply;
    if (preg_match('/:::PROFILE_UPDATE=(.*?):::/s', $aiReply, $matches)) {
        $finalReply = trim(str_replace($matches[0], '', $aiReply));
        $pData = json_decode($matches[1], true);
        if ($pData) {
            if (!empty($pData['name'])) $pdo->prepare('UPDATE customers SET name=? WHERE wa_user_id=?')->execute([$pData['name'], $waUserId]);
            if (!empty($pData['city'])) $pdo->prepare('UPDATE customers SET city=? WHERE wa_user_id=?')->execute([$pData['city'], $waUserId]);
            if (!empty($pData['state'])) $pdo->prepare('UPDATE customers SET state=? WHERE wa_user_id=?')->execute([$pData['state'], $waUserId]);
            if (!empty($pData['language'])) $pdo->prepare('UPDATE customers SET language=? WHERE wa_user_id=?')->execute([$pData['language'], $waUserId]);
            if (!empty($pData['role']) && in_array(ucfirst(strtolower($pData['role'])), ['Retailer', 'Wholesaler', 'Reseller'])) {
                $roleName = ucfirst(strtolower($pData['role']));
                try { $pdo->prepare('UPDATE customers SET role=? WHERE wa_user_id=?')->execute([$roleName, $waUserId]); } catch(Exception $e){}
                try { $pdo->prepare('UPDATE customers SET customer_type=? WHERE wa_user_id=?')->execute([strtolower($roleName), $waUserId]); } catch(Exception $e){}
                
                // Auto-create and assign label
                try {
                    $lStmt = $pdo->prepare('SELECT id FROM labels WHERE LOWER(name)=?');
                    $lStmt->execute([strtolower($roleName)]);
                    $lbl = $lStmt->fetch();
                    if ($lbl) {
                        $lblId = $lbl['id'];
                    } else {
                        $lblId = bin2hex(random_bytes(16));
                        $color = '#25D366'; // Retailer Green
                        if ($roleName === 'Wholesaler') $color = '#3b82f6'; // Blue
                        if ($roleName === 'Reseller') $color = '#a855f7'; // Purple
                        $pdo->prepare('INSERT INTO labels (id, name, color) VALUES (?,?,?)')->execute([$lblId, $roleName, $color]);
                    }
                    $pdo->prepare('UPDATE customers SET label_id=? WHERE wa_user_id=?')->execute([$lblId, $waUserId]);
                } catch(Exception $e) {}
            }
        }
    }

    if (!empty(trim($finalReply))) {
        sendWhatsAppText($waUserId, $finalReply, $token, $phoneId);
        
        $outMid = bin2hex(random_bytes(16));
        $pdo->prepare('INSERT INTO messages (id, conversation_id, customer_id, meta_message_id, direction, type, body, status) VALUES (?,?,?,?,?,?,?,?)')
           ->execute([$outMid, $convId, $waUserId, "ai_$outMid", 'outbound', 'text', $finalReply, 'sent']);

        $logId = bin2hex(random_bytes(16));
        $pdo->prepare('INSERT INTO ai_logs (id, customer_id, customer_message, ai_reply, provider, model) VALUES (?,?,?,?,?,?)')
           ->execute([$logId, $waUserId, mb_substr($text, 0, 500), $finalReply . ($qrSent ? ' [+ QR Sent]' : ''), 'gemini', 'gemini-2.0-flash']);
    }

} catch (Exception $e) {
    try {
        $logId = bin2hex(random_bytes(16));
        $pdo->prepare('INSERT INTO ai_logs (id, customer_id, customer_message, provider, error_message) VALUES (?,?,?,?,?)')
           ->execute([$logId, $waUserId, mb_substr($text ?? '', 0, 500), 'error', $e->getMessage()]);
    } catch(Exception $x){}
}
