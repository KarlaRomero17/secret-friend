<?php

namespace Database\Seeders;

use App\Models\Draw;
use App\Models\DrawExclusion;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoDrawSeeder extends Seeder
{
    public function run(): void
    {
        $organizer = User::factory()->create([
            'name' => 'Organizadora Demo',
            'email' => 'organizadora@amigo-secreto.local',
        ]);

        $draw = Draw::factory()->prepared()->create([
            'user_id' => $organizer->id,
            'name' => 'Intercambio familiar (demo)',
            'description' => 'Sorteo de demostración generado por el seeder.',
            'event_date' => now()->addDays(18)->toDateString(),
            'budget' => 25.00,
        ]);

        $participants = [
            'Ana Ejemplo' => '+50300000001',
            'Miguel Ejemplo' => '+50300000002',
            'Karla Ejemplo' => '+50300000003',
            'María Ejemplo' => '+50300000004',
        ];

        $byName = [];

        foreach ($participants as $name => $phone) {
            $byName[$name] = Participant::factory()->for($draw)->create([
                'name' => $name,
                'phone' => $phone,
            ]);
        }

        DrawExclusion::create([
            'draw_id' => $draw->id,
            'participant_id' => $byName['Ana Ejemplo']->id,
            'excluded_participant_id' => $byName['Miguel Ejemplo']->id,
        ]);

        DrawExclusion::create([
            'draw_id' => $draw->id,
            'participant_id' => $byName['Karla Ejemplo']->id,
            'excluded_participant_id' => $byName['María Ejemplo']->id,
        ]);
    }
}
