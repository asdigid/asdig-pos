<?php

namespace App\Operations;

use App\Models\PosRecord;

class InvoicePayment
{
    public static function post(PosRecord $invoice, int $amount, ?string $reference, ?string $token = null): void
    {
        $invoice->balance -= $amount;
        $invoice->status = $invoice->balance === 0 ? 'paid' : 'unpaid';
        $invoice->save();
        $invoice->postings()->create([
            'action' => 'payment', 'value' => $amount, 'note' => $reference, 'submission_token' => $token,
        ]);
    }
}
