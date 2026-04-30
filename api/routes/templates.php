<?php
// routes/templates.php
$u = auth_user();

if ($method === 'GET' && !$id) {
    $rows = db()->query('SELECT * FROM templates ORDER BY created_at DESC')->fetchAll();
    foreach ($rows as &$r) $r['variables'] = json_decode($r['variables'] ?? '[]', true);
    json_ok($rows);
}

if ($method === 'GET' && $id) {
    $stmt = db()->prepare('SELECT * FROM templates WHERE id = ?');
    $stmt->execute([$id]);
    $t = $stmt->fetch();
    if (!$t) json_err('Not found', 404);
    $t['variables'] = json_decode($t['variables'] ?? '[]', true);
    json_ok($t);
}

$action = $_GET['action'] ?? '';

// Handle POST delete override
if ($method === 'POST' && $id && $action === 'delete') {
    db()->prepare('DELETE FROM templates WHERE id = ?')->execute([$id]);
    json_ok(['deleted' => true]);
}

// Handle POST sync
if ($method === 'POST' && $id === 'sync') {
    try {
        $stmt = db()->query("SELECT waba_id, meta_access_token FROM whatsapp_settings LIMIT 1");
        $settings = $stmt->fetch();
        
        if (empty($settings['waba_id']) || empty($settings['meta_access_token'])) {
            json_err("WhatsApp API is not configured. Please set WABA ID and Access Token in Settings.", 400);
        }
        
        $url = "https://graph.facebook.com/v18.0/{$settings['waba_id']}/message_templates?limit=100";
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$settings['meta_access_token']}"]);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($code !== 200) {
            $err = json_decode($res, true);
            json_err("Meta API Error: " . ($err['error']['message'] ?? 'Unknown error'), 400);
        }
        
        $data = json_decode($res, true);
        $synced = 0;
        foreach ($data['data'] as $t) {
            $body = '';
            foreach ($t['components'] as $c) {
                if ($c['type'] === 'BODY') $body = $c['text'];
            }
            $statusMap = ['APPROVED' => 'approved', 'PENDING' => 'pending', 'REJECTED' => 'rejected'];
            $status = $statusMap[$t['status']] ?? 'draft';
            $metaId = $t['id']; 
            
            $stmt = db()->prepare("INSERT INTO templates (id, name, language, category, body, status, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE status=?, body=?, category=?");
                
            $stmt->execute([
                $metaId, $t['name'], $t['language'], $t['category'], $body, $status, $u['sub'],
                $status, $body, $t['category']
            ]);
            $synced++;
        }
        
        json_ok(['synced' => $synced]);
    } catch (PDOException $e) {
        json_err('Database error: ' . $e->getMessage(), 500);
    }
}

// Handle POST create
if ($method === 'POST' && !$id) {
    $b = body();
    if (empty($b['name']) || empty($b['body'])) json_err('name and body required');
    $tid = bin2hex(random_bytes(16));
    db()->prepare('INSERT INTO templates (id, name, language, category, body, variables, status, created_by)
                   VALUES (?,?,?,?,?,?,?,?)')
       ->execute([$tid, $b['name'], $b['language'] ?? 'en', $b['category'] ?? 'MARKETING',
                  $b['body'], json_encode($b['variables'] ?? []), $b['status'] ?? 'draft', $u['sub']]);
    $stmt = db()->prepare('SELECT * FROM templates WHERE id = ?');
    $stmt->execute([$tid]);
    $t = $stmt->fetch();
    $t['variables'] = json_decode($t['variables'], true);
    json_ok($t, 201);
}

if (($method === 'PUT' || $method === 'PATCH') && $id) {
    $b = body();
    $allowed = ['name','language','category','body','status'];
    $fields = []; $vals = [];
    foreach ($allowed as $f) { if (isset($b[$f])) { $fields[] = "$f=?"; $vals[] = $b[$f]; } }
    if ($fields) { $vals[] = $id; db()->prepare('UPDATE templates SET ' . implode(',', $fields) . ' WHERE id=?')->execute($vals); }
    $stmt = db()->prepare('SELECT * FROM templates WHERE id = ?');
    $stmt->execute([$id]);
    $t = $stmt->fetch();
    $t['variables'] = json_decode($t['variables'] ?? '[]', true);
    json_ok($t);
}

if ($method === 'DELETE' && $id) {
    db()->prepare('DELETE FROM templates WHERE id = ?')->execute([$id]);
    json_ok(['deleted' => true]);
}

json_err('Not found', 404);
