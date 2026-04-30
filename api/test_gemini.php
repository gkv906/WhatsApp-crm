<?php
// test_gemini.php — upload to /api/test_gemini.php and call in browser
require_once __DIR__ . '/db.php';
$pdo = db();

$ai = $pdo->query('SELECT * FROM ai_settings WHERE id=1')->fetch();

header('Content-Type: text/plain');
echo "Provider: " . ($ai['provider'] ?? 'NULL') . "\n";
echo "Model: " . ($ai['gemini_model'] ?? 'NULL') . "\n";
$key = trim($ai['gemini_api_key'] ?? '');
echo "API Key Length: " . strlen($key) . "\n";
echo "API Key Start: " . substr($key, 0, 10) . "...\n\n";

if (empty($key)) {
    die("ERROR: No Gemini API Key saved!\n");
}

$gModel = 'gemini-1.5-flash';
$url = "https://generativelanguage.googleapis.com/v1beta/models/{$gModel}:generateContent?key={$key}";

$postData = [
    'contents' => [['role' => 'user', 'parts' => [['text' => 'Say: AI is working!']]]]
];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
$res = curl_exec($ch);
$curlErr = curl_error($ch);
curl_close($ch);

echo "cURL Error: " . ($curlErr ?: 'NONE') . "\n";
echo "Raw Response:\n" . $res . "\n";

$json = json_decode($res, true);
if (isset($json['error'])) {
    echo "\nAPI ERROR: " . $json['error']['message'] . "\n";
} elseif (isset($json['candidates'][0]['content']['parts'][0]['text'])) {
    echo "\nSUCCESS! AI Reply: " . $json['candidates'][0]['content']['parts'][0]['text'] . "\n";
} else {
    echo "\nUNKNOWN RESPONSE. Check raw above.\n";
}
