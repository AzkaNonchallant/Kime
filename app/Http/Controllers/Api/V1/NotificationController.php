<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AppNotificationResource;
use App\Models\AppNotification;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends Controller
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * Daftar notifikasi pengguna. Sumber (tugas, sesi, aktivitas, import)
     * dipindai ulang setiap kali daftar diminta sehingga tidak perlu worker.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'unread' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $request->user();
        $this->notifications->sync($user);

        $notifications = $user->appNotifications()
            ->when($request->boolean('unread'), fn ($query) => $query->whereNull('read_at'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20);

        return AppNotificationResource::collection($notifications);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->notifications->sync($user);

        return response()->json([
            'data' => ['unread' => $user->appNotifications()->whereNull('read_at')->count()],
        ]);
    }

    public function markRead(AppNotification $notification): AppNotificationResource
    {
        $this->authorize('view', $notification);

        $notification->markAsRead();

        return new AppNotificationResource($notification->refresh());
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->notifications->sync($user);

        $updated = $user->appNotifications()->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['data' => ['marked' => $updated]]);
    }

    public function destroy(AppNotification $notification): JsonResponse
    {
        $this->authorize('delete', $notification);

        $notification->delete();

        return response()->json(null, 204);
    }
}
