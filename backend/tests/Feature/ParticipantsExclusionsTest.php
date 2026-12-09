<?php

namespace Tests\Feature;

use App\Models\Draw;
use App\Models\DrawExclusion;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParticipantsExclusionsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $token;

    private Draw $draw;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->token = $this->user->createToken('mobile')->plainTextToken;
        $this->draw = Draw::factory()->for($this->user)->create();
    }

    public function test_participant_phone_is_normalized_to_e164(): void
    {
        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/participants", [
                'name' => 'Karla Ejemplo',
                'phone' => ' +503 7777-8888 ',
            ])
            ->assertCreated()
            ->assertJsonPath('data.phone', '+50377778888');

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/participants", [
                'name' => 'Miguel Ejemplo',
                'phone' => '00503 6666 5555',
            ])
            ->assertCreated()
            ->assertJsonPath('data.phone', '+50366665555');

        $this->assertDatabaseHas('participants', ['phone' => '+50377778888']);
    }

    public function test_participant_phone_must_be_international_and_unique_per_draw(): void
    {
        Participant::factory()->for($this->draw)->create(['phone' => '+50377778888']);

        // Duplicado tras normalizar (00 → +).
        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/participants", [
                'name' => 'Duplicada',
                'phone' => '0050377778888',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone']);

        // Sin prefijo internacional.
        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/participants", [
                'name' => 'Sin Prefijo',
                'phone' => '77778888',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone']);

        // El mismo teléfono sí vale en otro sorteo del mismo usuario.
        $otherDraw = Draw::factory()->for($this->user)->create();
        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$otherDraw->id}/participants", [
                'name' => 'En otro sorteo',
                'phone' => '+50377778888',
            ])
            ->assertCreated();
    }

    public function test_participant_can_be_updated_and_deleted(): void
    {
        $participant = Participant::factory()->for($this->draw)->create([
            'phone' => '+50377778888',
        ]);
        $other = Participant::factory()->for($this->draw)->create([
            'phone' => '+50366665555',
        ]);

        $this->withToken($this->token)
            ->patchJson("/api/v1/draws/{$this->draw->id}/participants/{$participant->id}", [
                'name' => 'Karla Actualizada',
                'phone' => '+50377778888',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Karla Actualizada');

        $this->withToken($this->token)
            ->patchJson("/api/v1/draws/{$this->draw->id}/participants/{$participant->id}", [
                'phone' => '+50366665555',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone']);

        $this->withToken($this->token)
            ->deleteJson("/api/v1/draws/{$this->draw->id}/participants/{$other->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('participants', ['id' => $other->id]);
    }

    public function test_participants_of_another_draw_return_404(): void
    {
        $otherDraw = Draw::factory()->for($this->user)->create();
        $foreign = Participant::factory()->for($otherDraw)->create();

        $this->withToken($this->token)
            ->patchJson("/api/v1/draws/{$this->draw->id}/participants/{$foreign->id}", [
                'name' => 'Cambiada',
            ])
            ->assertNotFound();

        $this->withToken($this->token)
            ->deleteJson("/api/v1/draws/{$this->draw->id}/participants/{$foreign->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('participants', [
            'id' => $foreign->id,
            'name' => $foreign->name,
        ]);
    }

    public function test_participants_of_another_users_draw_return_404(): void
    {
        $otherDraw = Draw::factory()->create();
        $foreign = Participant::factory()->for($otherDraw)->create();

        $this->withToken($this->token)
            ->getJson("/api/v1/draws/{$otherDraw->id}/participants")
            ->assertNotFound();

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$otherDraw->id}/participants", [
                'name' => 'Intrusa',
                'phone' => '+50377778888',
            ])
            ->assertNotFound();

        $this->withToken($this->token)
            ->deleteJson("/api/v1/draws/{$otherDraw->id}/participants/{$foreign->id}")
            ->assertNotFound();
    }

    public function test_drawn_draw_participants_are_immutable(): void
    {
        $drawn = Draw::factory()->drawn()->for($this->user)->create();
        $participant = Participant::factory()->for($drawn)->create();

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$drawn->id}/participants", [
                'name' => 'Tarde',
                'phone' => '+50377778888',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_draw_state');

        $this->withToken($this->token)
            ->patchJson("/api/v1/draws/{$drawn->id}/participants/{$participant->id}", [
                'name' => 'Nuevo nombre',
            ])
            ->assertStatus(409);

        $this->withToken($this->token)
            ->deleteJson("/api/v1/draws/{$drawn->id}/participants/{$participant->id}")
            ->assertStatus(409);

        $this->assertDatabaseHas('participants', ['id' => $participant->id]);
    }

    public function test_exclusion_can_be_created_listed_and_deleted(): void
    {
        $ana = Participant::factory()->for($this->draw)->create(['name' => 'Ana']);
        $miguel = Participant::factory()->for($this->draw)->create(['name' => 'Miguel']);

        $created = $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/exclusions", [
                'participant_id' => $ana->id,
                'excluded_participant_id' => $miguel->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.participant_name', 'Ana')
            ->assertJsonPath('data.excluded_participant_name', 'Miguel');

        $this->withToken($this->token)
            ->getJson("/api/v1/draws/{$this->draw->id}/exclusions")
            ->assertOk()
            ->assertJsonPath('data.0.id', $created->json('data.id'));

        $this->withToken($this->token)
            ->deleteJson("/api/v1/draws/{$this->draw->id}/exclusions/{$created->json('data.id')}")
            ->assertNoContent();

        $this->assertSame(0, DrawExclusion::count());
    }

    public function test_exclusion_validation(): void
    {
        $ana = Participant::factory()->for($this->draw)->create();
        $foreign = Participant::factory()->create();

        // Autoexclusión.
        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/exclusions", [
                'participant_id' => $ana->id,
                'excluded_participant_id' => $ana->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['excluded_participant_id']);

        // Participante de otro sorteo.
        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/exclusions", [
                'participant_id' => $foreign->id,
                'excluded_participant_id' => $ana->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['participant_id']);

        // Excluido de otro sorteo.
        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/exclusions", [
                'participant_id' => $ana->id,
                'excluded_participant_id' => $foreign->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['excluded_participant_id']);

        // Duplicada.
        $other = Participant::factory()->for($this->draw)->create();
        DrawExclusion::create([
            'draw_id' => $this->draw->id,
            'participant_id' => $ana->id,
            'excluded_participant_id' => $other->id,
        ]);

        $this->withToken($this->token)
            ->postJson("/api/v1/draws/{$this->draw->id}/exclusions", [
                'participant_id' => $ana->id,
                'excluded_participant_id' => $other->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['participant_id']);
    }

    public function test_exclusions_are_immutable_after_draw(): void
    {
        $drawn = Draw::factory()->drawn()->for($this->user)->create();
        $exclusion = DrawExclusion::factory()->for($drawn)->create([
            'draw_id' => $drawn->id,
        ]);

        $this->withToken($this->token)
            ->deleteJson("/api/v1/draws/{$drawn->id}/exclusions/{$exclusion->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'invalid_draw_state');

        $this->assertDatabaseHas('draw_exclusions', ['id' => $exclusion->id]);
    }

    public function test_deleting_participant_removes_its_exclusions(): void
    {
        $ana = Participant::factory()->for($this->draw)->create();
        $miguel = Participant::factory()->for($this->draw)->create();
        DrawExclusion::create([
            'draw_id' => $this->draw->id,
            'participant_id' => $ana->id,
            'excluded_participant_id' => $miguel->id,
        ]);

        $this->withToken($this->token)
            ->deleteJson("/api/v1/draws/{$this->draw->id}/participants/{$ana->id}")
            ->assertNoContent();

        $this->assertSame(0, DrawExclusion::count());
    }
}
