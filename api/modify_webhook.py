import re

with open('C:/Users/win/.gemini/antigravity/scratch/api-admin-hub/php-backend/routes/webhook.php', 'r', encoding='utf-8') as f:
    content = f.read()

# 1. Remove triggerAIResponse
content = re.sub(r'function triggerAIResponse\(.*?^}', '', content, flags=re.DOTALL | re.MULTILINE)

# 2. Remove extractProfileMemory
content = re.sub(r'function extractProfileMemory\(.*?^}', '', content, flags=re.DOTALL | re.MULTILINE)

# 3. Replace the function call
old_call = """                    // AI Auto Reply Engine — fire if ai_enabled is 1 or null (default on)
                    $aiEnabled = $customer['ai_enabled'] ?? 1;
                    if ($aiEnabled == 1) {
                        triggerAIResponse($waUserId, $msgType, $text, $pdo, $accessToken, $settings, $conv['id']);
                    }"""

new_call = """                    // AI Auto Reply Engine (Background Process)
                    $aiEnabled = $customer['ai_enabled'] ?? 1;
                    if ($aiEnabled == 1) {
                        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
                        $host = $_SERVER['HTTP_HOST'];
                        $aiUrl = "{$protocol}://{$host}/api/process_ai.php";
                        $ch = curl_init($aiUrl);
                        curl_setopt($ch, CURLOPT_POST, true);
                        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                            'waUserId' => $waUserId,
                            'convId' => $conv['id'],
                            'msgId' => $mid
                        ]));
                        curl_setopt($ch, CURLOPT_TIMEOUT_MS, 500);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_exec($ch);
                        curl_close($ch);
                    }"""

content = content.replace(old_call, new_call)

with open('C:/Users/win/.gemini/antigravity/scratch/api-admin-hub/php-backend/routes/webhook.php', 'w', encoding='utf-8') as f:
    f.write(content)
