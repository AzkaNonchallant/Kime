<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWalletRequest;
use App\Http\Requests\UpdateWalletRequest;
use App\Http\Resources\WalletResource;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WalletController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $wallets = $request->user()->wallets()
            ->when($request->boolean('active_only', false), fn ($query) => $query->where('active', true))
            ->orderBy('name')
            ->get();

        return WalletResource::collection($wallets);
    }

    public function store(StoreWalletRequest $request): JsonResponse
    {
        $data = $request->validated();

        $wallet = $request->user()->wallets()->create([
            'name' => $data['name'],
            'type' => $data['type'],
            'currency' => strtoupper($data['currency'] ?? 'IDR'),
            'beginning_balance' => $data['beginning_balance'] ?? 0,
            'current_balance' => $data['beginning_balance'] ?? 0,
            'active' => $data['active'] ?? true,
        ]);

        return (new WalletResource($wallet))->response()->setStatusCode(201);
    }

    public function show(Wallet $wallet): WalletResource
    {
        $this->authorize('view', $wallet);

        return new WalletResource($wallet);
    }

    public function update(UpdateWalletRequest $request, Wallet $wallet): WalletResource
    {
        $this->authorize('update', $wallet);

        $wallet->update($request->validated());

        return new WalletResource($wallet->refresh());
    }

    public function destroy(Wallet $wallet): JsonResponse
    {
        $this->authorize('delete', $wallet);

        if ($wallet->transactions()->exists() || $wallet->incomingTransfers()->exists() || $wallet->mutations()->exists()) {
            $wallet->update(['active' => false]);

            return response()->json([
                'message' => 'Dompet memiliki riwayat transaksi sehingga dinonaktifkan, bukan dihapus.',
            ]);
        }

        $wallet->delete();

        return response()->json(null, 204);
    }
}
