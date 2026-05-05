<?php
// routes/customers.php
$u = auth_user();

if ($method === 'GET' && !$id) {
    $q = '%' . ($_GET['q'] ?? '') . '%';
    $stmt = db()->prepare('SELECT * FROM customers WHERE name LIKE ? OR phone LIKE ? OR wa_user_id LIKE ? ORDER BY created_at DESC');
    $stmt->execute([$q, $q, $q]);
    json_ok($stmt->fetchAll());
}

if ($method === 'GET' && $id) {
    $stmt = db()->prepare('SELECT * FROM customers WHERE wa_user_id = ?');
    $stmt->execute([$id]);
    $c = $stmt->fetch();
    if (!$c) json_err('Not found', 404);
    json_ok($c);
}

if ($method === 'POST' && !$id) {
    $b = body();
    $waid = $b['wa_user_id'] ?? $b['phone'] ?? null;
    if (!$waid) json_err('Phone number is required');
    $waid = preg_replace('/[^0-9]/', '', $waid);
    
    $pdo = db();
    try {
        $pdo->prepare('INSERT INTO customers (wa_user_id, name, phone, label_id, city, state, customer_type, ai_enabled) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([
                $waid, 
                $b['name'] ?? null, 
                $b['phone'] ?? $waid, 
                !empty($b['label_id']) ? $b['label_id'] : null,
                $b['city'] ?? null,
                $b['state'] ?? null,
                $b['customer_type'] ?? 'retailer',
                isset($b['ai_enabled']) ? (int)$b['ai_enabled'] : 1
            ]);
    } catch (PDOException $e) {
        json_err('Conflict or error: ' . $e->getMessage(), 409);
    }
    $stmt = $pdo->prepare('SELECT * FROM customers WHERE wa_user_id = ?');
    $stmt->execute([$waid]);
    json_ok($stmt->fetch(), 201);
}

$action = $_GET['action'] ?? '';

if ($method === 'POST' && $id && $action === 'delete') {
    db()->prepare('DELETE FROM customers WHERE wa_user_id = ?')->execute([$id]);
    json_ok(['deleted' => true]);
}

if (($method === 'PUT' || $method === 'PATCH' || ($method === 'POST' && $id && $action !== 'delete')) && $id) {
    $b = body();
    $fields = []; $vals = [];
    $map = ['name'=>'name','phone'=>'phone','notes'=>'notes','ai_enabled'=>'ai_enabled','label_id'=>'label_id','city'=>'city','state'=>'state','customer_type'=>'customer_type'];
    foreach($map as $k=>$v) {
        if (isset($b[$k])) {
            $fields[] = "$v=?";
            $vals[] = $k === 'ai_enabled' ? (int)$b[$k] : (!empty($b[$k]) ? $b[$k] : null);
        }
    }
    if ($fields) {
        $vals[] = $id;
        db()->prepare('UPDATE customers SET ' . implode(',', $fields) . ', updated_at=NOW() WHERE wa_user_id=?')->execute($vals);
    }
    $stmt = db()->prepare('SELECT * FROM customers WHERE wa_user_id = ?');
    $stmt->execute([$id]);
    json_ok($stmt->fetch());
}

if ($method === 'DELETE' && $id) {
    db()->prepare('DELETE FROM customers WHERE wa_user_id = ?')->execute([$id]);
    json_ok(['deleted' => true]);
}

json_err('Not found', 404);
