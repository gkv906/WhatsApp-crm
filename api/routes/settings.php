<?php
// routes/settings.php  — WhatsApp settings (single row, id=1)
$u = auth_user();

if ($method === 'GET') {
    $stmt = db()->query('SELECT id, business_name, meta_app_id, waba_id, phone_number_id, display_phone_number, access_token_set, app_secret_set, webhook_verify_token_set, updated_at FROM whatsapp_settings WHERE id=1');
    json_ok($stmt->fetch() ?: (object)[]);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $b = body();
    
    // Fields to update
    $fields = []; 
    $vals = [];
    
    // Map of frontend names to backend column names
    $mapping = [
        'business_name'        => 'business_name',
        'meta_app_id'          => 'meta_app_id',
        'waba_id'              => 'waba_id',
        'phone_number_id'      => 'phone_number_id',
        'display_phone_number' => 'display_phone_number',
    ];
    
    foreach ($mapping as $key => $col) {
        if (isset($b[$key])) {
            $fields[] = "$col=?";
            $vals[] = $b[$key];
        }
    }
    
    // Sensitive fields
    if (!empty($b['access_token'])) {
        $fields[] = 'meta_access_token=?';
        $vals[] = $b['access_token'];
        $fields[] = 'access_token_set=1';
    }
    if (!empty($b['app_secret'])) {
        $fields[] = 'app_secret_hash=?';
        $vals[] = password_hash($b['app_secret'], PASSWORD_BCRYPT);
        $fields[] = 'app_secret_set=1';
    }
    if (!empty($b['webhook_verify_token'])) {
        $fields[] = 'webhook_verify_token=?';
        $vals[] = $b['webhook_verify_token'];
        $fields[] = 'webhook_verify_token_set=1';
    }

    if ($fields) {
        $vals[] = $u['sub']; // updated_by
        $vals[] = 1;         // id
        $sql = 'UPDATE whatsapp_settings SET ' . implode(',', $fields) . ', updated_at=NOW(), updated_by=? WHERE id=?';
        db()->prepare($sql)->execute($vals);
    }
    
    // Return fresh state (excluding hashes/tokens)
    $stmt = db()->query('SELECT id, business_name, meta_app_id, waba_id, phone_number_id, display_phone_number, access_token_set, app_secret_set, webhook_verify_token_set, updated_at FROM whatsapp_settings WHERE id=1');
    json_ok($stmt->fetch());
}

json_err('Method not allowed', 405);
