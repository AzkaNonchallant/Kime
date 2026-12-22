<?php

use App\Support\ApiError;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (): ?string => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->renderable(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiError::response(
                'validation_error',
                $e->status,
                'Data yang dikirim tidak valid.',
                ['errors' => $e->errors()],
            );
        });

        $exceptions->renderable(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiError::response('unauthenticated', 401, 'Sesi tidak valid atau sudah berakhir.');
        });

        $exceptions->renderable(function (NotFoundHttpException|ModelNotFoundException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiError::response('not_found', 404, 'Data tidak ditemukan.');
        });

        $exceptions->renderable(function (AccessDeniedHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiError::response('forbidden', 403, 'Anda tidak berhak mengakses data ini.');
        });

        $exceptions->renderable(function (ConflictHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiError::response('conflict', 409, $e->getMessage() ?: 'Terjadi konflik data.');
        });

        $exceptions->renderable(function (TooManyRequestsHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiError::response('too_many_requests', 429, 'Terlalu banyak permintaan. Coba lagi nanti.');
        });

        $exceptions->renderable(function (MethodNotAllowedHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiError::response(
                'method_not_allowed',
                405,
                'Metode HTTP tidak didukung untuk endpoint ini.',
            );
        });

        // Sisa HttpException (yang tidak ditangani di atas) tetap memakai amplop error.
        $exceptions->renderable(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e->getStatusCode();

            return ApiError::response(
                match ($status) {
                    401 => 'unauthenticated',
                    403 => 'forbidden',
                    404 => 'not_found',
                    409 => 'conflict',
                    429 => 'too_many_requests',
                    default => 'http_error',
                },
                $status,
                match (true) {
                    $status === 401 => 'Sesi tidak valid atau sudah berakhir.',
                    $status === 403 => 'Anda tidak berhak mengakses data ini.',
                    $status === 404 => 'Data tidak ditemukan.',
                    $status === 429 => 'Terlalu banyak permintaan. Coba lagi nanti.',
                    $status >= 500 => 'Terjadi kesalahan pada server.',
                    default => 'Permintaan tidak dapat diproses.',
                },
            );
        });

        // Jaring pengaman terakhir: jangan pernah bocorkan stack trace atau pesan internal ke klien.
        $exceptions->renderable(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') || $e instanceof HttpExceptionInterface) {
                return null;
            }

            report($e);

            return ApiError::response(
                'server_error',
                500,
                'Terjadi kesalahan pada server.',
            );
        });
    })->create();
