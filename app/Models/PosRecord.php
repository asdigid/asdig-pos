<?php

namespace App\Models;

use App\Operations\SaleReceiptNumber;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['kind', 'status', 'title', 'reference', 'submission_token', 'occurred_on', 'customer_id', 'related_id', 'location_id', 'user_id', 'amount', 'balance', 'details'])]
class PosRecord extends Model
{
    protected function casts(): array
    {
        return ['details' => 'array', 'amount' => 'integer', 'balance' => 'integer'];
    }

    public function receiptNumber(): string
    {
        return SaleReceiptNumber::isIssued($this->reference) ? $this->reference : 'S-'.$this->getKey();
    }

    public static function receiptId(string $number): ?string
    {
        return preg_match('/^S-([1-9][0-9]{0,18})$/iD', trim($number), $matches) ? $matches[1] : null;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function related(): BelongsTo
    {
        return $this->belongsTo(self::class, 'related_id');
    }

    public function scopeVerifiedSalesReturns(Builder $query, int|string|null $location = null): Builder
    {
        return $query->where('kind', 'customer-return')->where('status', 'posted')
            ->whereHas('related', fn (Builder $sale) => $sale->where('kind', 'sales')->where('status', 'completed')
                ->when($location !== null, fn (Builder $sale) => $sale->where('location_id', $location)));
    }

    public function postedReturns(): HasMany
    {
        return $this->hasMany(self::class, 'related_id')
            ->where('status', 'posted')->whereIn('kind', ['customer-return', 'supplier-return']);
    }

    public function quotationExpired(): bool
    {
        return $this->status === 'issued' && isset($this->details['expires_on'])
            && $this->details['expires_on'] < now(config('inventory.timezone'))->toDateString();
    }

    public function saleReturnStatus(): ?string
    {
        if ($this->postedReturns->isEmpty()) {
            return null;
        }

        $returned = $this->returnedQuantities();
        $remaining = $this->lines->contains(fn (PosLine $line) => $line->quantity > ($returned[$line->id] ?? 0));

        return $remaining ? 'Partially returned' : 'Fully returned';
    }

    public function returnedQuantities(): array
    {
        $used = [];
        foreach ($this->postedReturns as $return) {
            foreach ($return->details['returned_quantities'] ?? [] as $lineId => $quantity) {
                $used[$lineId] = ($used[$lineId] ?? 0) + $quantity;
            }
        }

        return $used;
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(self::class, 'location_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PosLine::class);
    }

    public function bankPaymentEntry(): HasOne
    {
        return $this->hasOne(self::class, 'related_id')->where('kind', 'supplier-bank-entry');
    }

    public function postings(): HasMany
    {
        return $this->hasMany(PosPosting::class);
    }
}
