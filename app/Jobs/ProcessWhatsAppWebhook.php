<?php

namespace App\Jobs;

use App\Events\MessageStatusUpdated;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use App\Models\Customer;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppAccount;

class ProcessWhatsAppWebhook implements ShouldQueue
{
    use Queueable;

    protected $payload;
    protected $eventId;

    /**
     * Create a new job instance.
     */
    public function __construct(array $payload, $eventId)
    {
        $this->payload = $payload;
        $this->eventId = $eventId;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $this->processPayload();
            
            // Mark event as processed
            if ($this->eventId) {
                DB::table('webhook_events')->where('id', $this->eventId)->update([
                    'processed' => true,
                    'updated_at' => now(),
                ]);
            }
        } catch (\Exception $e) {
            if ($this->eventId) {
                DB::table('webhook_events')->where('id', $this->eventId)->update([
                    'error' => $e->getMessage(),
                    'updated_at' => now(),
                ]);
            }
            Log::error('ProcessWhatsAppWebhook Error: ' . $e->getMessage(), ['payload' => $this->payload]);
            throw $e;
        }
    }

    protected function processPayload()
    {
        $entries = $this->payload['entry'] ?? [];
        
        foreach ($entries as $entry) {
            $changes = $entry['changes'] ?? [];
            foreach ($changes as $change) {
                $value = $change['value'] ?? [];
                
                // Identify the business/account
                $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;
                if (!$phoneNumberId) continue;
                
                $account = WhatsAppAccount::where('phone_number_id', $phoneNumberId)->first();
                if (!$account) {
                    Log::warning('Received webhook for unknown phone_number_id', ['phone_number_id' => $phoneNumberId]);
                    continue;
                }

                $businessId = $account->business_id;

                // Handle Messages
                if (isset($value['messages'])) {
                    $this->handleMessages($value['messages'], $value['contacts'] ?? [], $businessId);
                }

                // Handle Statuses (sent, delivered, read, failed)
                if (isset($value['statuses'])) {
                    $this->handleStatuses($value['statuses'], $businessId);
                }
            }
        }
    }

    protected function handleMessages($messages, $contacts, $businessId)
    {
        // Build contact map for quick access
        $contactMap = [];
        foreach ($contacts as $c) {
            $contactMap[$c['wa_id']] = $c['profile']['name'] ?? 'Unknown';
        }

        foreach ($messages as $msg) {
            $bsuid = $msg['from'];
            $metaMessageId = $msg['id'];
            $timestamp = $msg['timestamp'];

            // 1. Idempotency Check
            $existingMessage = Message::where('meta_message_id', $metaMessageId)->first();
            if ($existingMessage) {
                Log::info("Duplicate message received and ignored: $metaMessageId");
                continue; // Skip duplicate
            }

            // 2. Identify/Create Customer
            $customer = Customer::firstOrCreate(
                ['business_id' => $businessId, 'bsuid' => $bsuid],
                [
                    'phone_number' => $bsuid, // Fallback, often same as bsuid
                    'profile_name' => $contactMap[$bsuid] ?? null,
                    'first_seen_at' => now(),
                    'last_seen_at' => now(),
                ]
            );

            // Update last seen
            $customer->update([
                'last_message_at' => \Carbon\Carbon::createFromTimestamp($timestamp),
                'last_seen_at' => now(),
            ]);

            // 3. Identify/Create Conversation
            $conversation = Conversation::firstOrCreate(
                ['business_id' => $businessId, 'customer_id' => $customer->id],
                [
                    'status' => 'open'
                ]
            );

            // 4. Extract Message Body/Type
            $type = $msg['type'];
            $body = '';
            if ($type === 'text') {
                $body = $msg['text']['body'] ?? '';
            } elseif ($type === 'interactive') {
                $body = $msg['interactive']['button_reply']['title'] ?? 
                        $msg['interactive']['list_reply']['title'] ?? 'Interactive Message';
            } else {
                $body = "[$type message received]";
            }

            // 5. Save Message
            Message::create([
                'business_id' => $businessId,
                'conversation_id' => $conversation->id,
                'customer_id' => $customer->id,
                'meta_message_id' => $metaMessageId,
                'direction' => 'incoming',
                'message_type' => $type,
                'body' => $body,
                'status' => 'delivered', // Incoming is implicitly delivered to us
                'sent_at' => \Carbon\Carbon::createFromTimestamp($timestamp),
                'raw_payload' => $msg,
            ]);

            // TODO: Trigger AI / Automation here
        }
    }

    protected function handleStatuses($statuses, $businessId)
    {
        foreach ($statuses as $statusUpdate) {
            $metaMessageId = $statusUpdate['id'];
            $status = $statusUpdate['status']; // sent, delivered, read, failed
            $timestamp = $statusUpdate['timestamp'];

            $message = Message::where('meta_message_id', $metaMessageId)->first();
            
            if ($message) {
                $updateData = ['status' => $status];
                
                if ($status === 'sent') {
                    $updateData['sent_at'] = \Carbon\Carbon::createFromTimestamp($timestamp);
                } elseif ($status === 'delivered') {
                    $updateData['delivered_at'] = \Carbon\Carbon::createFromTimestamp($timestamp);
                } elseif ($status === 'read') {
                    $updateData['read_at'] = \Carbon\Carbon::createFromTimestamp($timestamp);
                } elseif ($status === 'failed') {
                    $updateData['failed_at'] = \Carbon\Carbon::createFromTimestamp($timestamp);
                    $updateData['failure_reason'] = json_encode($statusUpdate['errors'] ?? []);
                }

                $message->update($updateData);
                
                broadcast(new MessageStatusUpdated($message))->toOthers();
            }
        }
    }
}
