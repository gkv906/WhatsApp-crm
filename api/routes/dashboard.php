<?php
// routes/dashboard.php — stats for dashboard tiles
$u = auth_user();
$pdo = db();

$today = date('Y-m-d');

$convToday  = $pdo->query("SELECT COUNT(*) FROM conversations WHERE DATE(created_at)='$today'")->fetchColumn();
$newCust    = $pdo->query("SELECT COUNT(*) FROM customers WHERE DATE(created_at)='$today'")->fetchColumn();
$aiResolved = $pdo->query("SELECT COUNT(*) FROM conversations WHERE ai_enabled=1 AND DATE(last_message_at)='$today'")->fetchColumn();
$handoffs   = $pdo->query("SELECT COUNT(*) FROM conversations WHERE human_handoff=1 AND DATE(last_message_at)='$today'")->fetchColumn();
$totalMsg   = $pdo->query("SELECT COUNT(*) FROM messages WHERE direction='outbound'")->fetchColumn();
$delivered  = $pdo->query("SELECT COUNT(*) FROM messages WHERE status='delivered' OR status='read'")->fetchColumn();
$rate       = $totalMsg > 0 ? round($delivered / $totalMsg, 4) : 0;

json_ok([
    'conversationsToday' => (int)$convToday,
    'newCustomers'       => (int)$newCust,
    'aiResolved'         => (int)$aiResolved,
    'humanHandoffs'      => (int)$handoffs,
    'campaignsSent'      => (int)$totalMsg,
    'deliveryRate'       => $rate,
]);
