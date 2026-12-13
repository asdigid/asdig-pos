<?php

namespace App\Operations;

use App\Models\Customer;
use App\Models\PosRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerAccount
{
    public const EARN_STEP = 1000;

    public const POINT_VALUE = 10;

    public static function registerData(Customer $customer): array
    {
        $points = max(0, (int) $customer->loyalty_points);
        $credit = (int) $customer->store_credit;

        return [
            ...$customer->only(['id', 'name']),
            ...(!empty($customer->profile['price_tier_id']) ? ['price_tier_id' => (int) $customer->profile['price_tier_id']] : []),
            ...($points > 0 ? ['loyalty_points' => $points] : []),
            ...($credit > 0 ? ['store_credit' => $credit] : []),
        ];
    }

    // Balance mutations run inside the transaction that posts the sale or return.
    public function settleSale(PosRecord $sale, array $data): int
    {
        $points = (int) ($data['loyalty_points'] ?? 0);
        $credit = (int) ($data['store_credit'] ?? 0);
        $method = $data['payment'];
        if (! $sale->customer_id) {
            if ($points || $credit || $method === 'customer-balance') {
                throw ValidationException::withMessages(['customer_id' => 'Select a customer to use points or store credit.']);
            }

            return $sale->amount;
        }

        $customer = Customer::lockForUpdate()->find($sale->customer_id);
        if (! $customer) {
            throw ValidationException::withMessages(['customer_id' => 'Select an active customer.']);
        }
        if ($points > max(0, $customer->loyalty_points) || $credit > $customer->store_credit) {
            throw ValidationException::withMessages(['payment' => 'The customer balance changed. Select the customer again to refresh it.']);
        }

        $loyaltyValue = $points * self::POINT_VALUE;
        $due = $sale->amount - $loyaltyValue - $credit;
        if ($due < 0 || ($method === 'customer-balance' && ($due !== 0 || ! ($points || $credit)))
            || ($method !== 'customer-balance' && $due === 0 && ($points || $credit))) {
            throw ValidationException::withMessages(['payment' => 'Review the customer balances and remaining amount due.']);
        }

        $paid = $method === 'cash-invoice' ? min($due, (int) $data['cash_received']) : $due;
        $earned = intdiv($paid, self::EARN_STEP);
        $this->post($customer, 'points-redeemed', -$points, 0, $sale->user_id, $sale);
        $this->post($customer, 'credit-used', 0, -$credit, $sale->user_id, $sale);
        $this->post($customer, 'points-earned', $earned, 0, $sale->user_id, $sale);
        if ($points || $credit || $earned) {
            $sale->update(['details' => [...$sale->details, 'customer_account' => [
                'points_used' => $points, 'points_value' => $loyaltyValue, 'credit_used' => $credit, 'points_earned' => $earned,
            ]]]);
        }

        return $due;
    }

    public function returnPoints(PosRecord $sale, PosRecord $return, int $previousValue): array
    {
        $account = $sale->details['customer_account'] ?? [];
        $used = $account['points_used'] ?? 0;
        $earned = $account['points_earned'] ?? 0;
        if (! $used && ! $earned) {
            return [0, 0];
        }

        $customer = Customer::withTrashed()->lockForUpdate()->findOrFail($sale->customer_id);
        $through = min($sale->amount, $previousValue + $return->amount);
        // Give a full return the exact original balance, including points rounded down on earlier returns.
        $share = fn (int $points, int $value): int => $value >= $sale->amount ? $points
            : (int) floor($points * ($value / $sale->amount));
        $value = $used * self::POINT_VALUE;
        $priorTender = $share($value, $previousValue);
        $currentTender = $share($value, $through);
        $restored = intdiv($currentTender, self::POINT_VALUE) - intdiv($priorTender, self::POINT_VALUE);
        $reversed = $share($earned, $through) - $share($earned, $previousValue);
        $this->post($customer, 'points-restored', $restored, 0, $return->user_id, $return);
        $this->post($customer, 'points-reversed', -$reversed, 0, $return->user_id, $return);

        return [$restored, $currentTender - $priorTender];
    }

    public function refundCredit(PosRecord $sale, PosRecord $return, int $credit): void
    {
        $customer = Customer::withTrashed()->lockForUpdate()->findOrFail($sale->customer_id);
        $this->post($customer, 'credit-restored', 0, $credit, $return->user_id, $return);
    }

    public function voidSale(PosRecord $sale, int $userId): void
    {
        $account = $sale->details['customer_account'] ?? null;
        if (! $account) {
            return;
        }

        $customer = Customer::withTrashed()->lockForUpdate()->findOrFail($sale->customer_id);
        $this->post($customer, 'points-restored', $account['points_used'], 0, $userId, $sale);
        $this->post($customer, 'points-reversed', -$account['points_earned'], 0, $userId, $sale);
        $this->post($customer, 'credit-restored', 0, $account['credit_used'], $userId, $sale);
    }

    public function adjustCredit(Customer $customer, int $amount, string $note, string $token, int $userId): void
    {
        DB::transaction(function () use ($customer, $amount, $note, $token, $userId): void {
            $locked = Customer::lockForUpdate()->findOrFail($customer->id);
            if (DB::table('customer_account_entries')->where('token', $token)->where('customer_id', $locked->id)->exists()) {
                return;
            }
            if ($locked->store_credit + $amount < 0 || $locked->store_credit + $amount > 999999999999) {
                throw ValidationException::withMessages(['amount' => 'The adjustment would put store credit outside its allowed range.']);
            }
            $this->post($locked, 'credit-adjustment', 0, $amount, $userId, note: $note, token: $token);
        }, 5);
    }

    private function post(
        Customer $customer,
        string $action,
        int $points,
        int $credit,
        int $userId,
        ?PosRecord $record = null,
        ?string $note = null,
        ?string $token = null,
    ): void {
        if ($points === 0 && $credit === 0) {
            return;
        }

        $customer->loyalty_points += $points;
        $customer->store_credit += $credit;
        $customer->save();
        DB::table('customer_account_entries')->insert([
            'customer_id' => $customer->id, 'pos_record_id' => $record?->id, 'user_id' => $userId,
            'action' => $action, 'points' => $points, 'credit' => $credit,
            'note' => $note, 'token' => $token, 'created_at' => now(),
        ]);
    }
}
