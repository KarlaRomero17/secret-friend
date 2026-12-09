<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\DrawStatus;
use App\Exceptions\InvalidDrawStateException;
use App\Models\Draw;
use Illuminate\Support\Facades\Gate;

trait ResolvesOwnedDraw
{
    /**
     * Resuelve un sorteo del usuario autenticado.
     *
     * Si el sorteo no existe o pertenece a otra persona responde 404,
     * sin revelar su existencia.
     */
    protected function resolveOwnedDraw(int $drawId, string $ability = 'view'): Draw
    {
        $draw = Draw::findOrFail($drawId);

        abort_unless(
            Gate::forUser(auth()->user())->allows($ability, $draw),
            404
        );

        return $draw;
    }

    /**
     * Un sorteo sorteado queda congelado: ya no se editan sus datos,
     * participantes ni exclusiones.
     */
    protected function ensureDrawEditable(Draw $draw): void
    {
        if (! in_array($draw->status, [DrawStatus::Draft, DrawStatus::Prepared], true)) {
            throw new InvalidDrawStateException(
                'Este sorteo ya fue sorteado y no puede modificarse.'
            );
        }
    }
}
