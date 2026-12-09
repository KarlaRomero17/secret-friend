<?php

namespace Tests\Feature;

use App\Enums\DrawStatus;
use App\Enums\NotificationStatus;
use App\Models\Assignment;
use App\Models\Draw;
use App\Models\DrawExclusion;
use App\Models\Notification;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DrawExecutionTest extends TestCase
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

    private function drawWithParticipants(int $count): Draw
    {
        $draw = Draw::factory()->prepared()->for($this->user)->create();
        Participant::factory()->for($draw)->count($count)->create();

        return $draw;
    }

    public function test_execute_creates_a_valid_draw_without_exposing_assignments(): void
    {
        $draw = $this->drawWithParticipants(4);

        $response = $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/draw")
            ->assertOk()
            ->assertJsonPath('data.status', 'drawn')
            ->assertJsonPath('data.participants_count', 4)
            ->assertJsonPath('data.notifications_count', 4);

        $this->assertStringNotContainsString('giver', $response->getContent());
        $this->assertStringNotContainsString('receiver', $response->getContent());
        $this->assertStringNotContainsString('assignment', $response->getContent());

        $assignments = Assignment::where('draw_id', $draw->id)->get();
        $this->assertCount(4, $assignments);

        $givers = $assignments->pluck('giver_participant_id');
        $receivers = $assignments->pluck('receiver_participant_id');

        $this->assertEqualsCanonicalizing(
            $draw->participants()->pluck('id')->all(),
            $givers->all()
        );
        $this->assertEqualsCanonicalizing($givers->all(), $receivers->all());

        foreach ($assignments as $assignment) {
            $this->assertNotSame(
                $assignment->giver_participant_id,
                $assignment->receiver_participant_id
            );
        }

        $notifications = Notification::where('draw_id', $draw->id)->get();
        $this->assertCount(4, $notifications);
        $this->assertTrue(
            $notifications->every(
                fn (Notification $n): bool => $n->status === NotificationStatus::Pending
                    && $givers->contains($n->participant_id)
            )
        );
    }

    public function test_execute_respects_exclusions(): void
    {
        $draw = $this->drawWithParticipants(4);
        [$a, $b, $c, $d] = $draw->participants()->orderBy('id')->get();

        DrawExclusion::create([
            'draw_id' => $draw->id,
            'participant_id' => $a->id,
            'excluded_participant_id' => $b->id,
        ]);
        DrawExclusion::create([
            'draw_id' => $draw->id,
            'participant_id' => $c->id,
            'excluded_participant_id' => $d->id,
        ]);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/draw")
            ->assertOk();

        $this->assertDatabaseMissing('assignments', [
            'draw_id' => $draw->id,
            'giver_participant_id' => $a->id,
            'receiver_participant_id' => $b->id,
        ]);
        $this->assertDatabaseMissing('assignments', [
            'draw_id' => $draw->id,
            'giver_participant_id' => $c->id,
            'receiver_participant_id' => $d->id,
        ]);
    }

    public function test_execute_requires_at_least_three_participants(): void
    {
        $draw = $this->drawWithParticipants(2);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/draw")
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_draw_state');

        $this->assertSame(0, Assignment::where('draw_id', $draw->id)->count());
        $this->assertSame(DrawStatus::Prepared, $draw->fresh()->status);
    }

    public function test_execute_with_impossible_exclusions_creates_nothing(): void
    {
        $draw = $this->drawWithParticipants(3);
        [$a, $b, $c] = $draw->participants()->orderBy('id')->get();

        // A excluye a todos: no existe combinación válida.
        DrawExclusion::create([
            'draw_id' => $draw->id,
            'participant_id' => $a->id,
            'excluded_participant_id' => $b->id,
        ]);
        DrawExclusion::create([
            'draw_id' => $draw->id,
            'participant_id' => $a->id,
            'excluded_participant_id' => $c->id,
        ]);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/draw")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'no_valid_assignment');

        $this->assertSame(0, Assignment::where('draw_id', $draw->id)->count());
        $this->assertSame(0, Notification::where('draw_id', $draw->id)->count());
        $this->assertSame(DrawStatus::Prepared, $draw->fresh()->status);
        $this->assertNull($draw->fresh()->drawn_at);
    }

    public function test_execute_is_idempotent(): void
    {
        $draw = $this->drawWithParticipants(4);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/draw")
            ->assertOk();

        $firstIds = Assignment::where('draw_id', $draw->id)->orderBy('id')->pluck('id')->all();
        $firstDrawnAt = $draw->fresh()->drawn_at;

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/draw")
            ->assertOk()
            ->assertJsonPath('data.status', 'drawn');

        $this->assertSame(
            $firstIds,
            Assignment::where('draw_id', $draw->id)->orderBy('id')->pluck('id')->all()
        );
        $this->assertTrue($draw->fresh()->drawn_at->equalTo($firstDrawnAt));
        $this->assertSame(4, Notification::where('draw_id', $draw->id)->count());
    }

    public function test_redraw_before_notifications_regenerates_assignments(): void
    {
        $draw = $this->drawWithParticipants(4);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/draw")
            ->assertOk();

        $firstIds = Assignment::where('draw_id', $draw->id)->pluck('id')->all();

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/redraw")
            ->assertOk()
            ->assertJsonPath('data.status', 'drawn');

        $secondIds = Assignment::where('draw_id', $draw->id)->pluck('id')->all();
        $this->assertCount(4, $secondIds);
        $this->assertEmpty(array_intersect($firstIds, $secondIds));
        $this->assertSame(4, Notification::where('draw_id', $draw->id)->count());
    }

    public function test_redraw_is_blocked_once_notifications_were_sent(): void
    {
        $draw = $this->drawWithParticipants(3);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/draw")
            ->assertOk();

        Notification::where('draw_id', $draw->id)->first()->update([
            'status' => NotificationStatus::Sent,
            'sent_at' => now(),
        ]);

        $assignmentIds = Assignment::where('draw_id', $draw->id)->pluck('id')->all();

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/redraw")
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_draw_state');

        $this->assertSame(
            $assignmentIds,
            Assignment::where('draw_id', $draw->id)->pluck('id')->all()
        );
    }

    public function test_redraw_before_any_draw_returns_conflict(): void
    {
        $draw = $this->drawWithParticipants(3);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/redraw")
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_draw_state');
    }

    public function test_other_user_cannot_execute_or_redraw(): void
    {
        $draw = $this->drawWithParticipants(3);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$draw->id}/draw")
            ->assertOk();

        $other = User::factory()->create();
        $otherToken = $other->createToken('mobile')->plainTextToken;

        // El guard cachea el usuario en el mismo proceso de test.
        auth()->forgetGuards();

        $this->withToken($otherToken)
            ->postJson("/api/v1/draws/{$draw->id}/draw")
            ->assertNotFound();

        $this->withToken($otherToken)
            ->postJson("/api/v1/draws/{$draw->id}/redraw")
            ->assertNotFound();

        $this->assertSame(3, Assignment::where('draw_id', $draw->id)->count());
    }
}
