<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskCategoryRequest;
use App\Http\Requests\UpdateTaskCategoryRequest;
use App\Http\Resources\TaskCategoryResource;
use App\Models\TaskCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TaskCategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $categories = $request->user()->taskCategories()
            ->withCount('tasks')
            ->orderBy('orders')
            ->orderBy('name')
            ->get();

        return TaskCategoryResource::collection($categories);
    }

    public function store(StoreTaskCategoryRequest $request): JsonResponse
    {
        $category = $request->user()->taskCategories()->create($request->validated());

        return (new TaskCategoryResource($category->refresh()))->response()->setStatusCode(201);
    }

    public function show(TaskCategory $taskCategory): TaskCategoryResource
    {
        $this->authorize('view', $taskCategory);

        return new TaskCategoryResource($taskCategory->loadCount('tasks'));
    }

    public function update(UpdateTaskCategoryRequest $request, TaskCategory $taskCategory): TaskCategoryResource
    {
        $this->authorize('update', $taskCategory);

        $taskCategory->update($request->validated());

        return new TaskCategoryResource($taskCategory->loadCount('tasks'));
    }

    public function destroy(TaskCategory $taskCategory): JsonResponse
    {
        $this->authorize('delete', $taskCategory);

        $taskCategory->delete();

        return response()->json(null, 204);
    }
}
