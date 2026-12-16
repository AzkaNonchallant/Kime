<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TransactionImportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmTransactionImportRequest;
use App\Http\Requests\StoreTransactionImportRequest;
use App\Http\Requests\UpdateTransactionImportRequest;
use App\Http\Resources\TransactionImportResource;
use App\Models\TransactionImport;
use App\Models\Wallet;
use App\Services\Finance\LedgerService;
use App\Support\Clock;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Hybrid import (brief §6.7).
 *
 * Import hanya menyimpan data mentah berstatus pending; transaksi sah baru
 * dibuat setelah pengguna mengonfirmasi jenis, dompet, dan kategori.
 */
class TransactionImportController extends Controller
{
    private const SOURCES = ['sms', 'email', 'api', 'manual'];

    public function __construct(private LedgerService $ledger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(TransactionImportStatus::class)],
            'source_type' => ['nullable', Rule::in(self::SOURCES)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $imports = $request->user()->transactionImports()
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['source_type'] ?? null, fn ($query, $source) => $query->where('source_type', $source))
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 20);

        return TransactionImportResource::collection($imports);
    }

    /**
     * Automation boleh mengirim ulang data yang sama: kunci idempotensi
     * mengembalikan import yang sudah ada, bukan membuat duplikat.
     */
    public function store(StoreTransactionImportRequest $request): JsonResponse
    {
        $data = $request->validated();

        if ($existing = $this->findByKey($request, $data['idempotency_key'])) {
            return (new TransactionImportResource($existing))->response();
        }

        try {
            $import = DB::transaction(fn () => $request->user()->transactionImports()->create([
                ...$data,
                'parsed_currency' => isset($data['parsed_currency']) ? strtoupper($data['parsed_currency']) : null,
                'parsed_transaction_at' => Clock::toStorage($data['parsed_transaction_at'] ?? null, $this->zone($request)),
                'imported_at' => now(),
                'status' => TransactionImportStatus::Pending->value,
            ]));
        } catch (UniqueConstraintViolationException $e) {
            // Dua automation bersamaan: yang kalah balapan membaca baris pemenang.
            if ($existing = $this->findByKey($request, $data['idempotency_key'])) {
                return (new TransactionImportResource($existing))->response();
            }

            throw $e;
        }

        return (new TransactionImportResource($import->refresh()))->response()->setStatusCode(201);
    }

    public function show(TransactionImport $transactionImport): TransactionImportResource
    {
        $this->authorize('view', $transactionImport);

        return new TransactionImportResource($transactionImport);
    }

    /**
     * Pengguna boleh memperbaiki hasil parsing sebelum konfirmasi.
     * Import yang sudah menjadi transaksi tidak dapat diubah lagi.
     */
    public function update(UpdateTransactionImportRequest $request, TransactionImport $transactionImport): TransactionImportResource
    {
        $this->authorize('update', $transactionImport);

        if ($transactionImport->status !== TransactionImportStatus::Pending) {
            throw ValidationException::withMessages([
                'transaction_import' => 'Hanya import berstatus pending yang dapat diubah.',
            ]);
        }

        $data = $request->validated();

        if (array_key_exists('parsed_transaction_at', $data)) {
            $data['parsed_transaction_at'] = Clock::toStorage($data['parsed_transaction_at'], $this->zone($request));
        }

        if (isset($data['parsed_currency'])) {
            $data['parsed_currency'] = strtoupper($data['parsed_currency']);
        }

        $transactionImport->update($data);

        return new TransactionImportResource($transactionImport->refresh());
    }

    /**
     * Konfirmasi: buat transaksi + mutasi dompet dalam satu DB transaction,
     * lalu tautkan import ke transaksi tersebut.
     */
    public function confirm(ConfirmTransactionImportRequest $request, TransactionImport $transactionImport): JsonResponse
    {
        $this->authorize('confirm', $transactionImport);

        if ($transactionImport->status !== TransactionImportStatus::Pending) {
            throw ValidationException::withMessages([
                'transaction_import' => 'Hanya import berstatus pending yang dapat dikonfirmasi.',
            ]);
        }

        $data = $request->validated();
        $zone = $this->zone($request);
        $amount = $data['amount'] ?? $transactionImport->parsed_amount;

        if ($amount === null) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal wajib diisi karena hasil parsing tidak menyertakan nominal.',
            ]);
        }

        $wallets = Wallet::query()
            ->whereIn('id', array_filter([$data['wallet_id'], $data['destination_wallet_id'] ?? null]))
            ->pluck('currency', 'id');

        $source = strtoupper($wallets[$data['wallet_id']] ?? 'IDR');
        $currency = strtoupper($transactionImport->parsed_currency ?: $source);

        if ($currency !== $source) {
            throw ValidationException::withMessages([
                'parsed_currency' => 'Mata uang import harus sama dengan mata uang wallet.',
            ]);
        }

        if ($data['type'] === 'transfer' && strtoupper($wallets[$data['destination_wallet_id']] ?? '') !== $source) {
            throw ValidationException::withMessages([
                'destination_wallet_id' => 'Wallet tujuan harus memakai mata uang yang sama.',
            ]);
        }

        $transaction = DB::transaction(function () use ($request, $transactionImport, $data, $amount, $zone, $currency) {
            $transaction = $request->user()->transactions()->create([
                'finance_category_id' => $data['category_id'] ?? null,
                'wallet_id' => $data['wallet_id'],
                'destination_wallet_id' => $data['type'] === 'transfer' ? ($data['destination_wallet_id'] ?? null) : null,
                'transaction_type' => $data['type'],
                'status' => 'confirmed',
                'amount' => Money::format((string) $amount),
                'currency' => $currency,
                'merchant' => $data['merchant'] ?? $transactionImport->parsed_merchant,
                'transaction_at' => Clock::toStorage(
                    $data['occurred_at'] ?? $transactionImport->parsed_transaction_at ?? now(),
                    $zone,
                ),
                'source' => 'import',
                'idempotency_key' => 'import:'.$transactionImport->id,
                'notes' => $data['note'] ?? null,
            ]);

            $this->ledger->apply($transaction);

            $transactionImport->update([
                'transaction_id' => $transaction->id,
                'status' => TransactionImportStatus::Confirmed->value,
            ]);

            return $transaction;
        });

        return response()->json([
            'data' => (new TransactionImportResource($transactionImport->fresh()))->resolve($request),
            'transaction_id' => $transaction->id,
        ], 201);
    }

    /**
     * Menolak import tidak menghapus data mentahnya (audit trail).
     */
    public function reject(TransactionImport $transactionImport): TransactionImportResource
    {
        $this->authorize('update', $transactionImport);

        if ($transactionImport->status !== TransactionImportStatus::Pending) {
            throw ValidationException::withMessages([
                'transaction_import' => 'Hanya import berstatus pending yang dapat ditolak.',
            ]);
        }

        $transactionImport->update(['status' => TransactionImportStatus::Rejected->value]);

        return new TransactionImportResource($transactionImport->refresh());
    }

    public function destroy(TransactionImport $transactionImport): JsonResponse
    {
        $this->authorize('delete', $transactionImport);

        if ($transactionImport->status === TransactionImportStatus::Confirmed) {
            throw ValidationException::withMessages([
                'transaction_import' => 'Import yang sudah menjadi transaksi tidak dapat dihapus.',
            ]);
        }

        $transactionImport->delete();

        return response()->json(null, 204);
    }

    private function findByKey(Request $request, string $key): ?TransactionImport
    {
        return $request->user()->transactionImports()
            ->where('idempotency_key', $key)
            ->first();
    }

    private function zone(Request $request): string
    {
        return $request->user()->time_zone ?: config('app.timezone');
    }
}
