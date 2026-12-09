<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DrawStatus;
use App\Exceptions\InvalidDrawStateException;
use App\Http\Controllers\Concerns\ResolvesOwnedDraw;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDrawRequest;
use App\Http\Requests\UpdateDrawRequest;
use App\Http\Resources\DrawResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DrawController extends Controller
{
    use ResolvesOwnedDraw;

    public function index(Request $request): JsonResponse
    {
        $draws = $request->user()->draws()
            ->withCount(['participants', 'notifications'])
            ->when(
                $request->filled('status'),
                fn ($query) => $query->where('status', $request->query('status'))
            )
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => DrawResource::collection($draws),
        ]);
    }

    public function store(StoreDrawRequest $request): JsonResponse
    {
        $draw = $request->user()->draws()->create([
            ...$request->validated(),
            'status' => DrawStatus::Draft,
        ]);

        $draw->loadCount(['participants', 'notifications']);

        return response()->json([
            'data' => new DrawResource($draw),
        ], 201);
    }

    public function show(int $draw): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw);
        $draw->loadCount(['participants', 'notifications']);

        return response()->json([
            'data' => new DrawResource($draw),
        ]);
    }

    public function update(UpdateDrawRequest $request, int $draw): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw, 'update');
        $this->ensureDrawEditable($draw);

        $draw->update($request->validated());
        $draw->loadCount(['participants', 'notifications']);

        return response()->json([
            'data' => new DrawResource($draw),
        ]);
    }

    public function destroy(int $draw): Response
    {
        $draw = $this->resolveOwnedDraw($draw, 'delete');

        if (! in_array($draw->status, [DrawStatus::Draft, DrawStatus::Prepared], true)) {
            throw new InvalidDrawStateException(
                'No se puede eliminar un sorteo ya sorteado.'
            );
        }

        $draw->delete();

        return response()->noContent();
    }
}
