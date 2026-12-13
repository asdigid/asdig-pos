<?php

namespace App\Operations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SaleReceiptNumber
{
    public static function issue(array $settings, ?int $locationId, string $month, ?string $locationAbbreviation = null): string
    {
        $prefix = $locationId === null
            ? $settings['sale_receipt_prefix']
            : ($settings['outlet_receipt_prefixes'][$locationId] ?? null);
        $storeAbbreviation = $settings['store_receipt_abbreviation'] ?? null;
        if ($storeAbbreviation && ($locationId === null || $locationAbbreviation)) {
            $prefix = $storeAbbreviation.$locationAbbreviation;
        }
        if (! $prefix) {
            return (string) Str::ulid();
        }

        $counterPrefix = 'sale-receipt-'.$prefix.'-';
        $sequenceKey = 'sale-receipt-shared-sequence';
        DB::table('pos_settings')->insertOrIgnore(['key' => $sequenceKey, 'value' => '-1']);
        $sequence = DB::table('pos_settings')->where('key', $sequenceKey);
        $highest = (int) (clone $sequence)->lockForUpdate()->value('value');
        if ($highest < 0) {
            $highest = self::highestMonthlyCounter('sale-receipt-%-____');
        }

        $monthKey = $counterPrefix.$month;
        $lastThisMonth = (int) DB::table('pos_settings')->where('key', $monthKey)->lockForUpdate()->value('value');
        $mode = $settings['receipt_sequence_mode'] ?? $settings['outlet_receipt_sequences'][$locationId] ?? 'monthly';
        $number = 1 + match ($mode) {
            'continuous' => max($highest, $lastThisMonth),
            'shared-monthly' => self::highestMonthlyCounter('sale-receipt-%-'.$month),
            'independent-continuous' => self::highestMonthlyCounter($counterPrefix.'____'),
            default => $lastThisMonth,
        };
        DB::table('pos_settings')->upsert(['key' => $monthKey, 'value' => (string) $number], ['key'], ['value']);
        $sequence->update(['value' => (string) max($highest, $number)]);

        return sprintf('%s-%s-%04d', $prefix, $month, $number);
    }

    private static function highestMonthlyCounter(string $pattern): int
    {
        return (int) DB::table('pos_settings')->whereLike('key', $pattern)
            ->lockForUpdate()->pluck('value')->map(fn ($value) => (int) $value)->max();
    }

    public static function isIssued(?string $reference): bool
    {
        return $reference !== null && preg_match('/^[A-Z][A-Z0-9]{0,19}-[0-9]{2}(?:0[1-9]|1[0-2])-[0-9]{4,}$/D', $reference) === 1;
    }

    public static function lookupReferences(string $reference): array
    {
        $input = strtoupper(trim($reference));
        if (self::isIssued($input)) {
            return [$input];
        }

        $compact = str_replace('-', '', $input);
        $references = [$reference];
        for ($length = 1; $length <= min(20, strlen($compact) - 8); $length++) {
            $prefix = substr($compact, 0, $length);
            $month = substr($compact, $length, 4);
            $number = substr($compact, $length + 4);
            $formatted = "$prefix-$month-$number";
            if (self::isIssued($formatted) && in_array($input, [$compact, "$prefix-$month$number", "$prefix$month-$number"], true)) {
                $references[] = $formatted;
            }
        }

        return $references;
    }
}
