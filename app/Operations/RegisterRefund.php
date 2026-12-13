<?php

namespace App\Operations;

use App\Models\PosRecord;
use Illuminate\Validation\ValidationException;

class RegisterRefund
{
    public function __construct(private CustomerAccount $accounts = new CustomerAccount) {}

    public function record(PosRecord $sale, PosRecord $return, int $amount, ?string $reference): array
    {
        $details = $sale->details;
        $prior = PosRecord::where('kind', 'customer-return')->where('status', 'posted')
            ->where('related_id', $sale->id)->whereKeyNot($return->id)->get();
        [$pointsRestored, $pointsValue] = $this->accounts->returnPoints($sale, $return, (int) $prior->sum('amount'));
        $amount -= $pointsValue;
        $account = $details['customer_account'] ?? [];
        $storeCredit = $account['credit_used'] ?? 0;
        $paid = $sale->amount - ($account['points_value'] ?? 0) - $storeCredit;
        $invoice = PosRecord::where('kind', 'customer-invoices')->where('related_id', $sale->id)
            ->where('status', '!=', 'voided')->lockForUpdate()->first();
        $credit = min($amount, $invoice?->balance ?? 0);
        if ($credit > 0) {
            $invoice->balance -= $credit;
            $invoice->status = $invoice->balance === 0 ? 'paid' : 'unpaid';
            $invoice->save();
            $invoice->postings()->create(['action' => 'return-credit', 'value' => $credit, 'note' => $return->reference]);
        }

        $method = $details['payment_method'] ?? null;
        if (! $method || $method === 'exchange') {
            throw ValidationException::withMessages(['reference' => 'This sale cannot be refunded through the register.']);
        }
        $cash = $method === 'cash' ? $paid : (str_starts_with($method, 'cash-') ? (int) ($details['cash_received'] ?? 0) : 0);
        $other = str_starts_with($method, 'cash-') ? substr($method, 5) : $method;
        $tenders = ['store-credit' => $storeCredit, 'cash' => $cash];
        if (! in_array($other, ['cash', 'customer-balance'], true)) {
            $tenders[$other] = $other === 'invoice'
                ? (int) $invoice?->postings()->where('action', 'payment')->sum('value')
                : $paid - $cash;
        }

        $legacy = 0;
        foreach ($prior as $posted) {
            foreach ($posted->details['refunds'] ?? [] as $tender => $value) {
                $tenders[$tender] = ($tenders[$tender] ?? 0) - $value;
            }
            $legacy += $posted->details['exchange_credit'] ?? (isset($posted->details['refunds']) ? 0 : $posted->amount);
        }

        $remaining = $amount - $credit;
        $refunds = [];
        foreach ($tenders as $tender => $available) {
            $available = max(0, $available);
            $reserved = min($legacy, $available);
            $legacy -= $reserved;
            $value = min($remaining, $available - $reserved);
            if ($value === 0) {
                continue;
            }
            $remaining -= $value;
            $refunds[$tender] = $value;
        }
        if ($remaining > 0) {
            throw ValidationException::withMessages(['lines' => 'The refund exceeds the remaining payments on this sale.']);
        }

        if (array_diff(array_keys($refunds), ['cash', 'gift-card', 'store-credit']) && ! $reference) {
            throw ValidationException::withMessages(['refund_reference' => 'Record the external refund reference before posting this return.']);
        }
        if (isset($refunds['gift-card'])) {
            $card = PosRecord::where('kind', 'gift-cards')->lockForUpdate()->findOrFail($details['gift_card_id'] ?? 0);
            $card->increment('balance', $refunds['gift-card']);
            $card->postings()->create(['action' => 'refund', 'value' => $refunds['gift-card'], 'note' => $return->reference]);
        }

        if (isset($refunds['store-credit'])) {
            $this->accounts->refundCredit($sale, $return, $refunds['store-credit']);
        }

        return [
            ...($pointsRestored > 0 ? ['points_restored' => $pointsRestored] : []),
            'refunds' => $refunds,
            'invoice_credit' => $credit,
            'refund_reference' => $reference,
        ];
    }
}
