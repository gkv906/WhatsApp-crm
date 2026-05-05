<?php
// routes/logs.php — API / webhook logs
$u = auth_user();
if ($method === 'GET') {
    try {
        $stmt = db()->query('SELECT id, event_type, processed, received_at FROM webhook_logs ORDER BY received_at DESC LIMIT 100');
        json_ok($stmt->fetchAll());
    } catch (Exception $e) {
        // Return empty array instead of crashing React to prevent white screen
        json_ok([]);
    }
}
json_err('Not found', 404);
