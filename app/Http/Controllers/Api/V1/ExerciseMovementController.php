<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExerciseMovementRequest;
use App\Http\Requests\UpdateExerciseMovementRequest;
use App\Http\Resources\ExerciseMovementResource;
use App\Models\ExerciseMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ExerciseMovementController extends Controller
{
    /**
     * Library gerakan: gabungan gerakan bawaan aplikasi dan gerakan custom pengguna.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'body_part' => ['nullable', 'string', 'max:80'],
            'active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $movements = ExerciseMovement::query()
            ->where(fn ($query) => $query
                ->where('user_id', $request->user()->id)
                ->orWhereNull('user_id'))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('name', 'like', "%{$search}%"))
            ->when($filters['body_part'] ?? null, fn ($query, $bodyPart) => $query->where('body_part', $bodyPart))
            ->when(array_key_exists('active', $filters), fn ($query) => $query->where('active', (bool) $filters['active']))
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 50);

        return ExerciseMovementResource::collection($movements);
    }

    public function store(StoreExerciseMovementRequest $request): JsonResponse
    {
        $movement = $request->user()->exerciseMovements()->create($request->validated());

        return (new ExerciseMovementResource($movement->refresh()))
            ->response()
            ->setStatusCode(201);
    }

    public function show(ExerciseMovement $exerciseMovement): ExerciseMovementResource
    {
        $this->authorize('view', $exerciseMovement);

        return new ExerciseMovementResource($exerciseMovement);
    }

    public function update(UpdateExerciseMovementRequest $request, ExerciseMovement $exerciseMovement): ExerciseMovementResource
    {
        $this->authorize('update', $exerciseMovement);

        $exerciseMovement->update($request->validated());

        return new ExerciseMovementResource($exerciseMovement->refresh());
    }

    public function destroy(ExerciseMovement $exerciseMovement): JsonResponse
    {
        $this->authorize('delete', $exerciseMovement);

        // Gerakan yang sudah dipakai program/sesi dinonaktifkan agar histori tetap utuh.
        if ($exerciseMovement->programMovements()->exists() || $exerciseMovement->sessionMovements()->exists()) {
            $exerciseMovement->update(['active' => false]);

            return response()->json([
                'message' => 'Gerakan sudah dipakai program atau sesi sehingga dinonaktifkan, bukan dihapus.',
            ]);
        }

        $exerciseMovement->delete();

        return response()->json(null, 204);
    }
}
