<?php

namespace App\Services;

use App\Enums\DrawStatus;
use App\Enums\NotificationStatus;
use App\Exceptions\InvalidDrawStateException;
use App\Exceptions\NoValidAssignmentException;
use App\Models\Assignment;
use App\Models\Draw;
use App\Models\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SecretSantaDrawService
{
    /** Mínimo de participantes para que el sorteo no sea deducible (aprobado en Fase 0). */
    public const MIN_PARTICIPANTS = 3;

    /**
     * Ejecuta el sorteo de forma idempotente: si ya estaba sorteado,
     * devuelve el sorteo sin generar asignaciones nuevas.
     */
    public function execute(Draw $draw): Draw
    {
        return DB::transaction(function () use ($draw): Draw {
            $locked = $this->lockDraw($draw);

            if ($this->isAlreadyDrawn($locked)) {
                return $locked;
            }

            $this->performDraw($locked);

            return $locked->refresh();
        });
    }

    /**
     * Repite el sorteo solo si aún no se envió ninguna notificación.
     */
    public function redraw(Draw $draw): Draw
    {
        return DB::transaction(function () use ($draw): Draw {
            $locked = $this->lockDraw($draw);

            if (! $this->isAlreadyDrawn($locked)) {
                throw new InvalidDrawStateException(
                    'Este sorteo todavía no ha sido sorteado.'
                );
            }

            $notificationsStarted = $locked->notifications()
                ->where(function ($query): void {
                    $query->whereNotNull('sent_at')
                        ->orWhereIn('status', [
                            NotificationStatus::Sent->value,
                            NotificationStatus::Delivered->value,
                            NotificationStatus::Read->value,
                            NotificationStatus::Simulated->value,
                        ]);
                })
                ->exists();

            if ($notificationsStarted) {
                throw new InvalidDrawStateException(
                    'No se puede repetir el sorteo porque ya se enviaron notificaciones.'
                );
            }

            $locked->notifications()->delete();
            $locked->assignments()->delete();

            $locked->status = DrawStatus::Prepared;
            $locked->drawn_at = null;
            $locked->save();

            $this->performDraw($locked);

            return $locked->refresh();
        });
    }

    /**
     * Busca un emparejamiento perfecto dador→receptor respetando las
     * exclusiones, con orden aleatorio. Devuelve giverId => receiverId
     * o null si no existe combinación válida.
     *
     * Usa el algoritmo de caminos aumentantes (Kuhn) sobre el grafo
     * bipartito: decide correctamente la existencia en tiempo
     * polinomial, a diferencia de barajar y reintentar.
     *
     * @param  array<int, int>  $participantIds
     * @param  array<int, array<int, int>>  $exclusionsByGiver  giverId => [receiverId, ...]
     * @return array<int, int>|null
     */
    public function findMatching(array $participantIds, array $exclusionsByGiver): ?array
    {
        $participantIds = array_values(array_unique(array_map('intval', $participantIds)));

        $adjacency = [];

        foreach ($participantIds as $giverId) {
            $excluded = array_flip(array_map(
                'intval',
                $exclusionsByGiver[$giverId] ?? []
            ));

            $candidates = array_values(array_filter(
                $participantIds,
                fn (int $receiverId): bool => $receiverId !== $giverId && ! isset($excluded[$receiverId])
            ));

            shuffle($candidates);
            $adjacency[$giverId] = $candidates;
        }

        /** @var array<int, int> $receiverToGiver */
        $receiverToGiver = [];

        $tryAssign = function (int $giverId, array $visitedReceivers) use (&$tryAssign, $adjacency, &$receiverToGiver): bool {
            foreach ($adjacency[$giverId] as $receiverId) {
                if (isset($visitedReceivers[$receiverId])) {
                    continue;
                }

                $visitedReceivers[$receiverId] = true;

                if (! isset($receiverToGiver[$receiverId])
                    || $tryAssign($receiverToGiver[$receiverId], $visitedReceivers)) {
                    $receiverToGiver[$receiverId] = $giverId;

                    return true;
                }
            }

            return false;
        };

        $giverOrder = $participantIds;
        shuffle($giverOrder);

        foreach ($giverOrder as $giverId) {
            if (! $tryAssign($giverId, [])) {
                return null;
            }
        }

        $matching = [];

        foreach ($receiverToGiver as $receiverId => $giverId) {
            $matching[$giverId] = $receiverId;
        }

        ksort($matching);

        return $matching;
    }

    private function lockDraw(Draw $draw): Draw
    {
        // El lock serializa peticiones concurrentes del mismo sorteo:
        // la segunda espera y luego ve el estado ya sorteado.
        return Draw::whereKey($draw->getKey())->lockForUpdate()->firstOrFail();
    }

    private function isAlreadyDrawn(Draw $draw): bool
    {
        return $draw->drawn_at !== null || in_array(
            $draw->status,
            [DrawStatus::Drawn, DrawStatus::Notifying, DrawStatus::Finished],
            true
        );
    }

    private function performDraw(Draw $draw): void
    {
        if (! in_array($draw->status, [DrawStatus::Draft, DrawStatus::Prepared], true)) {
            throw new InvalidDrawStateException(
                'Este sorteo ya fue sorteado y no puede modificarse.'
            );
        }

        $participantIds = $draw->participants()
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if (count($participantIds) < self::MIN_PARTICIPANTS) {
            throw new InvalidDrawStateException(
                'Un sorteo necesita al menos '.self::MIN_PARTICIPANTS.' participantes.'
            );
        }

        $exclusionsByGiver = $draw->exclusions()->get()
            ->groupBy('participant_id')
            ->map(fn (Collection $rows): array => $rows
                ->pluck('excluded_participant_id')
                ->map(fn ($id): int => (int) $id)
                ->all())
            ->all();

        $matching = $this->findMatching($participantIds, $exclusionsByGiver);

        if ($matching === null) {
            throw new NoValidAssignmentException;
        }

        foreach ($matching as $giverId => $receiverId) {
            $assignment = Assignment::create([
                'draw_id' => $draw->id,
                'giver_participant_id' => $giverId,
                'receiver_participant_id' => $receiverId,
                'reveal_token' => Str::random(64),
            ]);

            Notification::create([
                'draw_id' => $draw->id,
                'participant_id' => $giverId,
                'assignment_id' => $assignment->id,
                'status' => NotificationStatus::Pending,
            ]);
        }

        $draw->status = DrawStatus::Drawn;
        $draw->drawn_at = now();
        $draw->save();
    }
}
