<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    /**
     * Handle incoming webhooks from Razorpay or Cashfree
     */
    public function handle(Request $request)
    {
        $payload = $request->all();
        $gateway = $request->query('gateway', 'razorpay');
        
        // Log raw payload for audit
        DB::table('webhook_events')->insert([
            'id' => \Illuminate\Support\Str::uuid(),
            'event_type' => 'payment_' . $gateway,
            'payload' => json_encode($payload),
            'processed' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($gateway === 'razorpay') {
            return $this->handleRazorpay($request, $payload);
        }

        return response()->json(['error' => 'Unsupported gateway'], 400);
    }

    private function handleRazorpay(Request $request, array $payload)
    {
        // 1. Verify Signature
        // The webhook secret would ideally be tenant-specific, but for a global platform:
        $webhookSecret = config('services.razorpay.webhook_secret');
        $signature = $request->header('X-Razorpay-Signature');

        if ($webhookSecret && $signature) {
            $expectedSignature = hash_hmac('sha256', $request->getContent(), $webhookSecret);
            if (!hash_equals($expectedSignature, $signature)) {
                Log::warning('Razorpay Webhook Signature Mismatch');
                return response()->json(['error' => 'Invalid signature'], 403);
            }
        }

        // 2. Process Event
        $event = $payload['event'] ?? '';
        
        if ($event === 'payment.captured' || $event === 'order.paid') {
            $paymentEntity = $payload['payload']['payment']['entity'] ?? [];
            // We need a way to link this back. Razorpay allows passing "notes".
            // Let's assume we passed 'payment_id' or 'order_id' in notes.
            $internalPaymentId = $paymentEntity['notes']['internal_payment_id'] ?? null;
            $transactionId = $paymentEntity['id'] ?? null;

            if ($internalPaymentId) {
                // Update Payment Record
                DB::table('payments')->where('id', $internalPaymentId)->update([
                    'status' => 'paid',
                    'transaction_id' => $transactionId,
                    'gateway_response' => json_encode($paymentEntity),
                    'updated_at' => now(),
                ]);

                // Update Order Record
                $payment = DB::table('payments')->where('id', $internalPaymentId)->first();
                if ($payment && $payment->order_id) {
                    DB::table('orders')->where('id', $payment->order_id)->update([
                        'payment_status' => 'paid',
                        'order_status' => 'processing',
                        'updated_at' => now(),
                    ]);
                    
                    // TODO: Trigger automation "payment_received"
                }
            }
        } elseif ($event === 'payment.failed') {
            $paymentEntity = $payload['payload']['payment']['entity'] ?? [];
            $internalPaymentId = $paymentEntity['notes']['internal_payment_id'] ?? null;
            
            if ($internalPaymentId) {
                DB::table('payments')->where('id', $internalPaymentId)->update([
                    'status' => 'failed',
                    'gateway_response' => json_encode($paymentEntity),
                    'updated_at' => now(),
                ]);
            }
        }

        return response()->json(['status' => 'ok']);
    }
}
