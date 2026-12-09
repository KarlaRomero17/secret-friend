<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_receive_a_working_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Karla Ejemplo',
            'email' => '  KARLA@Example.com ',
            'password' => 'secreto123',
            'password_confirmation' => 'secreto123',
            'device_name' => 'android',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'karla@example.com')
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'name', 'email'],
                    'token',
                ],
            ])
            ->assertJsonMissingPath('data.user.password');

        $this->assertDatabaseHas('users', ['email' => 'karla@example.com']);

        $this->withToken($response->json('data.token'))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Karla Ejemplo');
    }

    public function test_registration_validates_password_confirmation_and_unique_email(): void
    {
        User::factory()->create(['email' => 'karla@example.com']);

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Otra Persona',
            'email' => 'KARLA@example.com',
            'password' => 'secreto123',
            'password_confirmation' => 'distinta123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_user_can_login_and_token_works(): void
    {
        User::factory()->create([
            'email' => 'karla@example.com',
            'password' => Hash::make('secreto123'),
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'karla@example.com',
            'password' => 'secreto123',
        ])->assertOk();

        $this->withToken($login->json('data.token'))
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'karla@example.com');
    }

    public function test_user_can_logout_and_token_stops_working(): void
    {
        $user = User::factory()->create(['email' => 'karla@example.com']);
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_login_rejects_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'karla@example.com',
            'password' => Hash::make('secreto123'),
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'karla@example.com',
            'password' => 'incorrecta123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_password_can_be_reset_with_received_token(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'karla@example.com',
            'password' => Hash::make('secreto123'),
        ]);
        $oldToken = $user->createToken('mobile')->plainTextToken;

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'karla@example.com',
        ])->assertOk();

        $notification = Notification::sent($user, ResetPasswordNotification::class)->first();
        $this->assertNotNull($notification);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $notification->token,
            'email' => 'karla@example.com',
            'password' => 'nuevaClave123',
            'password_confirmation' => 'nuevaClave123',
        ])->assertOk();

        $this->assertTrue(Hash::check('nuevaClave123', $user->fresh()->password));

        // Al restablecer, los tokens anteriores quedan revocados.
        $this->withToken($oldToken)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'karla@example.com',
            'password' => 'nuevaClave123',
        ])->assertOk();
    }
}
