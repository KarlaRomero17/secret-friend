<?php

namespace Tests\Feature;

use App\Contracts\AssignmentNotifier;
use App\Enums\DrawStatus;
use App\Enums\NotificationStatus;
use App\Exceptions\SmsGatewayException;
use App\Exceptions\WhatsAppApiException;
use App\Jobs\SendWhatsAppAssignmentJob;
use App\Models\Assignment;
use App\Models\Draw;
use App\Models\Notification;
use App\Models\Participant;
use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $token;

    private Draw $draw;

    /** @var Participant[] */
    private array $participants;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->token = $this->user->createToken('mobile')->plainTextToken;

        $this->draw = Draw::factory()->drawn()->for($this->user)->create();
        $this->participants = Participant::factory()
            ->for($this->draw)
            ->count(3)
            ->create()
            ->all();

        // Asignaciones en ciclo y una notificación pending por dador.
        $pairs = [
            [$this->participants[0], $this->participants[1]],
            [$this->participants[1], $this->participants[2]],
            [$this->participants[2], $this->participants[0]],
        ];

        foreach ($pairs as [$giver, $receiver]) {
            $assignment = Assignment::create([
                'draw_id' => $this->draw->id,
                'giver_participant_id' => $giver->id,
                'receiver_participant_id' => $receiver->id,
            ]);

            Notification::create([
                'draw_id' => $this->draw->id,
                'participant_id' => $giver->id,
                'assignment_id' => $assignment->id,
                'status' => NotificationStatus::Pending,
            ]);
        }
    }

    public function test_notify_queues_pending_notifications_once(): void
    {
        Queue::fake();

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/notify")
            ->assertAccepted()
            ->assertJsonPath('data.dispatched_count', 3)
            ->assertJsonPath('data.draw.status', 'notifying');

        Queue::assertPushed(SendWhatsAppAssignmentJob::class, 3);
        $this->assertSame(DrawStatus::Notifying, $this->draw->fresh()->status);
        $this->assertSame(
            3,
            Notification::where('draw_id', $this->draw->id)
                ->where('status', NotificationStatus::Queued->value)
                ->count()
        );

        // Segunda llamada: ya no hay pendientes por despachar.
        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/notify")
            ->assertAccepted()
            ->assertJsonPath('data.dispatched_count', 0);

        Queue::assertPushed(SendWhatsAppAssignmentJob::class, 3);
    }

    public function test_notify_before_draw_returns_conflict(): void
    {
        $draft = Draw::factory()->for($this->user)->create();

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draft->id}/notify")
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_draw_state');
    }

    public function test_panel_lists_masked_phones_without_assignments(): void
    {
        $response = $this->withToken($this->token)
            ->getJson("/api/v1/draws/{$this->draw->id}/notifications")
            ->assertOk();

        $items = collect($response->json('data'));
        $this->assertEqualsCanonicalizing(
            collect($this->participants)->pluck('name')->all(),
            $items->pluck('participant_name')->all()
        );
        $mine = $items->firstWhere('participant_id', $this->participants[0]->id);
        $this->assertSame(
            '••• '.substr($this->participants[0]->phone, -4),
            $mine['phone_masked']
        );
        $response->assertJsonPath('data.0.channel', 'whatsapp');
        $this->assertArrayHasKey('provider_message_id', $mine);
        $response->assertJsonMissingPath('data.0.assignment_id');
        $response->assertJsonMissingPath('data.0.receiver_participant_id');
        $this->assertStringNotContainsString('receiver', $response->getContent());
        $this->assertStringNotContainsString($this->participants[0]->phone, $response->getContent());
    }

    public function test_retry_requeues_failed_but_not_sent_notifications(): void
    {
        Queue::fake();

        $failed = Notification::where('draw_id', $this->draw->id)->first();
        $failed->update([
            'status' => NotificationStatus::Failed,
            'error_message' => 'Error temporal',
            'attempts' => 2,
        ]);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/notifications/{$failed->id}/retry")
            ->assertAccepted()
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.error_message', null);

        Queue::assertPushed(SendWhatsAppAssignmentJob::class, 1);

        $sent = Notification::where('draw_id', $this->draw->id)
            ->where('id', '!=', $failed->id)
            ->first();
        $sent->update([
            'status' => NotificationStatus::Sent,
            'provider_message_id' => 'wamid.ya-enviado',
            'sent_at' => now(),
        ]);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/notifications/{$sent->id}/retry")
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_draw_state');

        Queue::assertPushed(SendWhatsAppAssignmentJob::class, 1);
    }

    public function test_job_in_simulation_marks_notification_as_simulated(): void
    {
        Config::set('services.whatsapp.mode', 'simulation');
        $notification = Notification::where('draw_id', $this->draw->id)->first();

        (new SendWhatsAppAssignmentJob($notification->id))
            ->handle(app(WhatsAppService::class));

        $notification->refresh();
        $this->assertSame(NotificationStatus::Simulated, $notification->status);
        $this->assertSame('whatsapp', $notification->channel);
        $this->assertStringStartsWith('sim_', $notification->provider_message_id);
    }

    public function test_notify_and_retry_stamp_the_sms_channel(): void
    {
        Config::set('services.assignment.channel', 'sms');
        Queue::fake();

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/notify")
            ->assertAccepted()
            ->assertJsonPath('data.dispatched_count', 3);

        $this->assertSame(
            3,
            Notification::where('draw_id', $this->draw->id)
                ->where('status', NotificationStatus::Queued->value)
                ->where('channel', 'sms')
                ->count()
        );
    }

    public function test_retry_stamps_the_sms_channel(): void
    {
        Config::set('services.assignment.channel', 'sms');
        Queue::fake();

        $failed = Notification::where('draw_id', $this->draw->id)->first();
        $failed->update([
            'channel' => 'whatsapp',
            'status' => NotificationStatus::Failed,
            'error_message' => 'Error temporal',
            'attempts' => 1,
        ]);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/notifications/{$failed->id}/retry")
            ->assertAccepted()
            ->assertJsonPath('data.channel', 'sms')
            ->assertJsonPath('data.status', 'queued');

        Queue::assertPushed(SendWhatsAppAssignmentJob::class, 1);
    }

    public function test_job_in_sms_simulation_marks_notification_as_simulated(): void
    {
        Config::set('services.assignment.channel', 'sms');
        Config::set('services.sms_gateway.mode', 'simulation');
        Http::fake();

        $notification = Notification::where('draw_id', $this->draw->id)->first();

        (new SendWhatsAppAssignmentJob($notification->id))
            ->handle(app(AssignmentNotifier::class));

        $notification->refresh();
        $this->assertSame(NotificationStatus::Simulated, $notification->status);
        $this->assertSame('sms', $notification->channel);
        $this->assertStringStartsWith('sim_', $notification->provider_message_id);
        $this->assertSame(1, $notification->attempts);
        Http::assertNothingSent();
    }

    public function test_job_rethrows_retryable_sms_errors_for_the_queue(): void
    {
        Config::set('services.assignment.channel', 'sms');
        Config::set('services.sms_gateway.mode', 'live');
        Config::set('services.sms_gateway.url', 'http://192.0.2.10:8765/send');
        Config::set('services.sms_gateway.token', 'test-token');
        Http::fake([
            '*' => Http::response(['error' => 'Pasarela no disponible'], 503),
        ]);

        $notification = Notification::where('draw_id', $this->draw->id)->first();

        try {
            (new SendWhatsAppAssignmentJob($notification->id))
                ->handle(app(AssignmentNotifier::class));
            $this->fail('Se esperaba SmsGatewayException reintentable.');
        } catch (SmsGatewayException $exception) {
            $this->assertTrue($exception->retryable);
        }

        $notification->refresh();
        $this->assertSame(NotificationStatus::Failed, $notification->status);
        $this->assertSame('sms', $notification->channel);
        $this->assertSame(1, $notification->attempts);
    }

    public function test_job_rethrows_retryable_errors_for_the_queue(): void
    {
        Config::set('services.whatsapp.mode', 'live');
        Config::set('services.whatsapp.token', 'test-token');
        Config::set('services.whatsapp.phone_number_id', '123456789');
        Config::set('services.whatsapp.template_name', 'amigo_secreto');
        Http::fake([
            '*' => Http::response([
                'error' => ['code' => 131000, 'message' => 'Temporal'],
            ], 500),
        ]);

        $notification = Notification::where('draw_id', $this->draw->id)->first();

        try {
            (new SendWhatsAppAssignmentJob($notification->id))
                ->handle(app(WhatsAppService::class));
            $this->fail('Se esperaba WhatsAppApiException reintentable.');
        } catch (WhatsAppApiException $exception) {
            $this->assertTrue($exception->retryable);
        }

        $notification->refresh();
        $this->assertSame(NotificationStatus::Failed, $notification->status);
        $this->assertSame(1, $notification->attempts);
    }

    public function test_other_user_gets_404_on_notification_endpoints(): void
    {
        $other = User::factory()->create();
        $otherToken = $other->createToken('mobile')->plainTextToken;
        $notification = Notification::where('draw_id', $this->draw->id)->first();

        $this->withToken($otherToken)
            ->getJson("/api/v1/draws/{$this->draw->id}/notifications")
            ->assertNotFound();

        $this->withToken($otherToken)
            ->postJson("/api/v1/draws/{$this->draw->id}/notify")
            ->assertNotFound();

        $this->withToken($otherToken)
            ->postJson("/api/v1/draws/{$this->draw->id}/notifications/{$notification->id}/retry")
            ->assertNotFound();
    }
}
