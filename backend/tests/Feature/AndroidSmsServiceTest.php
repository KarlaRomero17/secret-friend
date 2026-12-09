<?php

namespace Tests\Feature;

use App\Contracts\AssignmentNotifier;
use App\Enums\NotificationStatus;
use App\Exceptions\AssignmentDeliveryException;
use App\Exceptions\SmsGatewayConfigurationException;
use App\Exceptions\SmsGatewayException;
use App\Models\Assignment;
use App\Models\Draw;
use App\Models\Notification;
use App\Models\Participant;
use App\Services\AndroidSmsService;
use App\Services\AssignmentNotifierResolver;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AndroidSmsServiceTest extends TestCase
{
    use RefreshDatabase;

    private AndroidSmsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(AndroidSmsService::class);
        Config::set('services.sms_gateway.mode', 'simulation');
        Config::set('services.sms_gateway.url', null);
        Config::set('services.sms_gateway.token', null);
        Config::set('services.sms_gateway.timeout_seconds', 30);
    }

    private function notificationWithAssignment(array $drawAttributes = []): Notification
    {
        $draw = Draw::factory()->drawn()->create($drawAttributes);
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
            'channel' => 'sms',
        ]);
    }

    private function configureLive(): void
    {
        Config::set('services.sms_gateway.mode', 'live');
        Config::set('services.sms_gateway.url', 'http://192.0.2.10:8765/send');
        Config::set('services.sms_gateway.token', 'test-gateway-token');
        Config::set('services.assignment.channel', 'sms');
    }

    public function test_simulation_does_not_call_gateway_and_marks_simulated(): void
    {
        Http::fake();
        $notification = $this->notificationWithAssignment();

        $this->service->sendAssignment($notification);

        $notification->refresh();
        $this->assertSame(NotificationStatus::Simulated, $notification->status);
        $this->assertSame('sms', $notification->channel);
        $this->assertStringStartsWith('sim_', $notification->provider_message_id);
        $this->assertNotNull($notification->sent_at);
        $this->assertNull($notification->delivered_at);
        $this->assertNull($notification->read_at);
        $this->assertSame(1, $notification->attempts);
        Http::assertNothingSent();
    }

    public function test_live_sends_to_the_giver_with_message_and_idempotency_key(): void
    {
        $this->configureLive();
        Http::fake([
            '*' => Http::response([
                'status' => 'sent',
                'provider_message_id' => 'sms-gw-abc123',
            ], 200),
        ]);

        $notification = $this->notificationWithAssignment();
        $this->service->sendAssignment($notification);

        $notification->refresh();
        $this->assertSame(NotificationStatus::Sent, $notification->status);
        $this->assertSame('sms', $notification->channel);
        $this->assertSame('sms-gw-abc123', $notification->provider_message_id);
        $this->assertNotNull($notification->sent_at);
        $this->assertNull($notification->delivered_at);
        $this->assertNull($notification->read_at);
        $this->assertSame(1, $notification->attempts);

        $expectedMessage = 'Hola Karla: tu amigo secreto en '.$notification->draw->name
            .' es Miguel. Que sea un secreto.';

        Http::assertSent(function (HttpRequest $request) use ($notification, $expectedMessage): bool {
            return $request->url() === 'http://192.0.2.10:8765/send'
                && $request->hasHeader('Authorization', 'Bearer test-gateway-token')
                && $request['to'] === '+50377778888'
                && $request['to'] !== '+50366665555'
                && $request['message'] === $expectedMessage
                && $request['notification_id'] === $notification->id
                && $request['idempotency_key'] === 'notification-'.$notification->id;
        });
    }

    public function test_live_without_configuration_fails_without_calling_gateway(): void
    {
        Config::set('services.sms_gateway.mode', 'live');
        Config::set('services.sms_gateway.url', null);
        Config::set('services.sms_gateway.token', null);
        Http::fake();

        $notification = $this->notificationWithAssignment();

        try {
            $this->service->sendAssignment($notification);
            $this->fail('Se esperaba SmsGatewayConfigurationException.');
        } catch (SmsGatewayConfigurationException $exception) {
            $this->assertFalse($exception->retryable);
            $this->assertStringContainsString('url', $exception->getMessage());
            $this->assertStringContainsString('token', $exception->getMessage());
        }

        $notification->refresh();
        $this->assertSame(NotificationStatus::Failed, $notification->status);
        $this->assertSame('sms', $notification->channel);
        $this->assertSame(1, $notification->attempts);
        Http::assertNothingSent();
    }

    public function test_gateway_4xx_error_is_not_retryable(): void
    {
        $this->configureLive();
        Http::fake([
            '*' => Http::response(['error' => 'Token inválido'], 401),
        ]);

        $notification = $this->notificationWithAssignment();

        try {
            $this->service->sendAssignment($notification);
            $this->fail('Se esperaba SmsGatewayException.');
        } catch (SmsGatewayException $exception) {
            $this->assertFalse($exception->retryable);
        }

        $notification->refresh();
        $this->assertSame(NotificationStatus::Failed, $notification->status);
        $this->assertStringContainsString('Token inválido', $notification->error_message);
        $this->assertSame(1, $notification->attempts);
    }

    public function test_gateway_5xx_error_is_retryable(): void
    {
        $this->configureLive();
        Http::fake([
            '*' => Http::response(['error' => 'Radio no listo'], 503),
        ]);

        $notification = $this->notificationWithAssignment();

        try {
            $this->service->sendAssignment($notification);
            $this->fail('Se esperaba SmsGatewayException.');
        } catch (SmsGatewayException $exception) {
            $this->assertTrue($exception->retryable);
        }

        $this->assertSame(NotificationStatus::Failed, $notification->fresh()->status);
    }

    public function test_gateway_timeout_is_retryable(): void
    {
        $this->configureLive();
        Http::fake(function () {
            throw new ConnectionException('Timeout');
        });

        $notification = $this->notificationWithAssignment();

        try {
            $this->service->sendAssignment($notification);
            $this->fail('Se esperaba SmsGatewayException.');
        } catch (SmsGatewayException $exception) {
            $this->assertTrue($exception->retryable);
        }

        $notification->refresh();
        $this->assertSame(NotificationStatus::Failed, $notification->status);
        $this->assertStringContainsString('pasarela SMS', $notification->error_message);
    }

    public function test_already_sent_notification_is_not_sent_again(): void
    {
        $this->configureLive();
        Http::fake([
            '*' => Http::response([
                'status' => 'sent',
                'provider_message_id' => 'sms-gw-abc123',
            ], 200),
        ]);

        $notification = $this->notificationWithAssignment();
        $this->service->sendAssignment($notification);
        $this->service->sendAssignment($notification);

        $this->assertSame(1, $notification->fresh()->attempts);
        Http::assertSentCount(1);
    }

    public function test_invalid_assignment_fails_as_configuration_error(): void
    {
        Http::fake();
        $notification = $this->notificationWithAssignment();
        $assignmentId = $notification->assignment->id;
        // FKs diferidas: la asignación queda apuntando a un receptor inexistente.
        DB::statement('PRAGMA defer_foreign_keys = ON');
        DB::table('assignments')->where('id', $assignmentId)
            ->update(['receiver_participant_id' => 999999]);
        $notification->unsetRelation('assignment');

        try {
            $this->service->sendAssignment($notification);
            $this->fail('Se esperaba SmsGatewayConfigurationException.');
        } catch (SmsGatewayConfigurationException $exception) {
            $this->assertFalse($exception->retryable);
        }

        $this->assertSame(NotificationStatus::Failed, $notification->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_too_long_message_fails_without_calling_gateway(): void
    {
        $this->configureLive();
        Http::fake();

        $notification = $this->notificationWithAssignment([
            'name' => str_repeat('A', 320),
        ]);

        try {
            $this->service->sendAssignment($notification);
            $this->fail('Se esperaba SmsGatewayException.');
        } catch (SmsGatewayException $exception) {
            $this->assertFalse($exception->retryable);
            $this->assertStringContainsString('320 caracteres', $exception->getMessage());
        }

        $notification->refresh();
        $this->assertSame(NotificationStatus::Failed, $notification->status);
        $this->assertSame('sms', $notification->channel);
        Http::assertNothingSent();
    }

    public function test_resolver_selects_the_configured_channel(): void
    {
        $resolver = app(AssignmentNotifierResolver::class);

        Config::set('services.assignment.channel', 'sms');
        $this->assertInstanceOf(AndroidSmsService::class, $resolver->resolve());
        $this->assertSame('sms', $resolver->channel());

        Config::set('services.assignment.channel', 'whatsapp');
        $this->assertInstanceOf(WhatsAppService::class, $resolver->resolve());
        $this->assertSame('whatsapp', $resolver->channel());

        $this->assertInstanceOf(AssignmentNotifier::class, app(AssignmentNotifier::class));

        Config::set('services.assignment.channel', 'correo');
        try {
            $resolver->resolve();
            $this->fail('Se esperaba AssignmentDeliveryException.');
        } catch (AssignmentDeliveryException $exception) {
            $this->assertFalse($exception->retryable);
        }
    }
}
