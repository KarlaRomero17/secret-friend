<?php

namespace Tests\Unit;

use App\Services\SecretSantaDrawService;
use PHPUnit\Framework\TestCase;

class SecretSantaDrawServiceTest extends TestCase
{
    private SecretSantaDrawService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SecretSantaDrawService;
    }

    public function test_finds_a_derangement_without_exclusions(): void
    {
        $matching = $this->service->findMatching([1, 2, 3], []);

        $this->assertNotNull($matching);
        $this->assertSame([1, 2, 3], array_keys($matching));
        $this->assertEqualsCanonicalizing([1, 2, 3], array_values($matching));

        foreach ($matching as $giverId => $receiverId) {
            $this->assertNotSame($giverId, $receiverId);
        }
    }

    public function test_respects_exclusions(): void
    {
        // Cadena de exclusiones: solo cabe 1→3, 3→2, 2→1.
        $matching = $this->service->findMatching([1, 2, 3], [
            1 => [2],
            2 => [3],
            3 => [1],
        ]);

        $this->assertSame([1 => 3, 2 => 1, 3 => 2], $matching);
    }

    public function test_returns_null_when_a_giver_has_no_candidates(): void
    {
        $matching = $this->service->findMatching([1, 2, 3], [
            1 => [2, 3],
        ]);

        $this->assertNull($matching);
    }

    public function test_returns_null_when_no_perfect_matching_exists(): void
    {
        // 1, 2 y 3 comparten solo dos receptores posibles (1 y 2): sin emparejamiento completo.
        $matching = $this->service->findMatching([1, 2, 3, 4], [
            1 => [3, 4],
            2 => [3, 4],
            3 => [1, 4],
        ]);

        $this->assertNull($matching);
    }

    public function test_matching_is_randomized_and_always_valid(): void
    {
        $outcomes = [];

        for ($i = 0; $i < 30; $i++) {
            $matching = $this->service->findMatching([1, 2, 3, 4, 5, 6], [
                1 => [2],
                4 => [1],
            ]);

            $this->assertNotNull($matching);
            $this->assertEqualsCanonicalizing([1, 2, 3, 4, 5, 6], array_keys($matching));
            $this->assertEqualsCanonicalizing([1, 2, 3, 4, 5, 6], array_values($matching));
            $this->assertNotSame(2, $matching[1]);
            $this->assertNotSame(1, $matching[4]);

            foreach ($matching as $giverId => $receiverId) {
                $this->assertNotSame($giverId, $receiverId);
            }

            $outcomes[] = json_encode($matching);
        }

        $this->assertGreaterThanOrEqual(3, count(array_unique($outcomes)));
    }
}
