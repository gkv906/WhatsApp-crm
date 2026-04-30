<?php
// routes/ai.php — AI settings and Knowledge Base controls
$u = auth_user();

$action = $_GET['action'] ?? '';

function ensure_tables_exist($pdo) {
    try {
        $pdo->query('SELECT global_knowledge FROM ai_settings LIMIT 1');
    } catch (Exception $e) {
        try { $pdo->exec('ALTER TABLE ai_settings ADD COLUMN welcome_message TEXT'); } catch (Exception $ex1) {}
        try { $pdo->exec('ALTER TABLE ai_settings ADD COLUMN global_knowledge TEXT'); } catch (Exception $ex2) {}
        try { $pdo->exec('ALTER TABLE customers ADD COLUMN role VARCHAR(100)'); } catch (Exception $ex3) {}
        try { $pdo->exec('ALTER TABLE customers ADD COLUMN city VARCHAR(255)'); } catch (Exception $ex4) {}
    }
    // Auto-create new tables if missing (safe, non-destructive)
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS payment_settings (
          id INT PRIMARY KEY DEFAULT 1,
          cod_available TINYINT(1) DEFAULT 1,
          prepaid_available TINYINT(1) DEFAULT 1,
          payment_methods TEXT,
          cod_extra_charge DECIMAL(10,2) DEFAULT 0.00,
          cod_rules TEXT,
          prepaid_discount TEXT,
          payment_details TEXT,
          payment_qr TEXT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec('INSERT IGNORE INTO payment_settings (id) VALUES (1)');
    } catch (Exception $ex) {}
    // Always try to add column — fails silently if already exists
    try { $pdo->exec("ALTER TABLE payment_settings ADD COLUMN payment_qr TEXT"); } catch (Exception $e) {}

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS gst_settings (
          id INT PRIMARY KEY DEFAULT 1,
          gst_registered TINYINT(1) DEFAULT 0,
          gstin VARCHAR(20),
          gst_rate DECIMAL(5,2) DEFAULT 0.00,
          gst_invoice_available TINYINT(1) DEFAULT 0,
          gst_notes TEXT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec('INSERT IGNORE INTO gst_settings (id) VALUES (1)');
    } catch (Exception $ex) {}
}

if ($action === 'run_schema' && $method === 'POST') {
    $pdo = db();
    try {
        $sql = file_get_contents(dirname(__DIR__) . '/ai_schema.sql');
        $queries = explode(';', $sql);
        foreach ($queries as $q) {
            $q = trim($q);
            if ($q) $pdo->exec($q);
        }
        json_ok(['success' => true, 'message' => 'Database schema updated']);
    } catch (Exception $e) {
        json_err('Schema update failed: ' . $e->getMessage());
    }
}

if ($action === 'settings') {
    $pdo = db();
    ensure_tables_exist($pdo);
    if ($method === 'GET') {
        try {
            $stmt = $pdo->query('SELECT * FROM ai_settings WHERE id=1');
            json_ok($stmt->fetch() ?: (object)[]);
        } catch (Exception $e) {
            json_ok((object)[]);
        }
    }
    if ($method === 'POST' || $method === 'PUT' || $method === 'PATCH') {
        $b = body();
        $fields = [];
        $vals = [];
        
        // Support fields map
        $allowed = [
            'provider', 'gemini_api_key', 'gemini_model', 'gemini_temp', 'gemini_tokens',
            'openai_api_key', 'openai_model', 'openai_temp', 'openai_tokens',
            'google_vision_api_key', 'google_project_id', 'vision_search_location', 'product_set_id',
            'image_matching', 'min_match_accuracy', 'enable_image_search', 'image_search_engine',
            'manual_product_mapping', 'auto_reply_price', 'human_review_before_reply',
            'high_confidence_threshold', 'low_confidence_threshold', 'auto_send',
            'medium_confidence_confirmation', 'low_confidence_handover',
            'auto_detect_language', 'default_language', 'reply_tone', 'short_reply_mode', 'sales_friendly_mode',
            'welcome_message', 'global_knowledge'
        ];
        
        foreach ($allowed as $col) {
            if (isset($b[$col])) {
                $fields[] = "$col=?";
                $vals[] = $b[$col];
            }
        }
        
        if ($fields) {
            $vals[] = 1;
            $sql = 'UPDATE ai_settings SET ' . implode(',', $fields) . ' WHERE id=?';
            $pdo->prepare($sql)->execute($vals);
        }
        $stmt = $pdo->query('SELECT * FROM ai_settings WHERE id=1');
        json_ok($stmt->fetch());
    }
}

if ($action === 'knowledge') {
    try {
    $pdo = db();
    ensure_tables_exist($pdo);
    if ($method === 'GET') {
        $safeQ = function($pdo, $sql, $multi = false) {
            try {
                $r = $pdo->query($sql);
                return $multi ? ($r->fetchAll() ?: []) : ($r->fetch() ?: []);
            } catch (Exception $e) {
                return $multi ? [] : [];
            }
        };

        $data = [
            'company'   => $safeQ($pdo, 'SELECT * FROM company_info WHERE id=1'),
            'shipping'  => $safeQ($pdo, 'SELECT * FROM shipping_charges WHERE id=1'),
            'return'    => $safeQ($pdo, 'SELECT * FROM return_policies WHERE id=1'),
            'refund'    => $safeQ($pdo, 'SELECT * FROM refund_policies WHERE id=1'),
            'wholesaler'=> $safeQ($pdo, 'SELECT * FROM wholesaler_guides WHERE id=1'),
            'retailer'  => $safeQ($pdo, 'SELECT * FROM retailer_guides WHERE id=1'),
            'reseller'  => $safeQ($pdo, 'SELECT * FROM reseller_guides WHERE id=1'),
            'payment'   => $safeQ($pdo, 'SELECT * FROM payment_settings WHERE id=1'),
            'gst'       => $safeQ($pdo, 'SELECT * FROM gst_settings WHERE id=1'),
            'faqs'      => $safeQ($pdo, 'SELECT * FROM faqs ORDER BY created_at DESC', true),
        ];
        json_ok($data);
    }
    if ($method === 'POST') {
        $b = body();
        $target = $_GET['target'] ?? '';
        
        if ($target === 'faqs') {
            $id = $b['id'] ?? bin2hex(random_bytes(16));
            $pdo->prepare('INSERT INTO faqs (id, question, answer, category, status) 
                           VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE question=VALUES(question), answer=VALUES(answer), category=VALUES(category), status=VALUES(status)')
                ->execute([$id, $b['question'] ?? '', $b['answer'] ?? '', $b['category'] ?? '', $b['status'] ?? 1]);
            json_ok(['success' => true]);
        }
        
        // General tables with ID=1
        $single_row_tables = ['company', 'shipping', 'return', 'refund', 'wholesaler', 'retailer', 'reseller', 'payment', 'gst'];
        if (in_array($target, $single_row_tables)) {
            $tbl = $target . '_info';
            if ($target === 'shipping')  $tbl = 'shipping_charges';
            if ($target === 'payment')   $tbl = 'payment_settings';
            if ($target === 'gst')       $tbl = 'gst_settings';
            if (in_array($target, ['return', 'refund'])) $tbl = $target . '_policies';
            if (in_array($target, ['wholesaler', 'retailer', 'reseller'])) $tbl = $target . '_guides';
            
            $fields = [];
            $vals = [];
            
            // Read columns dynamically
            $stmt = $pdo->query("DESCRIBE $tbl");
            $cols = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            foreach ($cols as $col) {
                if ($col === 'id') continue;
                if (isset($b[$col])) {
                    $fields[] = "$col=?";
                    $vals[] = $b[$col];
                }
            }
            
            if ($fields) {
                $vals[] = 1;
                $pdo->prepare("UPDATE $tbl SET " . implode(',', $fields) . " WHERE id=?")->execute($vals);
            }
            json_ok(['success' => true]);
        }
        json_err('Invalid target specified');
    }
    if ($method === 'DELETE') {
        $target = $_GET['target'] ?? '';
        if ($target === 'faqs' && !empty($_GET['id'])) {
            $pdo->prepare('DELETE FROM faqs WHERE id=?')->execute([$_GET['id']]);
            json_ok(['success' => true]);
        }
        json_err('Invalid deletion criteria');
    }
    } catch (Exception $e) {
        // Return partial empty data so the UI still loads — never crash
        json_ok([
            'company'=>[],'shipping'=>[],'return'=>[],'refund'=>[],
            'wholesaler'=>[],'retailer'=>[],'reseller'=>[],
            'payment'=>[],'gst'=>[],'faqs'=>[],
            '_error' => $e->getMessage()
        ]);
    }
}

if ($action === 'logs') {
    $pdo = db();
    ensure_tables_exist($pdo);
    if ($method === 'GET') {
        $stmt = $pdo->query('SELECT * FROM ai_logs ORDER BY created_at DESC LIMIT 100');
        json_ok($stmt->fetchAll());
    }
}

if ($action === 'generate_product' && $method === 'POST') {
    $b = body();
    $rawText = $b['text'] ?? '';
    if (!$rawText) json_err('Text is required');
    
    $pdo = db();
    $ai = $pdo->query('SELECT * FROM ai_settings WHERE id=1')->fetch();
    $key = trim($ai['gemini_api_key'] ?? '');
    
    if (empty($key)) json_err('Gemini API Key is missing in AI Agent settings');
    
    $sysPrompt = "You are an expert e-commerce copywriter. You will receive raw supplier text or a messy description. ";
    $sysPrompt .= "Extract the product name and price if they exist. ";
    $sysPrompt .= "Rewrite the description to be highly professional, eye-catching, and formatted beautifully with emojis for a WhatsApp or e-commerce catalog. Use bullet points for key features. ";
    $sysPrompt .= "Respond STRICTLY in JSON format with exactly 3 keys: \"name\", \"price\" (as a number or 0), and \"description\".";
    
    $gModel = 'gemini-2.5-flash';
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$gModel}:generateContent?key={$key}";
    
    $postData = [
        'contents' => [['role' => 'user', 'parts' => [['text' => $sysPrompt . "\n\nRaw text:\n" . $rawText]]]],
        'generationConfig' => ['responseMimeType' => 'application/json']
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $res = curl_exec($ch);
    $curlErr = curl_error($ch);
    curl_close($ch);
    
    if ($curlErr) json_err('cURL Error: ' . $curlErr);
    
    $json = json_decode($res, true);
    if (isset($json['error'])) json_err('Gemini API Error: ' . $json['error']['message']);
    
    $aiReply = $json['candidates'][0]['content']['parts'][0]['text'] ?? '';
    $parsed = json_decode($aiReply, true);
    
    if (!$parsed) json_err('Failed to parse AI response');
    json_ok($parsed);
}

// ─── TEST GEMINI API ───
if ($action === 'ai' && $sub === 'test_ai') {
    $pdo = db();
    try { $pdo->exec('ALTER TABLE ai_logs ADD COLUMN error_message TEXT'); } catch(Exception $x){}
    
    $ai = $pdo->query('SELECT * FROM ai_settings WHERE id=1')->fetch();
    $key = trim($ai['gemini_api_key'] ?? '');

    $result = [
        'provider'   => $ai['provider'] ?? 'not_set',
        'model'      => $ai['gemini_model'] ?? 'not_set',
        'key_length' => strlen($key),
        'key_prefix' => substr($key, 0, 8) . '...',
    ];

    if (empty($key)) {
        $result['status'] = 'FAILED';
        $result['error']  = 'Gemini API Key is EMPTY — save it in AI Agent → Providers tab!';
        json_ok($result);
    }

    $gModel = $ai['gemini_model'] ?: 'gemini-2.5-flash';
    if (strpos($gModel, '1.5') !== false || strpos($gModel, '2.0') !== false) {
        $gModel = 'gemini-2.5-flash';
    }
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$gModel}:generateContent?key={$key}";
    $postData = ['contents' => [['role' => 'user', 'parts' => [['text' => 'Reply with exactly 3 words: AI is working']]]]];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $res = curl_exec($ch);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $json = json_decode($res, true);
    $result['curl_error'] = $curlErr ?: null;
    $result['api_error']  = $json['error']['message'] ?? null;
    $result['ai_reply']   = $json['candidates'][0]['content']['parts'][0]['text'] ?? 'EMPTY';
    $result['status']     = (!$curlErr && !isset($json['error']) && $result['ai_reply'] !== 'EMPTY') ? 'SUCCESS ✅' : 'FAILED ❌';
    json_ok($result);
}

json_err('Method not allowed', 405);
