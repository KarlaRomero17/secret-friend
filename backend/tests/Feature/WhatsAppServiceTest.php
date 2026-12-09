<?php

namespace Tests\Feature;

use App\Enums\NotificationStatus;
use App\Exceptions\WhatsAppApiException;
use App\Exceptions\WhatsAppConfigurationException;
use App\Models\Assignment;
use App\Models\Draw;
use App\Models\Notification;
use App\Models\Participant;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppServiceTest extends TestCase
{
    use RefreshDatabase;

    private WhatsAppService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(WhatsAppService::class);
        Config::set('services.whatsapp.mode', 'simulation');
    }

    private function notificationWithAssignment(): Notification
    {
        $draw = Draw::factory()->drawn()->create();
        $giver = Participant::factory()->for($draw)->create([
            'name' => 'Karla Ejemplo',
            'phone' => '+50377778888',
        ]);
        $receiver = Participant::factory()->for($draw)->create([
            'name' => 'Miguel Pérez',
            'phone' => '+50366665555',
        ]);
        $assignment = Assignment::create([
            'draw_id' => $draw->id,
            'giver_participant_id' => $giver->id,
            'receiver_participant_id' => $receiver->id,
        ]);

        return Notification::create([
            'draw_id' => $draw->id,
            'participant_id' => $giver->id,
            'assignment_id' => $assignment->id,
            'status' => NotificationStatus::Pending,
        ]);
    }

    private function configureLive(): void
    {
        Config::set('services.whatsapp.mode', 'live');
        Config::set('services.whatsapp.token', 'test-token');
        Config::set('services.whatsapp.phone_number_id', '123456789');
        Config::set('services.whatsapp.template_name', 'amigo_secreto');
        Config::set('services.whatsapp.template_language', 'es');
        Config::set('services.whatsapp.graph_api_version', 'v27.0');
    }

    public function test_simulation_mode_does_not_call_meta_and_marks_simulated(): void
    {
        Http::fake();
        $notification = $this->notificationWithAssignment();

        $this->service->sendAssignment($notification);

        $notification->refresh();
        $this->assertSame(NotificationStatus::Simulated, $notification->status);
        $this->assertStringStartsWith('sim_', $notification->provider_message_id);
        $this->assertSame('whatsapp', $notification->channel);
        $this->assertNotNull($notification->sent_at);
        $this->assertSame(1, $notification->attempts);
        Http::assertNothingSent();
    }

    public function test_live_mode_sends_template_to_the_giver_only(): void
    {
        $this->configureLive();
        Http::fake([
            '*' => Http::response([
                'messages' => [['id' => 'wamid.abc123']],
            ], 200),
        ]);

        $notification = $this->notificationWithAssignment();
        $this->service->sendAssignment($notification);

        $notification->refresh();
        $this->assertSame(NotificationStatus::Sent, $notification->status);
        $this->assertSame('wamid.abc123', $notification->provider_message_id);
        $this->assertSame(1, $notification->attempts);

        Http::assertSent(function (HttpRequest $request) use ($notification): bool {
            // El mensaje debe llegar al dador (notification.participant),
            // que es quien debe descubrir en privado a su amigo secreto.
            $giverPhone = $notification->participant->phone;
            $parameters = $request['template']['components'][0]['parameters'] ?? [];

            return $request->url() === 'https://graph.facebook.com/v27.0/123456789/messages'
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && $request['messaging_product'] === 'whatsapp'
                && $request['to'] === $giverPhone
                && $request['to'] !== $notification->assignment->receiverParticipant->phone
                && $request['type'] === 'template'
                && $request['template']['name'] === 'amigo_secreto'
                && $request['template']['language']['code'] === 'es'
                && array_column($parameters, 'text') === [
                    'Karla',
                    'Miguel',
                    $notification->draw->name,
                ];
        });
    }

    public function test_live_permanent_error_marks_failed_and_is_not_retryable(): void
    {
        $this->configureLive();
        Http::fake([
            '*' => Http::response([
                'error' => [
                    'code' => 131030,
                    'message' => 'Recipient phone number not in allowed list',
                ],
            ], 400),
        ]);

        $notification = $this->notificationWithAssignment();

        try {
            $this->service->sendAssignment($notification);
            $this->fail('Se esperaba WhatsAppApiException.');
        } catch (WhatsAppApiException $exception) {
            $this->assertFalse($exception->retryable);
        }

        $notification->refresh();
        $this->assertSame(NotificationStatus::Failed, $notification->status);
        $this->assertStringContainsString('not in allowed list', $notification->error_message);
        $this->assertSame(1, $notification->attempts);
    }

    public function test_live_transient_error_is_retryable(): void
    {
        $this->configureLive();
        Http::fake([
            '*' => Http::response([
                'error' => ['code' => 131000, 'message' => 'Temporalmente no disponible'],
            ], 500),
        ]);

        $notification = $this->notificationWithAssignment();

        try {
            $this->service->sendAssignment($notification);
            $this->fail('Se esperaba WhatsAppApiException.');
        } catch (WhatsAppApiException $exception) {
            $this->assertTrue($exception->retryable);
        }

        $this->assertSame(NotificationStatus::Failed, $notification->fresh()->status);
    }

    public function test_live_without_configuration_fails_without_calling_meta(): void
    {
        Config::set('services.whatsapp.mode', 'live');
        Config::set('services.whatsapp.token', null);
        Config::set('services.whatsapp.phone_number_id', null);
        Config::set('services.whatsapp.template_name', null);
        Http::fake();

        $notification = $this->notificationWithAssignment();

        try {
            $this->service->sendAssignment($notification);
            $this->fail('Se esperaba WhatsAppConfigurationException.');
        } catch (WhatsAppConfigurationException $exception) {
            $this->assertStringContainsString('token', $exception->getMessage());
        }

        $this->assertSame(NotificationStatus::Failed, $notification->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_already_sent_notification_is_not_sent_again(): void
    {
        Http::fake();
        $notification = $this->notificationWithAssignment();

        $this->service->sendAssignment($notification);
        $this->service->sendAssignment($notification);

        $this->assertSame(1, $notification->fresh()->attempts);
        Http::assertNothingSent();
    }
}
