<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSettingsRequest;
use App\Http\Resources\UserSettingResource;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct(private NotificationService $notifications) {}

    /**
     * Pengaturan notifikasi; baris default dibuat otomatis bila belum ada.
     */
    public function show(Request $request): JsonResponse
    {
        $settings = $this->notifications->settings($request->user());

        // Resource membaca wasRecentlyCreated; baris default yang baru dibuat tetap GET 200.
        $settings->wasRecentlyCreated = false;

        return (new UserSettingResource($settings))->response()->setStatusCode(200);
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        $settings = $this->notifications->settings($request->user());

        $data = $request->validated();

        if (isset($data['daily_summary_time']) && strlen($data['daily_summary_time']) === 5) {
            $data['daily_summary_time'] .= ':00';
        }

        $settings->update($data);

        return (new UserSettingResource($settings->refresh()))->response()->setStatusCode(200);
    }
}
