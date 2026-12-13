<?php

namespace App\Operations;

use App\Models\PosRecord;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class SalesApproval
{
    public const KIND = 'sales-approval';

    public static function canReview(User $user): bool
    {
        return $user->is_admin || $user->hasModulePermission('sales-approvals', 'view')
            || (! $user->custom_role_id && in_array($user->accessRole(), ['supervisor', 'manager'], true));
    }

    public function require(PosRecord $transaction, array $payload, array $exceptions, int $reviewAmount, string $reason): void
    {
        if ($exceptions === []) {
            return;
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['approval_reason' => 'Enter the reason for this exception before submitting.']);
        }
        // Keep approvals tied to the exact operation and amount while allowing payment-lock renewals.
        unset($payload['payment_lock_required'], $payload['approval_reason']);
        $reference = hash('sha256', json_encode([
            $transaction->kind, $transaction->user_id, $transaction->location_id,
            $reviewAmount, $exceptions, $payload, $reason,
        ], JSON_THROW_ON_ERROR));

        $approval = PosRecord::where('kind', self::KIND)->where('reference', $reference)->lockForUpdate()->first();
        if ($approval?->status === 'approved') {
            $approval->update(['status' => 'used']);
            $transaction->update(['details' => [
                ...$transaction->details, 'sales_approval_id' => $approval->id,
            ]]);

            return;
        }

        throw new SalesApprovalRequired([
            'reference' => $reference,
            'title' => implode(' · ', $exceptions),
            'amount' => $reviewAmount,
            'location_id' => $transaction->location_id,
            'related_id' => $transaction->kind === 'customer-return' ? $transaction->related_id : null,
            'user_id' => $transaction->user_id,
            'reason' => $reason,
            'lines' => $transaction->lines()->get(['name', 'quantity', 'unit_price'])->toArray(),
        ]);
    }

    // The attempted sale or return has already rolled back when the request is recorded.
    public function pending(SalesApprovalRequired $exception): JsonResponse
    {
        $data = $exception->requestData;
        $approval = PosRecord::firstOrCreate(
            ['kind' => self::KIND, 'reference' => $data['reference']],
            [
                ...array_intersect_key($data, array_flip(['title', 'amount', 'location_id', 'related_id', 'user_id'])),
                'status' => 'pending',
                'occurred_on' => now(config('inventory.timezone'))->toDateString(),
                'details' => ['reason' => $data['reason'], 'lines' => $data['lines']],
            ],
        );
        $message = match ($approval->status) {
            'denied' => "Approval #{$approval->id} was declined. Review the transaction with a supervisor.",
            'approved' => "Approval #{$approval->id} is ready. Submit the same transaction again.",
            default => "Approval #{$approval->id} is pending. Ask a supervisor to review it in Sales, then retry this transaction.",
        };

        return response()->json(['errors' => ['approval' => [$message]], 'approval_id' => $approval->id], 409);
    }
}
