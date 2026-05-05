<?php
// Absolute DB cleanup to remove "Cannot hear audio" contamination
require 'db.php';
$pdo = db();

// Clean messages
$c1 = $pdo->exec("DELETE FROM messages WHERE body LIKE '%पिछली बार भी%' OR body LIKE '%ऑडियो मैसेज%' OR body LIKE '%audio message%'");
// Clean logs
$c2 = $pdo->exec("DELETE FROM ai_logs WHERE ai_reply LIKE '%पिछली बार भी%' OR ai_reply LIKE '%ऑडियो मैसेज%' OR ai_reply LIKE '%audio message%'");

echo json_encode([
    'status' => 'success',
    'cleaned_messages' => $c1,
    'cleaned_logs' => $c2
]);
