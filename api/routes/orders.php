<?php
// routes/orders.php
$u = auth_user();

if ($method === 'GET' && !$id) {
    $stmt = db()->query('SELECT * FROM orders ORDER BY created_at DESC');
    // decode items JSON
    $rows = array_map(function($r) {
        $r['items'] = json_decode($r['items'] ?? '[]', true);
        return $r;
    }, $stmt->fetchAll());
    json_ok($rows);
}

if ($method === 'GET' && $id) {
    $stmt = db()->prepare('SELECT * FROM orders WHERE id = ?');
    $stmt->execute([$id]);
    $o = $stmt->fetch();
    if (!$o) json_err('Not found', 404);
    $o['items'] = json_decode($o['items'] ?? '[]', true);
    json_ok($o);
}

if ($method === 'POST') {
    $b = body();
    if (empty($b['customer_id'])) json_err('customer_id required');
    $oid = bin2hex(random_bytes(16));
    $num = 'ORD-' . date('ymd') . '-' . str_pad(rand(0,9999), 4, '0', STR_PAD_LEFT);
    $items = json_encode($b['items'] ?? []);
    db()->prepare('INSERT INTO orders (id, order_number, customer_id, items, total, currency, status, created_by)
                   VALUES (?,?,?,?,?,?,?,?)')
       ->execute([$oid, $num, $b['customer_id'], $items, $b['total'] ?? 0, $b['currency'] ?? 'INR', $b['status'] ?? 'new', $u['sub']]);
    $stmt = db()->prepare('SELECT * FROM orders WHERE id = ?');
    $stmt->execute([$oid]);
    $o = $stmt->fetch();
    $o['items'] = json_decode($o['items'], true);
    json_ok($o, 201);
}

if (($method === 'PUT' || $method === 'PATCH') && $id) {
    $b = body();
    $allowed = ['status', 'notes', 'total'];
    $fields = []; $vals = [];
    foreach ($allowed as $f) {
        if (isset($b[$f])) { $fields[] = "$f=?"; $vals[] = $b[$f]; }
    }
    if ($fields) {
        $vals[] = $id;
        db()->prepare('UPDATE orders SET ' . implode(',', $fields) . ', updated_at=NOW() WHERE id=?')->execute($vals);
    }
    $stmt = db()->prepare('SELECT * FROM orders WHERE id = ?');
    $stmt->execute([$id]);
    $o = $stmt->fetch();
    $o['items'] = json_decode($o['items'], true);
    json_ok($o);
}

json_err('Not found', 404);
