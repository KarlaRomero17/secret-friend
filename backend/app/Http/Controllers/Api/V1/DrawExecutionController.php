<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesOwnedDraw;
use App\Http\Controllers\Controller;
use App\Http\Resources\DrawResource;
use App\Services\SecretSantaDrawService;
use Illuminate\Http\JsonResponse;

class DrawExecutionController extends Controller
{
    use ResolvesOwnedDraw;

    public function __construct(private readonly SecretSantaDrawService $drawService) {}

    /**
     * Ejecuta el sorteo sin devolver jamás las asignaciones.
     * Repetir la llamada es idempotente.
     */
    public function execute(int $draw): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw, 'update');

        $draw = $this->drawService->execute($draw);
        $draw->loadCount(['participants', 'notifications']);

        return response()->json([
            'data' => new DrawResource($draw),
        ]);
    }

    public function redraw(int $draw): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw, 'update');

        $draw = $this->drawService->redraw($draw);
        $draw->loadCount(['participants', 'notifications']);

        return response()->json([
            'data' => new DrawResource($draw),
        ]);
    }
}
