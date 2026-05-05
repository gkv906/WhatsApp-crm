<?php
require 'db.php';
$ai = db()->query('SELECT * FROM ai_settings WHERE id=1')->fetch();
$key = trim($ai['gemini_api_key'] ?? '');

$url = "https://generativelanguage.googleapis.com/v1beta/models?key={$key}";
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
$res = curl_exec($ch);
curl_close($ch);
echo $res;
