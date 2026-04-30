<?php
// routes/conversations.php
$u = auth_user();

if ($method === 'GET' && !$id) {
    $stmt = db()->query('SELECT * FROM conversations ORDER BY last_message_at DESC');
    json_ok($stmt->fetchAll());
}

if ($method === 'GET' && $id) {
    $stmt = db()->prepare('SELECT * FROM conversations WHERE id = ?');
    $stmt->execute([$id]);
    $c = $stmt->fetch();
    if (!$c) json_err('Not found', 404);
    json_ok($c);
}

if ($method === 'PATCH' && $id) {
    $b = body();
    $fields = [];
    $vals   = [];
    foreach (['unread_count', 'ai_enabled', 'human_handoff'] as $f) {
        if (isset($b[$f])) { $fields[] = "$f=?"; $vals[] = $b[$f]; }
    }
    if ($fields) {
        $vals[] = $id;
        db()->prepare('UPDATE conversations SET ' . implode(',', $fields) . ' WHERE id=?')->execute($vals);
    }
    $stmt = db()->prepare('SELECT * FROM conversations WHERE id = ?');
    $stmt->execute([$id]);
    json_ok($stmt->fetch());
}

if ($method === 'DELETE' && $id) {
    db()->prepare('DELETE FROM messages WHERE conversation_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM conversations WHERE id = ?')->execute([$id]);
    json_ok(['deleted' => true]);
}

json_err('Not found', 404);
