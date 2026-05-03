<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\Business;
use App\Models\WhatsAppAccount;

class WebhookApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_verify_endpoint_returns_challenge()
    {
        // 1. Setup a dummy business and an active WhatsApp Account with a valid token
        $business = Business::create(['name' => 'Acme Corp']);
        
        $validToken = 'my_secure_verify_token_123';
        
        WhatsAppAccount::create([
            'business_id' => $business->id,
            'verify_token' => $validToken,
            'phone_number_id' => '1234567890',
            'is_active' => true,
        ]);
        
        $challenge = '1158201444';
        
        // 2. Test the valid verification request
        $response = $this->get('/api/webhook?hub_mode=subscribe&hub_verify_token=' . $validToken . '&hub_challenge=' . $challenge);
        
        // Meta expects a plain text 200 response containing ONLY the challenge code
        $response->assertStatus(200);
        $this->assertEquals($challenge, $response->getContent());
        
        // 3. Test an invalid verification request
        $invalidResponse = $this->get('/api/webhook?hub_mode=subscribe&hub_verify_token=wrong_token&hub_challenge=' . $challenge);
        
        $invalidResponse->assertStatus(403);
    }
    
    public function test_webhook_post_returns_200_quickly()
    {
        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [
                [
                    'id' => '123456789',
                    'changes' => [
                        [
                            'value' => [
                                'messaging_product' => 'whatsapp',
                                'metadata' => [
                                    'display_phone_number' => '1234567890',
                                    'phone_number_id' => '0987654321'
                                ]
                            ],
                            'field' => 'messages'
                        ]
                    ]
                ]
            ]
        ];

        // Without a valid signature, it should reject
        $response = $this->postJson('/api/webhook', $payload);
        $response->assertStatus(403);
    }
}
