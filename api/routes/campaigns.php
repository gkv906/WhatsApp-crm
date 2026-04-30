<?php
// php-backend/routes/campaigns.php

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $templateId = $data['template_id'] ?? '';
    $customerIds = $data['customer_ids'] ?? []; // Array of customer wa_user_ids
    
    if (!$templateId || empty($customerIds)) {
        http_response_code(400);
        echo json_encode(['error' => 'Template and customers required']);
        exit;
    }
    
    // Fetch template
    $stmt = $pdo->prepare("SELECT * FROM templates WHERE id = ?");
    $stmt->execute([$templateId]);
    $template = $stmt->fetch();
    
    if (!$template) {
        http_response_code(404);
        echo json_encode(['error' => 'Template not found']);
        exit;
    }
    
    // In a real app, we'd use Meta Graph API bulk endpoint or loop with pacing
    // For now, we'll record these as outbound messages
    $results = ['success' => 0, 'failed' => 0];
    
    foreach ($customerIds as $waId) {
        // Find conversation or create
        $stmt = $pdo->prepare("SELECT id FROM conversations WHERE customer_id = ?");
        $stmt->execute([$waId]);
        $convo = $stmt->fetch();
        
        if (!$convo) {
            $convoId = bin2hex(random_bytes(16));
            $pdo->prepare("INSERT INTO conversations (id, customer_id) VALUES (?, ?)")->execute([$convoId, $waId]);
        } else {
            $convoId = $convo['id'];
        }
        
        // Record message
        $msgId = bin2hex(random_bytes(16));
        $pdo->prepare("INSERT INTO messages (id, conversation_id, customer_id, direction, body, type, status) VALUES (?, ?, ?, 'outbound', ?, 'template', 'sent')")
            ->execute([$msgId, $convoId, $waId, "Template: " . $template['name']]);
            
        $results['success']++;
    }
    
    echo json_encode($results);
    exit;
}
