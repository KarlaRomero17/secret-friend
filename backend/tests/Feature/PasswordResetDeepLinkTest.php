<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetDeepLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_email_uses_the_mobile_deep_link(): void
    {
        Config::set(
            'services.mobile.password_reset_deep_link',
            'amigosecreto://app/reset-password'
        );

        $user = User::factory()->create(['email' => 'karla@example.com']);
        $notification = new ResetPasswordNotification('token-abc-123');
        $mail = $notification->toMail($user);

        $this->assertSame(
            'amigosecreto://app/reset-password?token=token-abc-123&email=karla%40example.com',
            $mail->actionUrl
        );
        $this->assertSame('Restablecer contraseña', $mail->actionText);
    }

    public function test_forgot_password_sends_the_custom_notification(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'karla@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'karla@example.com',
        ])->assertOk();

        $sent = Notification::sent($user, ResetPasswordNotification::class)->first();
        $this->assertNotNull($sent);

        $mail = $sent->toMail($user);
        $this->assertStringStartsWith(
            'amigosecreto://app/reset-password?token=',
            $mail->actionUrl
        );
        $this->assertStringContainsString('email=karla%40example.com', $mail->actionUrl);
    }
}
