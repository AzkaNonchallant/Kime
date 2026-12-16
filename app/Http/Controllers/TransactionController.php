<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    private const TYPES = ['pemasukan', 'pengeluaran', 'transfer'];

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(self::TYPES)],
            'wallet_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $transactions = $request->user()->transactions()
            ->with('category')
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('transaction_type', $type))
            ->when($filters['wallet_id'] ?? null, fn ($query, $wallet) => $query->where(fn ($q) => $q
                ->where('wallet_id', $wallet)
                ->orWhere('destination_wallet_id', $wallet)))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('transaction_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('transaction_at', '<=', $to))
            ->orderByDesc('transaction_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20)
            ->through(fn (Transaction $transaction) => $this->present($transaction));

        return response()->json($transactions);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $transaction = DB::transaction(function () use ($request, $data) {
            $transaction = $request->user()->transactions()->create($this->columns($data));

            $this->apply($transaction);

            return $transaction;
        });

        return response()->json($this->present($transaction->load('category')), 201);
    }

    public function show(Request $request, Transaction $transaction): JsonResponse
    {
        $this->ensureOwner($request, $transaction);

        return response()->json($this->present($transaction->load('category')));
    }

    public function update(Request $request, Transaction $transaction): JsonResponse
    {
        $this->ensureOwner($request, $transaction);

        $data = $this->validated($request);

        DB::transaction(function () use ($transaction, $data) {
            $this->revert($transaction);
            $transaction->update($this->columns($data));
            $this->apply($transaction);
        });

        return response()->json($this->present($transaction->fresh('category')));
    }

    public function destroy(Request $request, Transaction $transaction): JsonResponse
    {
        $this->ensureOwner($request, $transaction);

        DB::transaction(function () use ($transaction) {
            $this->revert($transaction);
            $transaction->delete();
        });

        return response()->json(null, 204);
    }

    private function validated(Request $request): array
    {
        $user = $request->user();

        return $request->validate([
            'type' => ['required', Rule::in(self::TYPES)],
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('finance_categories', 'id')->where(
                    fn ($query) => $query->where('user_id', $user->id)->orWhereNull('user_id')
                ),
            ],
            'wallet_id' => [
                'required',
                'integer',
                Rule::exists('wallet', 'id')->where('user_id', $user->id),
            ],
            'destination_wallet_id' => [
                'nullable',
                'required_if:type,transfer',
                'integer',
                'different:wallet_id',
                Rule::exists('wallet', 'id')->where('user_id', $user->id),
            ],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'merchant' => ['nullable', 'string', 'max:180'],
            'occurred_at' => ['required', 'date'],
            'note' => ['nullable', 'string'],
        ]);
    }

    private function columns(array $data): array
    {
        return [
            'finance_category_id' => $data['category_id'] ?? null,
            'wallet_id' => $data['wallet_id'],
            'destination_wallet_id' => $data['type'] === 'transfer' ? ($data['destination_wallet_id'] ?? null) : null,
            'transaction_type' => $data['type'],
            'amount' => $data['amount'],
            'currency' => strtoupper($data['currency'] ?? 'IDR'),
            'merchant' => $data['merchant'] ?? null,
            'transaction_at' => $data['occurred_at'],
            'notes' => $data['note'] ?? null,
        ];
    }

    /**
     * Catat mutasi wallet dan sesuaikan saldo sesuai jenis transaksi.
     */
    private function apply(Transaction $transaction): void
    {
        $amount = (float) $transaction->amount;

        $legs = match ($transaction->transaction_type) {
            'pemasukan' => [[$transaction->wallet_id, 'masuk', $amount]],
            'pengeluaran' => [[$transaction->wallet_id, 'keluar', $amount]],
            'transfer' => [
                [$transaction->wallet_id, 'keluar', $amount],
                [$transaction->destination_wallet_id, 'masuk', $amount],
            ],
        };

        foreach ($legs as [$walletId, $direction, $amount]) {
            $wallet = Wallet::lockForUpdate()->findOrFail($walletId);
            $delta = $direction === 'masuk' ? $amount : -$amount;

            $wallet->update(['current_balance' => (float) $wallet->current_balance + $delta]);
            $wallet->refresh();

            $transaction->mutations()->create([
                'wallet_id' => $walletId,
                'direction' => $direction,
                'amount' => $amount,
                'balance_after' => $wallet->current_balance,
            ]);
        }
    }

    /**
     * Batalkan efek transaksi ke saldo wallet lalu hapus mutasinya.
     */
    private function revert(Transaction $transaction): void
    {
        foreach ($transaction->mutations()->get() as $mutation) {
            $wallet = Wallet::lockForUpdate()->findOrFail($mutation->wallet_id);
            $delta = $mutation->direction === 'masuk' ? -(float) $mutation->amount : (float) $mutation->amount;

            $wallet->update(['current_balance' => (float) $wallet->current_balance + $delta]);
        }

        $transaction->mutations()->delete();
    }

    private function ensureOwner(Request $request, Transaction $transaction): void
    {
        if ($transaction->user_id !== $request->user()->id) {
            throw ValidationException::withMessages(['transaction' => 'Transaksi tidak ditemukan.']);
        }
    }

    private function present(Transaction $transaction): array
    {
        return [
            'id' => $transaction->id,
            'type' => $transaction->transaction_type,
            'category_id' => $transaction->finance_category_id,
            'category' => $transaction->category?->name,
            'wallet_id' => $transaction->wallet_id,
            'destination_wallet_id' => $transaction->destination_wallet_id,
            'amount' => (string) $transaction->amount,
            'currency' => $transaction->currency,
            'merchant' => $transaction->merchant,
            'occurred_at' => $transaction->transaction_at?->toIso8601String(),
            'note' => $transaction->notes,
        ];
    }
}
