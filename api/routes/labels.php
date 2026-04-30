<?php
// routes/labels.php
$u = verify_jwt_auth();
$pdo = db();

if ($method === 'GET' && !$id) {
    json_ok($pdo->query('SELECT * FROM labels ORDER BY name ASC')->fetchAll());
}

$action = $_GET['action'] ?? '';

// Debug log function
function log_delete($msg) {
    file_put_contents(__DIR__ . '/../delete_log.txt', date('Y-m-d H:i:s') . ' - ' . $msg . "\n", FILE_APPEND);
}

// Handle Delete via POST (bypasses Hostinger DELETE restrictions)
if ($method === 'POST' && $id && $action === 'delete') {
    log_delete("POST Delete Attempt for ID: $id");
    try {
        $pdo->prepare('DELETE FROM labels WHERE id=?')->execute([$id]);
        log_delete("POST Delete Success for ID: $id");
        json_ok(['deleted' => true]);
    } catch (PDOException $e) {
        log_delete("POST Delete ERROR for ID $id: " . $e->getMessage());
        json_err('Database error: ' . $e->getMessage(), 500);
    }
}

if ($method === 'POST' && !$id) {
    $b = body();
    if (empty($b['name'])) json_err('name is required');
    $lid = bin2hex(random_bytes(16));
    try {
        $pdo->prepare('INSERT INTO labels (id, name, color) VALUES (?,?,?)')->execute([$lid, $b['name'], $b['color'] ?? '#25D366']);
        $stmt = $pdo->prepare('SELECT * FROM labels WHERE id=?'); $stmt->execute([$lid]);
        json_ok($stmt->fetch(), 201);
    } catch (PDOException $e) {
        json_err('Database error: ' . $e->getMessage(), 500);
    }
}

// Support updating with ID in URL or body
if (($method === 'PUT' || $method === 'PATCH' || $method === 'POST') && $id && $action !== 'delete') {
    $b = body();
    if (empty($b['name'])) json_err('name is required');
    try {
        $pdo->prepare('UPDATE labels SET name=?, color=? WHERE id=?')->execute([$b['name'], $b['color'] ?? '#25D366', $id]);
        $stmt = $pdo->prepare('SELECT * FROM labels WHERE id=?'); $stmt->execute([$id]);
        json_ok($stmt->fetch());
    } catch (PDOException $e) {
        json_err('Database error: ' . $e->getMessage(), 500);
    }
}

if ($method === 'DELETE' && $id) {
    log_delete("DELETE Method Attempt for ID: $id");
    try {
        $pdo->prepare('DELETE FROM labels WHERE id=?')->execute([$id]);
        log_delete("DELETE Method Success for ID: $id");
        json_ok(['deleted' => true]);
    } catch (PDOException $e) {
        log_delete("DELETE Method ERROR for ID $id: " . $e->getMessage());
        json_err('Database error: ' . $e->getMessage(), 500);
    }
}

json_err('Label action not found or missing ID', 404);
