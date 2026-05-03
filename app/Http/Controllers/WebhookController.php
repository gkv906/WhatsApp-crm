<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWhatsAppWebhook;
use App\Models\WhatsAppAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class WebhookController extends Controller
{
    /**
     * Webhook GET verification (Hub Challenge)
     */
    public function verify(Request $request)
    {
        // For testing, find an active account with matching verify_token
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        if ($mode === 'subscribe' && $token) {
            $account = WhatsAppAccount::where('verify_token', $token)->first();
            
            if ($account) {
                return response($challenge, 200)->header('Content-Type', 'text/plain');
            } else {
                Log::warning('Webhook verification failed: Invalid token', ['token' => $token]);
                return response()->json(['error' => 'Forbidden'], 403);
            }
        }

        return response()->json(['error' => 'Bad Request'], 400);
    }

    /**
     * Webhook POST receiver
     */
    public function handle(Request $request)
    {
        $payload = $request->all();
        $signature = $request->header('x-hub-signature-256');

        if (!$this->verifySignature($request->getContent(), $signature)) {
            Log::warning('Webhook signature verification failed');
            return response()->json(['error' => 'Invalid signature'], 403);
        }

        // Return HTTP 200 quickly!
        // Do not process heavy logic inside the webhook request.
        
        try {
            // Save raw payload to DB
            $eventId = DB::table('webhook_events')->insertGetId([
                'id' => \Illuminate\Support\Str::uuid(),
                'event_type' => 'whatsapp',
                'payload' => json_encode($payload),
                'processed' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Dispatch queue job
            ProcessWhatsAppWebhook::dispatch($payload, clone $eventId);
        } catch (\Exception $e) {
            Log::error('Error queuing webhook: ' . $e->getMessage());
        }

        return response('EVENT_RECEIVED', 200);
    }

    /**
     * HMAC-SHA256 signature verification
     */
    private function verifySignature($payload, $signatureHeader)
    {
        if (!$signatureHeader) {
            return false;
        }

        // We need to match this to a specific App Secret.
        // For multi-tenant, if all webhooks hit this single URL, we either:
        // 1. Have a single Meta App Secret for our SaaS platform.
        // 2. Validate against all active account secrets (expensive).
        // Let's assume we use a global APP_SECRET for the central Meta App for now, 
        // or loop through tenant secrets if it's a dedicated app per tenant.
        
        $appSecret = env('META_APP_SECRET'); 
        
        if (!$appSecret) {
            // If we don't have a global one, try validating against known tenant secrets
            $accounts = WhatsAppAccount::whereNotNull('webhook_secret')->get();
            foreach ($accounts as $account) {
                $expected = 'sha256=' . hash_hmac('sha256', $payload, $account->webhook_secret);
                if (hash_equals($expected, $signatureHeader)) {
                    return true;
                }
            }
            return false; // None matched
        }

        $expectedSignature = 'sha256=' . hash_hmac('sha256', $payload, $appSecret);
        return hash_equals($expectedSignature, $signatureHeader);
    }
}
