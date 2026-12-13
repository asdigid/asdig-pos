<?php

namespace App\Operations;

use App\Models\PosRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class SupplierInvoiceApproval
{
    public static function canReview(User $user, string $action = 'view'): bool
    {
        return $user->is_admin || $user->hasModulePermission('supplier-invoice-approvals', $action)
            || (! $user->custom_role_id && in_array($user->accessRole(), ['supervisor', 'manager'], true));
    }

    public static function inspect(iterable $invoices, bool $lock = false): array
    {
        $ids = [];
        foreach ($invoices as $invoice) {
            $match = $invoice->details['purchase_match'] ?? [];
            array_push($ids, ...($match['receipt_ids'] ?? []));
            if (isset($match['order_id'])) {
                $ids[] = $match['order_id'];
            }
        }
        $documents = $ids === [] ? new Collection : PosRecord::whereIn('kind', ['purchase-orders', 'receiving'])
            ->whereKey(array_values(array_unique(array_map('intval', $ids))))->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->with(['lines' => fn ($query) => $query->orderBy('id')])->get()->keyBy('id');

        $statuses = [];
        foreach ($invoices as $invoice) {
            $match = $invoice->details['purchase_match'] ?? null;
            $order = isset($match['order_id']) ? $documents->get($match['order_id']) : null;
            $receipts = $documents->only($match['receipt_ids'] ?? [])->values();
            $result = $match ? SupplierInvoiceMatch::differences($invoice, $order, $receipts, $match['billed']) : null;
            $required = $result && collect($result['rows'])->contains(fn (array $row) => $row['flags'] !== []);
            $fingerprint = $required ? hash('sha256', json_encode([$match, $result], JSON_THROW_ON_ERROR)) : null;
            $approval = $invoice->details['purchase_match_approval'] ?? [];
            $decision = $required && ($approval['fingerprint'] ?? null) === $fingerprint ? ($approval['decision'] ?? null) : null;
            $statuses[$invoice->id] = [
                'order' => $order, 'receipts' => $receipts, 'result' => $result,
                'required' => $required, 'fingerprint' => $fingerprint, 'decision' => $decision,
                'label' => match (true) {
                    $invoice->status === 'voided' => 'Voided',
                    $decision === 'approved' => 'Approved',
                    $decision === 'declined' => 'Declined',
                    $required => 'Approval required',
                    $match !== null => 'No approval needed',
                    default => 'Unmatched',
                },
                'approval' => $decision ? $approval : null,
            ];
        }

        return $statuses;
    }
}
