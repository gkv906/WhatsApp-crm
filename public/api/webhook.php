<?php
// public/api/webhook.php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/services/QueueService.php';

// Bootstrap Laravel Application for DB access
$app = require_once __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];

// Handle GET Request (Meta Verification)
if ($method === 'GET') {
    $hub_verify_token = $_GET['hub_verify_token'] ?? '';
    $hub_challenge = $_GET['hub_challenge'] ?? '';
    $hub_mode = $_GET['hub_mode'] ?? '';

    // Ideally, fetch expected token from config/DB. Hardcoded for quick logic check.
    $expected_token = env('META_WEBHOOK_VERIFY_TOKEN', 'YOUR_VERIFY_TOKEN');

    if ($hub_mode === 'subscribe' && $hub_verify_token === $expected_token) {
        echo $hub_challenge;
        http_response_code(200);
        exit;
    }
    http_response_code(403);
    exit;
}

// Handle POST Request (Incoming Messages)
if ($method === 'POST') {
    $rawPayload = file_get_contents('php://input');
    $payload = json_decode($rawPayload, true);

    // Verify HMAC Signature (Skip if secret is empty for dev)
    $signature = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
    $secret = env('META_APP_SECRET', '');
    if ($secret && $signature) {
        $expectedHash = 'sha256=' . hash_hmac('sha256', $rawPayload, $secret);
        if (!hash_equals($expectedHash, $signature)) {
            http_response_code(403);
            echo json_encode(['error' => 'Invalid signature']);
            exit;
        }
    }

    // Process Entries
    $entries = $payload['entry'] ?? [];
    foreach ($entries as $entry) {
        $changes = $entry['changes'] ?? [];
        foreach ($changes as $change) {
            $value = $change['value'] ?? [];
            $messages = $value['messages'] ?? [];
            $statuses = $value['statuses'] ?? [];

            // Fast Queue: Messages
            foreach ($messages as $msg) {
                $metaMessageId = $msg['id'] ?? null;
                $type = $msg['type'] ?? 'unknown';

                // Check Duplicate BEFORE queuing
                if (QueueService::isDuplicateMessage($metaMessageId)) {
                    continue; // Skip
                }

                $jobType = "process_{$type}_message";
                QueueService::push($jobType, [
                    'raw_message' => $msg,
                    'contacts' => $value['contacts'] ?? [],
                    'metadata' => $value['metadata'] ?? []
                ]);
            }

            // Fast Queue: Statuses
            foreach ($statuses as $status) {
                QueueService::push('process_status_update', [
                    'status_data' => $status,
                    'metadata' => $value['metadata'] ?? []
                ]);
            }
        }
    }

    // Crucial Step: Return 200 OK QUICKLY
    http_response_code(200);
    echo json_encode(['status' => 'queued']);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method Not Allowed']);
