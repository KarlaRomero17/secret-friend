<?php

namespace Tests\Feature;

use App\Enums\DrawStatus;
use App\Models\Assignment;
use App\Models\Draw;
use App\Models\DrawExclusion;
use App\Models\Notification;
use App\Models\Participant;
use App\Models\User;
use Database\Seeders\DemoDrawSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_relationships_and_enum_casts(): void
    {
        $draw = Draw::factory()->drawn()->create([
            'budget' => 25.5,
        ]);
        $participants = Participant::factory()->for($draw)->count(3)->create();

        $exclusion = DrawExclusion::create([
            'draw_id' => $draw->id,
            'participant_id' => $participants[0]->id,
            'excluded_participant_id' => $participants[1]->id,
        ]);
        $assignment = Assignment::create([
            'draw_id' => $draw->id,
            'giver_participant_id' => $participants[0]->id,
            'receiver_participant_id' => $participants[1]->id,
        ]);
        $notification = Notification::create([
            'draw_id' => $draw->id,
            'participant_id' => $participants[0]->id,
            'assignment_id' => $assignment->id,
        ]);

        $this->assertSame(DrawStatus::Drawn, $draw->status);
        $this->assertSame('25.50', $draw->budget);
        $this->assertNotNull($draw->drawn_at);
        $this->assertInstanceOf(User::class, $draw->user);
        $this->assertCount(3, $draw->fresh()->participants);
        $this->assertTrue($draw->exclusions->contains($exclusion));
        $this->assertTrue($draw->assignments->contains($assignment));
        $this->assertTrue($draw->notifications->contains($notification));
        $this->assertTrue($participants[0]->exclusionsGiven->contains($exclusion));
        $this->assertTrue($participants[1]->exclusionsReceived->contains($exclusion));
        $this->assertSame($participants[0]->id, $assignment->giverParticipant->id);
        $this->assertSame($participants[1]->id, $assignment->receiverParticipant->id);
        $this->assertSame($assignment->id, $notification->assignment->id);
        $this->assertSame($participants[0]->id, $notification->participant->id);
    }

    public function test_factories_create_coherent_related_models(): void
    {
        $exclusion = DrawExclusion::factory()->create();
        $this->assertSame($exclusion->draw_id, $exclusion->participant->draw_id);
        $this->assertSame($exclusion->draw_id, $exclusion->excludedParticipant->draw_id);
        $this->assertNotSame($exclusion->participant_id, $exclusion->excluded_participant_id);

        $assignment = Assignment::factory()->create();
        $this->assertSame($assignment->draw_id, $assignment->giverParticipant->draw_id);
        $this->assertSame($assignment->draw_id, $assignment->receiverParticipant->draw_id);
        $this->assertNotSame($assignment->giver_participant_id, $assignment->receiver_participant_id);

        $notification = Notification::factory()->sent()->create();
        $this->assertSame($notification->draw_id, $notification->assignment->draw_id);
        $this->assertSame($notification->participant_id, $notification->assignment->giver_participant_id);
        $this->assertNotNull($notification->provider_message_id);
        $this->assertSame('whatsapp', $notification->channel);
    }

    public function test_phone_is_unique_per_draw_but_reusable_across_draws(): void
    {
        $drawA = Draw::factory()->create();
        $drawB = Draw::factory()->create();

        Participant::factory()->for($drawA)->create(['phone' => '+50300000001']);
        Participant::factory()->for($drawB)->create(['phone' => '+50300000001']);

        $this->expectException(QueryException::class);
        Participant::factory()->for($drawA)->create(['phone' => '+50300000001']);
    }

    public function test_assignment_giver_is_unique_per_draw(): void
    {
        $draw = Draw::factory()->create();
        $participants = Participant::factory()->for($draw)->count(3)->create();

        Assignment::create([
            'draw_id' => $draw->id,
            'giver_participant_id' => $participants[0]->id,
            'receiver_participant_id' => $participants[1]->id,
        ]);

        $this->expectException(QueryException::class);
        Assignment::create([
            'draw_id' => $draw->id,
            'giver_participant_id' => $participants[0]->id,
            'receiver_participant_id' => $participants[2]->id,
        ]);
    }

    public function test_assignment_receiver_is_unique_per_draw(): void
    {
        $draw = Draw::factory()->create();
        $participants = Participant::factory()->for($draw)->count(3)->create();

        Assignment::create([
            'draw_id' => $draw->id,
            'giver_participant_id' => $participants[0]->id,
            'receiver_participant_id' => $participants[2]->id,
        ]);

        $this->expectException(QueryException::class);
        Assignment::create([
            'draw_id' => $draw->id,
            'giver_participant_id' => $participants[1]->id,
            'receiver_participant_id' => $participants[2]->id,
        ]);
    }

    public function test_assignment_cannot_reference_participant_from_another_draw(): void
    {
        $draw = Draw::factory()->create();
        $insider = Participant::factory()->for($draw)->create();
        $outsider = Participant::factory()->create();

        $this->expectException(QueryException::class);
        Assignment::create([
            'draw_id' => $draw->id,
            'giver_participant_id' => $outsider->id,
            'receiver_participant_id' => $insider->id,
        ]);
    }

    public function test_exclusion_cannot_reference_participant_from_another_draw(): void
    {
        $draw = Draw::factory()->create();
        $insider = Participant::factory()->for($draw)->create();
        $outsider = Participant::factory()->create();

        $this->expectException(QueryException::class);
        DrawExclusion::create([
            'draw_id' => $draw->id,
            'participant_id' => $outsider->id,
            'excluded_participant_id' => $insider->id,
        ]);
    }

    public function test_duplicate_exclusion_is_rejected(): void
    {
        $exclusion = DrawExclusion::factory()->create();

        $this->expectException(QueryException::class);
        DrawExclusion::create([
            'draw_id' => $exclusion->draw_id,
            'participant_id' => $exclusion->participant_id,
            'excluded_participant_id' => $exclusion->excluded_participant_id,
        ]);
    }

    public function test_deleting_a_draw_cascades_to_children_but_not_user(): void
    {
        $draw = Draw::factory()->create();
        $participants = Participant::factory()->for($draw)->count(2)->create();
        DrawExclusion::create([
            'draw_id' => $draw->id,
            'participant_id' => $participants[0]->id,
            'excluded_participant_id' => $participants[1]->id,
        ]);
        $assignment = Assignment::create([
            'draw_id' => $draw->id,
            'giver_participant_id' => $participants[0]->id,
            'receiver_participant_id' => $participants[1]->id,
        ]);
        Notification::create([
            'draw_id' => $draw->id,
            'participant_id' => $participants[0]->id,
            'assignment_id' => $assignment->id,
        ]);

        $userId = $draw->user_id;
        $draw->delete();

        $this->assertSame(0, Participant::count());
        $this->assertSame(0, DrawExclusion::count());
        $this->assertSame(0, Assignment::count());
        $this->assertSame(0, Notification::count());
        $this->assertDatabaseHas('users', ['id' => $userId]);
    }

    public function test_demo_seeder_creates_prepared_draw_without_assignments(): void
    {
        (new DemoDrawSeeder)->run();

        $this->assertSame(1, User::count());
        $this->assertSame(1, Draw::count());
        $this->assertSame(4, Participant::count());
        $this->assertSame(2, DrawExclusion::count());
        $this->assertSame(0, Assignment::count());
        $this->assertSame(0, Notification::count());

        $draw = Draw::firstOrFail();
        $this->assertSame(DrawStatus::Prepared, $draw->status);
        $this->assertCount(4, $draw->participants);
        $this->assertSame(
            4,
            $draw->participants->pluck('phone')->unique()->count()
        );
    }

    public function test_check_constraints_are_enforced_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Los CHECK constraints solo se crean en PostgreSQL.');
        }

        $draw = Draw::factory()->create();
        $participant = Participant::factory()->for($draw)->create();

        $this->expectException(QueryException::class);
        Assignment::create([
            'draw_id' => $draw->id,
            'giver_participant_id' => $participant->id,
            'receiver_participant_id' => $participant->id,
        ]);
    }
}
