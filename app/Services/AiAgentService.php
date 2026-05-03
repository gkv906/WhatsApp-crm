<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Customer;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class AiAgentService
{
    /**
     * Determine if AI should reply and generate a response
     */
    public function handleIncomingMessage(Message $message, Customer $customer, Business $business)
    {
        // 1. Fetch AI Settings
        $aiSettings = DB::table('ai_agent_settings')->where('business_id', $business->id)->first();
        
        if (!$aiSettings || !$aiSettings->is_active) {
            return; // AI disabled for this tenant
        }

        $conversation = $message->conversation;
        if ($conversation->ai_handoff) {
            return; // Already handed off to human
        }

        // 2. Build Context
        $recentMessages = Message::where('conversation_id', $conversation->id)
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get()
            ->reverse();

        $conversationHistory = "";
        foreach ($recentMessages as $msg) {
            $direction = $msg->direction === 'incoming' ? 'Customer' : 'Agent';
            $conversationHistory .= "{$direction}: {$msg->body}\n";
        }

        // 3. Generate Prompt Context
        $prompt = $this->buildPrompt(
            $business, 
            $customer, 
            $conversationHistory, 
            $message->body, 
            $aiSettings->system_prompt
        );

        // 4. Call LLM (Gemini or OpenAI)
        try {
            $aiResponse = $this->callGemini($prompt, $aiSettings);
            
            $result = json_decode($aiResponse, true);

            if (!$result) {
                Log::error('AI response was not valid JSON', ['response' => $aiResponse]);
                return;
            }

            // 5. Evaluate Confidence & Action
            $confidence = $result['confidence'] ?? 0;
            $needsHuman = $result['needs_human'] ?? false;
            
            if ($needsHuman || $confidence < $aiSettings->confidence_threshold_human_handoff) {
                // Handoff to human
                $conversation->update(['ai_handoff' => true]);
                // TODO: Optional Notify Agent
                return;
            }

            if ($confidence >= $aiSettings->confidence_threshold_auto_send) {
                // Auto send reply
                $this->sendWhatsAppMessage($business, $customer, $result['reply']);
                
                // Save outoging AI message
                Message::create([
                    'business_id' => $business->id,
                    'conversation_id' => $conversation->id,
                    'customer_id' => $customer->id,
                    'direction' => 'outgoing',
                    'message_type' => 'text',
                    'body' => $result['reply'],
                    'status' => 'queued',
                    'ai_generated' => true,
                ]);
            }
            
            // TODO: If action is "send_catalog" etc, execute specific CRM action

        } catch (\Exception $e) {
            Log::error('AI Error: ' . $e->getMessage());
        }
    }

    private function buildPrompt(Business $business, Customer $customer, $history, $latestMessage, $systemPrompt)
    {
        // Get Business Data & KB
        $kbArticles = DB::table('knowledge_base_articles')
            ->where('business_id', $business->id)
            ->where('status', 'active')
            ->get();
            
        $kbText = "";
        foreach ($kbArticles as $article) {
            $kbText .= "Title: {$article->title}\n{$article->content}\n\n";
        }

        $customerData = json_encode([
            'name' => $customer->profile_name,
            'type' => $customer->customer_type,
            'city' => $customer->city,
        ]);

        $prompt = <<<EOT
<context>
Business profile:
{$business->name}
{$systemPrompt}

Customer profile:
{$customerData}

Conversation history:
{$history}

Knowledge base result:
{$kbText}
</context>

<objective>
Create the safest, most helpful WhatsApp reply for the customer.
</objective>

<rules>
- Reply in customer language.
- Use only approved CRM and knowledge base data.
- Do not invent price, stock, order, payment, tracking, refund or policy.
- If uncertain, escalate to human (needs_human: true).
- Keep answer short and WhatsApp-friendly.
</rules>

<user_message>
{$latestMessage}
</user_message>

<output_json>
{
"intent": "",
"reply": "",
"language": "",
"confidence": 0.0,
"needs_human": false,
"action": "",
"reason": ""
}
</output_json>
EOT;
        return $prompt;
    }

    private function callGemini($prompt, $settings)
    {
        $apiKey = $settings->api_key;
        $model = $settings->model ?? 'gemini-2.5-flash';
        
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        $response = Http::post($url, [
            'contents' => [
                ['parts' => [['text' => $prompt]]]
            ],
            'generationConfig' => [
                'response_mime_type' => 'application/json',
                'temperature' => 0.2
            ]
        ]);

        if ($response->successful()) {
            return $response->json('candidates.0.content.parts.0.text');
        }
        
        throw new \Exception("Gemini API Error: " . $response->body());
    }

    private function sendWhatsAppMessage(Business $business, Customer $customer, $text)
    {
        // TODO: Actually send to Meta API.
        // For now, this is a placeholder representing the API Call.
        $account = \App\Models\WhatsAppAccount::where('business_id', $business->id)->where('is_active', true)->first();
        if (!$account || !$account->access_token) return false;
        
        $url = "https://graph.facebook.com/{$account->api_version}/{$account->phone_number_id}/messages";
        
        // This logic normally goes to a Queue Job (e.g. SendWhatsAppMessage)
        Http::withToken($account->access_token)->post($url, [
            'messaging_product' => 'whatsapp',
            'to' => $customer->bsuid,
            'type' => 'text',
            'text' => ['body' => $text]
        ]);
        
        return true;
    }
}
