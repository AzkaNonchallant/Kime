<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionImportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $zone = $request->user()?->time_zone ?: config('app.timezone');

        return [
            'id' => $this->id,
            'source_type' => $this->source_type,
            'external_reference' => $this->external_reference,
            'parsed_amount' => $this->parsed_amount === null ? null : (string) $this->parsed_amount,
            'parsed_currency' => $this->parsed_currency,
            'parsed_merchant' => $this->parsed_merchant,
            'parsed_transaction_at' => $this->parsed_transaction_at?->setTimezone($zone)->toIso8601String(),
            'confidence' => $this->confidence === null ? null : (string) $this->confidence,
            'status' => $this->status,
            'transaction_id' => $this->transaction_id,
            'metadata' => $this->metadata,
            'imported_at' => $this->imported_at?->setTimezone($zone)->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
