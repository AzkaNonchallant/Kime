<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuickFinanceRequest;
use App\Http\Requests\QuickTodoRequest;
use App\Http\Resources\TaskResource;
use App\Models\Wallet;
use App\Services\Finance\TransactionService;
use App\Support\Clock;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Quick Capture (brief §6.9).
 *
 * Endpoint ringkas untuk iOS Shortcut/Back Tap: payload minimal, tanpa
 * mengubah aturan validasi modul asalnya.
 */
class QuickCaptureController extends Controller
{
    public function __construct(private TransactionService $transactions) {}

    public function todo(QuickTodoRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $task = $user->tasks()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'priority' => $data['priority'] ?? 'normal',
            'due_at' => Clock::toStorage($data['due_at'] ?? null, $user->time_zone),
        ]);

        return (new TaskResource($task->refresh()->load(['category', 'recurrence.days'])))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Quick finance: bila hanya ada satu dompet aktif, dompet tidak perlu dikirim.
     * Transfer tetap wajib menentukan dompet tujuan.
     */
    public function finance(QuickFinanceRequest $request): JsonResponse
    {
        $user = $request->user();
        $zone = Clock::zone($user->time_zone);
        $data = $request->validated();

        $wallet = $this->resolveWallet($request, $data);
        $wallets = Wallet::query()
            ->whereIn('id', array_filter([$wallet->id, $data['destination_wallet_id'] ?? null]))
            ->pluck('currency', 'id');

        if ($data['type'] === 'transfer'
            && strtoupper($wallets[$data['destination_wallet_id']] ?? '') !== strtoupper($wallet->currency)) {
            throw ValidationException::withMessages([
                'destination_wallet_id' => 'Wallet tujuan harus memakai mata uang yang sama.',
            ]);
        }

        $transaction = $this->transactions->record($user, [
            'finance_category_id' => $data['category_id'] ?? null,
            'wallet_id' => $wallet->id,
            'destination_wallet_id' => $data['type'] === 'transfer' ? ($data['destination_wallet_id'] ?? null) : null,
            'transaction_type' => $data['type'],
            'amount' => Money::format($data['amount']),
            'currency' => strtoupper($wallet->currency),
            'merchant' => null,
            'transaction_at' => Clock::toStorage($data['occurred_at'] ?? 'now', $zone),
            'source' => 'quick_capture',
            'notes' => $data['note'] ?? null,
        ], $data['idempotency_key'] ?? $request->header('Idempotency-Key'));

        $existing = ! $transaction->wasRecentlyCreated;

        return response()->json([
            'data' => [
                'id' => $transaction->id,
                'type' => $transaction->transaction_type?->value,
                'wallet_id' => $transaction->wallet_id,
                'destination_wallet_id' => $transaction->destination_wallet_id,
                'amount' => (string) $transaction->amount,
                'currency' => $transaction->currency,
                'occurred_at' => $transaction->transaction_at?->setTimezone($zone)->toIso8601String(),
                'note' => $transaction->notes,
            ],
        ], $existing ? 200 : 201);
    }

    private function resolveWallet(QuickFinanceRequest $request, array $data): Wallet
    {
        if (! empty($data['wallet_id'])) {
            return Wallet::findOrFail($data['wallet_id']);
        }

        // Hanya satu dompet aktif: tidak perlu memaksa Shortcut memilih dompet.
        $wallets = $request->user()->wallets()->where('active', true)->get();

        if ($wallets->count() !== 1) {
            throw ValidationException::withMessages([
                'wallet_id' => 'Pilih dompet terlebih dahulu karena dompet aktif tidak tunggal.',
            ]);
        }

        return $wallets->first();
    }
}
