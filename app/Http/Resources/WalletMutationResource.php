<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WalletMutationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $zone = $request->user()?->time_zone ?: config('app.timezone');

        return [
            'id' => $this->id,
            'transaction_id' => $this->transaction_id,
            'wallet_id' => $this->wallet_id,
            'direction' => $this->direction,
            'amount' => (string) $this->amount,
            'balance_after' => $this->balance_after === null ? null : (string) $this->balance_after,
            'created_at' => $this->created_at?->setTimezone($zone)->toIso8601String(),
        ];
    }
}
