<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

final class ApiError
{
    /**
     * Amplop error yang konsisten untuk seluruh endpoint /api/*.
     */
    public static function response(
        string $code,
        int $status,
        string $message,
        array $extra = [],
    ): JsonResponse {
        return response()->json([
            'code' => $code,
            'message' => $message,
            ...$extra,
        ], $status);
    }
}
