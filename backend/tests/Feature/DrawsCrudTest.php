<?php

namespace Tests\Feature;

use App\Enums\DrawStatus;
use App\Enums\NotificationStatus;
use App\Models\Draw;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DrawsCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->token = $this->user->createToken('mobile')->plainTextToken;
    }

    public function test_authenticated_user_can_crud_own_draws(): void
    {
        $created = $this->withToken($this->token)
            ->postJson('/api/v1/draws', [
                'name' => 'Intercambio familiar',
                'description' => 'Navidad en casa',
                'event_date' => '2026-12-24',
                'budget' => 25.50,
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Intercambio familiar')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.participants_count', 0);

        $drawId = $created->json('data.id');

        $this->withToken($this->token)
            ->getJson('/api/v1/draws')
            ->assertOk()
            ->assertJsonPath('data.0.id', $drawId);

        $this->withToken($this->token)
            ->patchJson("/api/v1/draws/{$drawId}", [
                'name' => 'Intercambio familiar 2026',
                'budget' => 30,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Intercambio familiar 2026')
            ->assertJsonPath('data.budget', '30.00');

        $this->withToken($this->token)
            ->deleteJson("/api/v1/draws/{$drawId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('draws', ['id' => $drawId]);
    }

    public function test_draw_creation_validation(): void
    {
        $this->withToken($this->token)
            ->postJson('/api/v1/draws', [
                'name' => '',
                'event_date' => 'no-es-fecha',
                'budget' => -5,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'event_date', 'budget']);
    }

    public function test_user_cannot_access_another_users_draw(): void
    {
        $otherDraw = Draw::factory()->create();

        $this->withToken($this->token)
            ->getJson("/api/v1/draws/{$otherDraw->id}")
            ->assertNotFound();

        $this->withToken($this->token)
            ->patchJson("/api/v1/draws/{$otherDraw->id}", ['name' => 'Hackeado'])
            ->assertNotFound();

        $this->withToken($this->token)
            ->deleteJson("/api/v1/draws/{$otherDraw->id}")
            ->assertNotFound();

        $this->withToken($this->token)
            ->getJson('/api/v1/draws')
            ->assertOk()
            ->assertJsonMissingPath('data.0.id');

        $this->assertDatabaseHas('draws', ['id' => $otherDraw->id, 'name' => $otherDraw->name]);
    }

    public function test_draws_require_authentication(): void
    {
        $this->getJson('/api/v1/draws')->assertUnauthorized();
        $this->postJson('/api/v1/draws', [])->assertUnauthorized();
    }

    public function test_drawn_draw_cannot_be_updated_or_deleted(): void
    {
        $draw = Draw::factory()->drawn()->for($this->user)->create();

        $this->withToken($this->token)
            ->patchJson("/api/v1/draws/{$draw->id}", ['name' => 'Otro nombre'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_draw_state');

        $this->withToken($this->token)
            ->deleteJson("/api/v1/draws/{$draw->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_draw_state');

        $this->assertDatabaseHas('draws', ['id' => $draw->id]);
    }

    public function test_dashboard_summary_counts_only_own_draws(): void
    {
        Draw::factory()->for($this->user)->create([
            'status' => DrawStatus::Draft,
            'event_date' => now()->addDays(5)->toDateString(),
        ]);
        Draw::factory()->prepared()->for($this->user)->create([
            'event_date' => now()->addDays(10)->toDateString(),
        ]);
        $drawn = Draw::factory()->drawn()->for($this->user)->create([
            'event_date' => now()->subDays(1)->toDateString(),
        ]);
        Draw::factory()->for($this->user)->create([
            'status' => DrawStatus::Finished,
            'event_date' => now()->subDays(20)->toDateString(),
        ]);
        // Sorteo ajeno: no debe contar.
        Draw::factory()->create(['event_date' => now()->addDays(3)->toDateString()]);

        Notification::factory()->for($drawn)->create();
        Notification::factory()->for($drawn)->create([
            'status' => NotificationStatus::Failed,
        ]);

        $this->withToken($this->token)
            ->getJson('/api/v1/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.total_draws', 4)
            ->assertJsonPath('data.draft_draws', 1)
            ->assertJsonPath('data.active_draws', 2)
            ->assertJsonPath('data.finished_draws', 1)
            ->assertJsonPath('data.upcoming_exchanges', 2)
            ->assertJsonPath('data.notifications_by_status.pending', 1)
            ->assertJsonPath('data.notifications_by_status.failed', 1)
            ->assertJsonPath('data.notifications_by_status.queued', 0);
    }
}
