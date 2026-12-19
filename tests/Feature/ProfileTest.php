<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_requires_token()
    {
        $this->getJson('/api/v1/user')->assertStatus(401)->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_guest_without_accept_header_gets_401()
    {
        $this->get('/api/v1/user')->assertStatus(401)->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_profile()
    {
        $token = User::factory()->create()->createToken('test')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/user');

        $response->assertStatus(200)->assertJson(['message' => 'User profile retrived successfully']);
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'email', 'email_verified_at', 'created_at', 'updated_at'],
            array_keys($response->json('data'))
        );
    }
}
