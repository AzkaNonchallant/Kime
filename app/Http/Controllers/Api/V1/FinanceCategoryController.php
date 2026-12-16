<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFinanceCategoryRequest;
use App\Http\Requests\UpdateFinanceCategoryRequest;
use App\Http\Resources\FinanceCategoryResource;
use App\Models\FinanceCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FinanceCategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'type' => ['nullable', 'string', 'in:income,expense'],
            'active_only' => ['nullable', 'boolean'],
        ]);

        $categories = FinanceCategory::query()
            ->where(fn ($query) => $query
                ->where('user_id', $request->user()->id)
                ->orWhereNull('user_id'))
            ->withCount('transactions')
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($request->boolean('active_only'), fn ($query) => $query->where('active', true))
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        return FinanceCategoryResource::collection($categories);
    }

    public function store(StoreFinanceCategoryRequest $request): JsonResponse
    {
        $category = $request->user()->financeCategories()->create($request->validated());

        // Nilai default kolom (active) baru terbaca setelah refresh.
        return (new FinanceCategoryResource($category->refresh()))
            ->response()
            ->setStatusCode(201);
    }

    public function show(FinanceCategory $financeCategory): FinanceCategoryResource
    {
        $this->authorize('view', $financeCategory);

        return new FinanceCategoryResource($financeCategory->loadCount('transactions'));
    }

    public function update(UpdateFinanceCategoryRequest $request, FinanceCategory $financeCategory): FinanceCategoryResource
    {
        $this->authorize('update', $financeCategory);

        $financeCategory->update($request->validated());

        return new FinanceCategoryResource($financeCategory->refresh()->loadCount('transactions'));
    }

    public function destroy(FinanceCategory $financeCategory): JsonResponse
    {
        $this->authorize('delete', $financeCategory);

        // Kategori yang sudah dipakai transaksi dinonaktifkan agar histori tetap utuh.
        if ($financeCategory->transactions()->exists()) {
            $financeCategory->update(['active' => false]);

            return response()->json([
                'message' => 'Kategori sudah dipakai transaksi sehingga dinonaktifkan, bukan dihapus.',
            ]);
        }

        $financeCategory->delete();

        return response()->json(null, 204);
    }
}
