<?php
require 'db.php';
$pdo = db();
$c1 = $pdo->exec("DELETE FROM messages WHERE body LIKE '%पिछली बार भी%' OR body LIKE '%ऑडियो मैसेज%' OR body LIKE '%audio message%'");
$c2 = $pdo->exec("DELETE FROM ai_logs WHERE ai_reply LIKE '%पिछली बार भी%' OR ai_reply LIKE '%ऑडियो मैसेज%' OR ai_reply LIKE '%audio message%'");
echo "CLEANUP SUCCESS: Messages=$c1 Logs=$c2";
