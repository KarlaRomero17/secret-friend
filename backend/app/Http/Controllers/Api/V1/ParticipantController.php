<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesOwnedDraw;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreParticipantRequest;
use App\Http\Requests\UpdateParticipantRequest;
use App\Http\Resources\ParticipantResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ParticipantController extends Controller
{
    use ResolvesOwnedDraw;

    public function index(int $draw): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw);

        $participants = $draw->participants()->orderBy('id')->get();

        return response()->json([
            'data' => ParticipantResource::collection($participants),
        ]);
    }

    public function store(StoreParticipantRequest $request, int $draw): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw, 'update');
        $this->ensureDrawEditable($draw);

        $participant = $draw->participants()->create($request->validated());

        return response()->json([
            'data' => new ParticipantResource($participant),
        ], 201);
    }

    public function update(UpdateParticipantRequest $request, int $draw, int $participant): JsonResponse
    {
        $draw = $this->resolveOwnedDraw($draw, 'update');
        $this->ensureDrawEditable($draw);

        $participant = $draw->participants()->whereKey($participant)->firstOrFail();
        $participant->update($request->validated());

        return response()->json([
            'data' => new ParticipantResource($participant),
        ]);
    }

    public function destroy(int $draw, int $participant): Response
    {
        $draw = $this->resolveOwnedDraw($draw, 'update');
        $this->ensureDrawEditable($draw);

        $draw->participants()->whereKey($participant)->firstOrFail()->delete();

        return response()->noContent();
    }
}
