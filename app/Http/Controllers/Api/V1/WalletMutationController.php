<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\WalletMutationResource;
use App\Models\Wallet;
use App\Services\Finance\LedgerService;
use App\Support\Clock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WalletMutationController extends Controller
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * Buku mutasi satu dompet: sumber rekonsiliasi saldo.
     */
    public function index(Request $request, Wallet $wallet): AnonymousResourceCollection
    {
        $this->authorize('view', $wallet);

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $zone = Clock::zone($request->user()->time_zone);

        $mutations = $wallet->mutations()
            ->with('transaction')
            ->when($filters['from'] ?? null, fn ($query, $from) => $query
                ->where('created_at', '>=', Clock::dayRange($from, $zone)[0]))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query
                ->where('created_at', '<=', Clock::dayRange($to, $zone)[1]))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 50);

        return WalletMutationResource::collection($mutations);
    }

    /**
     * Rekonsiliasi: saldo awal + mutasi masuk - mutasi keluar harus sama dengan saldo tersimpan.
     */
    public function reconcile(Wallet $wallet): JsonResponse
    {
        $this->authorize('view', $wallet);

        return response()->json(['data' => $this->ledger->reconcile($wallet)]);
    }
}
