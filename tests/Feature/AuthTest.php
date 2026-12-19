<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'someone@example.com';

    private function user(): User
    {
        return User::factory()->create([
            'email' => self::EMAIL,
            'password' => Hash::make('password123'),
        ]);
    }

    public function test_home_page_loads()
    {
        $this->get('/')->assertStatus(200);
    }

    public function test_register()
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'someone', 'email' => self::EMAIL, 'password' => 'password123',
        ]);

        $response->assertStatus(201)->assertJson(['success' => true, 'message' => 'User registered successfully']);
        $this->assertEqualsCanonicalizing(['id', 'name', 'email', 'created_at', 'updated_at'], array_keys($response->json('data')));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $response->json('data.created_at'));
        $this->assertTrue(Hash::check('password123', User::first()->password));
    }

    public function test_register_validation()
    {
        $this->user();

        $this->postJson('/api/v1/register', ['name' => 'has space', 'email' => self::EMAIL, 'password' => 'short'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_password_with_symbols_works_for_register_reset_and_login()
    {
        $this->postJson('/api/v1/register', ['name' => 'someone', 'email' => self::EMAIL, 'password' => 'p@ss word!1'])
            ->assertStatus(201);
        $this->postJson('/api/v1/login', ['email' => self::EMAIL, 'password' => 'p@ss word!1'])->assertStatus(200);

        $this->post('/reset-password', [
            'token' => Password::createToken(User::sole()), 'email' => self::EMAIL,
            'password' => 'n3w-p@ssword', 'password_confirmation' => 'n3w-p@ssword',
        ])->assertRedirect('/success');

        $this->postJson('/api/v1/login', ['email' => self::EMAIL, 'password' => 'n3w-p@ssword'])->assertStatus(200);
    }

    public function test_login()
    {
        $this->user();

        $response = $this->postJson('/api/v1/login', ['email' => self::EMAIL, 'password' => 'password123']);

        $response->assertStatus(200)->assertJson(['success' => true, 'message' => 'Login successfull']);
        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_login_failures()
    {
        $this->user();

        $this->postJson('/api/v1/login', ['email' => self::EMAIL, 'password' => 'wrongpass1'])
            ->assertStatus(401)->assertExactJson(['success' => false, 'message' => 'Credentials does not match']);
        $this->postJson('/api/v1/login', ['email' => 'nobody@example.com', 'password' => 'password123'])
            ->assertStatus(401)->assertExactJson(['success' => false, 'message' => 'Credentials does not match']);
        $this->postJson('/api/v1/login', [])->assertStatus(422)->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_is_rate_limited_per_email_and_ip()
    {
        $this->user();
        $attempt = ['email' => self::EMAIL, 'password' => 'wrongpass1'];

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/login', $attempt)->assertStatus(401);
        }

        $this->postJson('/api/v1/login', ['email' => strtoupper(self::EMAIL)] + $attempt)->assertStatus(429);
        $this->postJson('/api/v1/login', ['email' => 'nobody@example.com'] + $attempt)->assertStatus(401);
    }

    public function test_password_reset_submission_is_rate_limited()
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/reset-password', [])->assertStatus(302);
        }

        $this->post('/reset-password', [])->assertStatus(429);
    }

    public function test_api_token_expires_after_30_days()
    {
        $token = $this->user()->createToken('API token')->plainTextToken;

        $this->travel(31)->days();

        $this->withToken($token)->getJson('/api/v1/user')->assertStatus(401);
    }

    public function test_logout_revokes_only_the_current_token()
    {
        $user = $this->user();
        $user->createToken('other');
        $token = $user->createToken('current')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/logout')
            ->assertStatus(200)->assertExactJson(['success' => true, 'message' => 'Logout successfully']);

        $this->assertSame(['other'], $user->tokens()->pluck('name')->all());
    }

    public function test_forgot_password_sends_a_reset_link()
    {
        Notification::fake();
        $user = $this->user();

        $this->getJson('/api/v1/forgot-password?email='.self::EMAIL)
            ->assertStatus(200)->assertJson(['success' => true]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_forgot_password_answers_the_same_for_known_unknown_and_throttled_emails()
    {
        Notification::fake();
        $user = $this->user();
        $expected = ['success' => true, 'message' => 'If that email address is registered, we have sent it a password reset link.'];

        foreach ([self::EMAIL, self::EMAIL, 'nobody@example.com'] as $email) {
            $this->getJson('/api/v1/forgot-password?email='.$email)->assertStatus(200)->assertExactJson($expected);
        }

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_reset_form_does_not_reveal_whether_an_email_is_registered()
    {
        $this->user();

        foreach ([self::EMAIL, 'nobody@example.com'] as $email) {
            $this->post('/reset-password', [
                'token' => 'wrong-token', 'email' => $email,
                'password' => 'newpassword1', 'password_confirmation' => 'newpassword1',
            ])->assertSessionHasErrors(['email' => __(Password::INVALID_TOKEN)]);
        }
    }

    public function test_password_can_be_reset_from_the_web_form()
    {
        $user = $this->user();
        $user->createToken('before reset');
        $token = Password::createToken($user);

        $this->get("/reset-password/{$token}?email=".self::EMAIL)->assertStatus(200)->assertSee($token);

        $this->post('/reset-password', [
            'token' => $token, 'email' => self::EMAIL,
            'password' => 'newpassword1', 'password_confirmation' => 'newpassword1',
        ])->assertRedirect('/success');

        $this->assertTrue(Hash::check('newpassword1', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->get('/success')->assertStatus(200);
    }
}
