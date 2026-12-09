<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesOwnedDraw;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExclusionRequest;
use App\Http\Resources\DrawExclusionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class DrawExclusionController extends Controller
{
    use ResolvesOwnedDraw;

    public function index(int $draw): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw);

        $exclusions = $draw->exclusions()
            ->with(['participant', 'excludedParticipant'])
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => DrawExclusionResource::collection($exclusions),
        ]);
    }

    public function store(StoreExclusionRequest $request, int $draw): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw, 'update');
        $this->ensureDrawEditable($draw);

        $exclusion = $draw->exclusions()->create($request->validated());
        $exclusion->load(['participant', 'excludedParticipant']);

        return response()->json([
            'data' => new DrawExclusionResource($exclusion),
        ], 201);
    }

    public function destroy(int $draw, int $exclusion): Response
    {
        $draw = $this->resolveOwnedDraw($draw, 'update');
        $this->ensureDrawEditable($draw);

        $draw->exclusions()->whereKey($exclusion)->firstOrFail()->delete();

        return response()->noContent();
    }
}
