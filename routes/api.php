<?php

use App\Http\Controllers\Api\V1\ActivityController;
use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\CalendarController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\ExerciseMovementController;
use App\Http\Controllers\Api\V1\ExerciseProgramController;
use App\Http\Controllers\Api\V1\FinanceCategoryController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\QuickCaptureController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\TaskCategoryController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\TrainingSessionController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\TransactionImportController;
use App\Http\Controllers\Api\V1\WalletController;
use App\Http\Controllers\Api\V1\WalletMutationController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');
    Route::post('/social', [AuthController::class, 'social'])->middleware('throttle:6,1');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:3,1');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1');
    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['throttle:6,1', 'signed'])
        ->name('verification.verify');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);
    Route::post('/auth/email/resend', [AuthController::class, 'resendVerification']);

    Route::get('/profile', [ProfileController::class, 'show']);
    Route::patch('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/password', [ProfileController::class, 'changePassword']);
    Route::delete('/profile', [ProfileController::class, 'destroy']);

    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/analytics', [AnalyticsController::class, 'index']);
    Route::get('/calendar/events', [CalendarController::class, 'index']);
    Route::get('/calendar/summary', [CalendarController::class, 'summary']);

    Route::get('/settings', [SettingsController::class, 'show']);
    Route::patch('/settings', [SettingsController::class, 'update']);

    Route::post('/quick/todo', [QuickCaptureController::class, 'todo']);
    Route::post('/quick/finance', [QuickCaptureController::class, 'finance']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy']);

    Route::apiResource('tasks', TaskController::class)->whereNumber('task');
    Route::post('/tasks/{task}/complete', [TaskController::class, 'complete'])->whereNumber('task');

    Route::apiResource('task-categories', TaskCategoryController::class)
        ->parameters(['task-categories' => 'taskCategory'])
        ->whereNumber('taskCategory');

    Route::apiResource('activities', ActivityController::class)->whereNumber('activity');
    Route::get('/activities/{activity}/logs', [ActivityLogController::class, 'index'])->whereNumber('activity');
    Route::post('/activities/{activity}/logs', [ActivityLogController::class, 'store'])->whereNumber('activity');
    Route::get('/activities/{activity}/logs/summary', [ActivityLogController::class, 'summary'])->whereNumber('activity');
    Route::patch('/activities/{activity}/logs/{log}', [ActivityLogController::class, 'update'])
        ->whereNumber('activity')->whereNumber('log');
    Route::delete('/activities/{activity}/logs/{log}', [ActivityLogController::class, 'destroy'])
        ->whereNumber('activity')->whereNumber('log');

    Route::apiResource('wallets', WalletController::class)->whereNumber('wallet');
    Route::get('/wallets/{wallet}/mutations', [WalletMutationController::class, 'index'])->whereNumber('wallet');
    Route::get('/wallets/{wallet}/reconcile', [WalletMutationController::class, 'reconcile'])->whereNumber('wallet');

    Route::apiResource('exercises', ExerciseMovementController::class)
        ->parameters(['exercises' => 'exerciseMovement'])
        ->whereNumber('exerciseMovement');

    Route::apiResource('workout-plans', ExerciseProgramController::class)
        ->parameters(['workout-plans' => 'workoutPlan'])
        ->whereNumber('workoutPlan');

    Route::apiResource('workout-sessions', TrainingSessionController::class)
        ->parameters(['workout-sessions' => 'workoutSession'])
        ->whereNumber('workoutSession');

    Route::apiResource('finance-categories', FinanceCategoryController::class)
        ->whereNumber('finance_category');

    Route::apiResource('transactions', TransactionController::class)->whereNumber('transaction');
    Route::post('/transactions/{transaction}/reverse', [TransactionController::class, 'reverse'])
        ->whereNumber('transaction');

    Route::apiResource('transaction-imports', TransactionImportController::class)
        ->parameters(['transaction-imports' => 'transactionImport'])
        ->whereNumber('transactionImport');
    Route::post('/transaction-imports/{transactionImport}/confirm', [TransactionImportController::class, 'confirm'])
        ->whereNumber('transactionImport');
    Route::post('/transaction-imports/{transactionImport}/reject', [TransactionImportController::class, 'reject'])
        ->whereNumber('transactionImport');
});
