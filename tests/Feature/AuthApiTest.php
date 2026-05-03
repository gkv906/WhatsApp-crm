<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_register_new_tenant_and_admin()
    {
        $response = $this->postJson('/api/register', [
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'password' => 'password123',
            'business_name' => 'Acme Corp',
        ]);

        $response->assertStatus(201)
                 ->assertJsonStructure([
                     'success',
                     'message',
                     'data' => [
                         'user' => ['id', 'email', 'role'],
                         'business' => ['id', 'name'],
                         'token'
                     ]
                 ]);

        $this->assertDatabaseHas('businesses', [
            'name' => 'Acme Corp',
        ]);

        $this->assertDatabaseHas('users', [
            'email' => 'john@example.com',
            'role' => 'super_admin', // First user is super admin
        ]);
    }

    public function test_can_login_with_valid_credentials()
    {
        $business = Business::create(['name' => 'Test Business']);
        
        // Use factory or create directly if factory fails
        $user = User::create([
            'business_id' => $business->id,
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'role' => 'support_agent'
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'test@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
                 ->assertJsonStructure([
                     'success',
                     'data' => ['user', 'token']
                 ]);
    }

    public function test_cannot_login_with_invalid_credentials()
    {
        $response = $this->postJson('/api/login', [
            'email' => 'wrong@example.com',
            'password' => 'wrongpass',
        ]);

        $response->assertStatus(401); 
    }

    public function test_can_get_authenticated_user_profile()
    {
        $business = Business::create(['name' => 'Test Business']);
        $user = User::create([
            'business_id' => $business->id,
            'name' => 'Test User',
            'email' => 'test2@example.com',
            'password' => Hash::make('password123'),
            'role' => 'support_agent'
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/me');

        $response->assertStatus(200)
                 ->assertJsonPath('data.user.email', $user->email);
    }
}
