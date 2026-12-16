<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Services\Finance\LedgerService;
use App\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    private const TYPES = ['income', 'expense', 'transfer'];

    public function __construct(private LedgerService $ledger) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(self::TYPES)],
            'wallet_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $zone = $this->zone($request);

        $transactions = $request->user()->transactions()
            ->with('category')
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('transaction_type', $type))
            ->when($filters['wallet_id'] ?? null, fn ($query, $wallet) => $query->where(fn ($q) => $q
                ->where('wallet_id', $wallet)
                ->orWhere('destination_wallet_id', $wallet)))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query
                ->where('transaction_at', '>=', $this->local($from, $zone)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query
                ->where('transaction_at', '<=', $this->local($to, $zone)->endOfDay()))
            ->orderByDesc('transaction_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20)
            ->through(fn (Transaction $transaction) => $this->present($transaction, $zone));

        return response()->json($transactions);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $key = $data['idempotency_key'] ?? $request->header('Idempotency-Key');

        if ($key && ($existing = $this->findByIdempotencyKey($request, $key))) {
            return response()->json($this->present($existing, $this->zone($request)));
        }

        try {
            $zone = $this->zone($request);

            $transaction = DB::transaction(function () use ($request, $data, $key, $zone) {
                $transaction = $request->user()->transactions()->create([
                    ...$this->columns($data, $zone),
                    'idempotency_key' => $key,
                    'status' => 'confirmed',
                ]);

                $this->ledger->apply($transaction);

                return $transaction;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Dua request bersamaan membawa kunci yang sama: kembalikan yang sudah tersimpan.
            if ($key && ($existing = $this->findByIdempotencyKey($request, $key))) {
                return response()->json($this->present($existing, $this->zone($request)));
            }

            throw $e;
        }

        return response()->json($this->present($transaction->load('category'), $this->zone($request)), 201);
    }

    private function findByIdempotencyKey(Request $request, string $key): ?Transaction
    {
        return $request->user()
            ->transactions()
            ->with('category')
            ->where('idempotency_key', $key)
            ->first();
    }

    public function show(Request $request, Transaction $transaction): JsonResponse
    {
        $this->authorize('view', $transaction);

        return response()->json($this->present($transaction->load('category'), $this->zone($request)));
    }

    /**
     * Koreksi transaksi: saldo dipulihkan lalu dihitung ulang dari data baru.
     * Penghapusan transaksi terkonfirmasi tidak diizinkan, gunakan reverse.
     */
    public function update(Request $request, Transaction $transaction): JsonResponse
    {
        $this->authorize('update', $transaction);

        $data = $this->validated($request, $transaction);
        $zone = $this->zone($request);

        DB::transaction(function () use ($transaction, $data, $zone) {
            $this->ledger->revert($transaction);
            $transaction->update($this->columns($data, $zone));
            $this->ledger->apply($transaction);
        });

        return response()->json($this->present($transaction->fresh('category'), $zone));
    }

    public function destroy(Request $request, Transaction $transaction): JsonResponse
    {
        $this->authorize('delete', $transaction);

        if ($transaction->status === 'confirmed') {
            throw ValidationException::withMessages([
                'transaction' => 'Transaksi terkonfirmasi tidak dapat dihapus. Gunakan endpoint reverse.',
            ]);
        }

        $transaction->delete();

        return response()->json(null, 204);
    }

    /**
     * Buat transaksi kompensasi dan tandai transaksi asal sebagai reversed.
     */
    public function reverse(Request $request, Transaction $transaction): JsonResponse
    {
        $this->authorize('update', $transaction);

        if ($transaction->status === 'reversed') {
            throw ValidationException::withMessages([
                'transaction' => 'Transaksi sudah pernah di-reverse.',
            ]);
        }

        $reversal = DB::transaction(function () use ($transaction, $request) {
            $type = match ($transaction->transaction_type) {
                TransactionType::Income => TransactionType::Expense,
                TransactionType::Expense => TransactionType::Income,
                TransactionType::Transfer => TransactionType::Transfer,
            };

            $reversal = $request->user()->transactions()->create([
                'finance_category_id' => $transaction->finance_category_id,
                'wallet_id' => $type === TransactionType::Transfer
                    ? $transaction->destination_wallet_id
                    : $transaction->wallet_id,
                'destination_wallet_id' => $type === TransactionType::Transfer
                    ? $transaction->wallet_id
                    : null,
                'transaction_type' => $type,
                'status' => 'confirmed',
                'amount' => $transaction->amount,
                'currency' => $transaction->currency,
                'merchant' => $transaction->merchant,
                'transaction_at' => now(),
                'source' => 'reversal',
                'notes' => 'Reversal untuk transaksi #'.$transaction->id,
            ]);

            $this->ledger->apply($reversal);

            $transaction->update(['status' => 'reversed']);

            return $reversal;
        });

        return response()->json($this->present($reversal->load('category'), $this->zone($request)), 201);
    }

    private function validated(Request $request, ?Transaction $transaction = null): array
    {
        $user = $request->user();

        if ($transaction) {
            $request->merge(collect($this->current($transaction))
                ->reject(fn ($value, string $key) => array_key_exists($key, $request->all()))
                ->all());
        }

        $data = $request->validate([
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
            'amount' => ['required', 'decimal:0,2', 'gt:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'merchant' => ['nullable', 'string', 'max:180'],
            'occurred_at' => ['required', 'date'],
            'note' => ['nullable', 'string'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $wallets = Wallet::query()
            ->whereIn('id', array_filter([$data['wallet_id'], $data['destination_wallet_id'] ?? null]))
            ->pluck('currency', 'id');

        $source = strtoupper($wallets[$data['wallet_id']]);
        $currency = strtoupper($data['currency'] ?? $source);

        if ($currency !== $source) {
            throw ValidationException::withMessages([
                'currency' => 'Mata uang transaksi harus sama dengan mata uang wallet.',
            ]);
        }

        if ($data['type'] === 'transfer'
            && strtoupper($wallets[$data['destination_wallet_id']]) !== $source) {
            throw ValidationException::withMessages([
                'destination_wallet_id' => 'Wallet tujuan harus memakai mata uang yang sama.',
            ]);
        }

        $data['currency'] = $currency;

        return $data;
    }

    private function current(Transaction $transaction): array
    {
        return [
            'type' => $transaction->transaction_type?->value,
            'category_id' => $transaction->finance_category_id,
            'wallet_id' => $transaction->wallet_id,
            'destination_wallet_id' => $transaction->destination_wallet_id,
            'amount' => (string) $transaction->amount,
            'currency' => $transaction->currency,
            'merchant' => $transaction->merchant,
            'occurred_at' => $transaction->transaction_at->toIso8601String(),
            'note' => $transaction->notes,
        ];
    }

    private function columns(array $data, string $zone): array
    {
        return [
            'finance_category_id' => $data['category_id'] ?? null,
            'wallet_id' => $data['wallet_id'],
            'destination_wallet_id' => $data['type'] === 'transfer' ? ($data['destination_wallet_id'] ?? null) : null,
            'transaction_type' => $data['type'],
            'amount' => $data['amount'],
            'currency' => $data['currency'],
            'merchant' => $data['merchant'] ?? null,
            'transaction_at' => Clock::toStorage($data['occurred_at'], $zone),
            'notes' => $data['note'] ?? null,
        ];
    }

    private function zone(Request $request): string
    {
        return $request->user()->time_zone ?: config('app.timezone');
    }

    private function local(string $date, string $zone): CarbonImmutable
    {
        return CarbonImmutable::parse($date, $zone)->setTimezone(config('app.timezone'));
    }

    private function present(Transaction $transaction, string $zone): array
    {
        return [
            'id' => $transaction->id,
            'type' => $transaction->transaction_type?->value,
            'category_id' => $transaction->finance_category_id,
            'category' => $transaction->category?->name,
            'wallet_id' => $transaction->wallet_id,
            'destination_wallet_id' => $transaction->destination_wallet_id,
            'amount' => (string) $transaction->amount,
            'currency' => $transaction->currency,
            'merchant' => $transaction->merchant,
            'status' => $transaction->status,
            'source' => $transaction->source,
            'occurred_at' => $transaction->transaction_at?->setTimezone($zone)->toIso8601String(),
            'note' => $transaction->notes,
        ];
    }
}
