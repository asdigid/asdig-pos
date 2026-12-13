<?php

namespace App\Operations;

use App\Models\PosRecord;
use App\Models\User;

class RegisterTill
{
    // Call within the transaction that records a movement or changes shift state.
    public function lock(int $cashier): ?PosRecord
    {
        User::whereKey($cashier)->lockForUpdate()->firstOrFail();

        return PosRecord::where('kind', 'register-shift')->where('user_id', $cashier)
            ->where('status', 'open')->lockForUpdate()->first();
    }

    public function post(?PosRecord $shift, string $action, int $amount, ?string $reference): void
    {
        if ($shift && $amount !== 0) {
            $shift->postings()->create(['action' => $action, 'value' => $amount, 'note' => $reference]);
        }
    }

    public function reverseSale(PosRecord $sale): void
    {
        if (! $sale->user_id || ! $sale->reference) {
            return;
        }
        $original = PosRecord::where('kind', 'register-shift')->where('user_id', $sale->user_id)
            ->whereHas('postings', fn ($query) => $query->where('action', 'cash-sale')->where('note', $sale->reference))
            ->lockForUpdate()->first();
        if (! $original) {
            return;
        }
        if ($original->status !== 'open') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'status' => 'This cash sale belongs to a closed shift. Process a verified return through the register.',
            ]);
        }

        $amount = (int) $original->postings()->where('action', 'cash-sale')->where('note', $sale->reference)->sum('value');
        $this->post($original, 'cash-sale-void', -$amount, $sale->reference);
    }

    public function expected(PosRecord $shift): int
    {
        return $shift->amount + (int) $shift->postings()->sum('value');
    }
}
