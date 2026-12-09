<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.whatsapp.app_secret', 'test-app-secret');
        Config::set('services.whatsapp.webhook_verify_token', 'verify-me');
    }

    private function sentNotification(string $wamid = 'wamid.123'): Notification
    {
        return Notification::factory()->sent()->create([
            'provider_message_id' => $wamid,
        ]);
    }

    private function signedPost(array $payload, string $secret = 'test-app-secret')
    {
        $body = json_encode($payload);
        $signature = 'sha256='.hash_hmac('sha256', $body, $secret);

        return $this->call(
            'POST',
            '/webhooks/whatsapp',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => $signature,
            ],
            $body
        );
    }

    private function payload(string $wamid, string $status, array $extra = []): array
    {
        return [
            'entry' => [
                [
                    'changes' => [
                        [
                            'field' => 'messages',
                            'value' => [
                                'statuses' => [
                                    array_merge([
                                        'id' => $wamid,
                                        'status' => $status,
                                        'timestamp' => (string) now()->timestamp,
                                        'recipient_id' => '50377778888',
                                    ], $extra),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_verification_challenge(): void
    {
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=CH123')
            ->assertOk()
            ->assertSee('CH123', false);

        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=CH123')
            ->assertForbidden();
    }

    public function test_delivered_and_read_statuses_update_the_notification(): void
    {
        $notification = $this->sentNotification();
        $notification->update(['delivered_at' => null, 'read_at' => null]);

        $this->signedPost($this->payload('wamid.123', 'delivered'))
            ->assertOk();

        $notification->refresh();
        $this->assertSame(NotificationStatus::Delivered, $notification->status);
        $this->assertNotNull($notification->delivered_at);

        $this->signedPost($this->payload('wamid.123', 'read'))
            ->assertOk();

        $notification->refresh();
        $this->assertSame(NotificationStatus::Read, $notification->status);
        $this->assertNotNull($notification->read_at);

        // Un delivered tardío no degrada un read.
        $this->signedPost($this->payload('wamid.123', 'delivered'))
            ->assertOk();
        $this->assertSame(NotificationStatus::Read, $notification->fresh()->status);
    }

    public function test_failed_status_records_the_error(): void
    {
        $notification = $this->sentNotification('wamid.falla');

        $this->signedPost($this->payload('wamid.falla', 'failed', [
            'errors' => [
                ['code' => 131047, 'title' => 'Re-engagement message failed'],
            ],
        ]))->assertOk();

        $notification->refresh();
        $this->assertSame(NotificationStatus::Failed, $notification->status);
        $this->assertStringContainsString('Re-engagement', $notification->error_message);
    }

    public function test_invalid_signature_is_rejected_without_changes(): void
    {
        $notification = $this->sentNotification();

        $this->signedPost(
            $this->payload('wamid.123', 'delivered'),
            secret: 'otro-secreto'
        )->assertForbidden();

        $this->assertSame(NotificationStatus::Sent, $notification->fresh()->status);
    }

    public function test_sms_notifications_are_not_updated_by_whatsapp_webhook(): void
    {
        $notification = Notification::factory()->sent()->create([
            'channel' => 'sms',
            'provider_message_id' => 'sms-provider-123',
        ]);

        $this->signedPost($this->payload('sms-provider-123', 'delivered'))
            ->assertOk();
        $this->signedPost($this->payload('sms-provider-123', 'read'))
            ->assertOk();

        $notification->refresh();
        $this->assertSame(NotificationStatus::Sent, $notification->status);
        $this->assertNull($notification->delivered_at);
        $this->assertNull($notification->read_at);
    }

    public function test_unknown_message_id_is_ignored(): void
    {
        $notification = $this->sentNotification();

        $this->signedPost($this->payload('wamid.desconocido', 'delivered'))
            ->assertOk();

        $this->assertSame(NotificationStatus::Sent, $notification->fresh()->status);
    }
}
