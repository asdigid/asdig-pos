<?php

namespace App\Operations;

use App\Models\PosRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreSettings
{
    public const REGISTER_OUTLET_COOKIE = 'pos_register_outlet';

    public static function paymentEnabled(array $store, string $method): bool
    {
        return $method === 'cash' || (bool) ($store['payment_'.str_replace('-', '_', $method)] ?? false);
    }

    public static function registerLocation(array $settings, ?string $outlet = null): ?PosRecord
    {
        $locations = PosRecord::where('kind', 'locations')->where('status', 'active');
        $assigned = $outlet !== null && ctype_digit($outlet) ? (clone $locations)->find($outlet) : null;
        $default = $settings['default_location'] ?? null;

        return $assigned ?? ($default ? $locations->find($default) : null);
    }

    public static function cafeTables(?string $list): array
    {
        $names = array_map('trim', explode("\n", $list ?? ''));

        return array_values(array_unique(array_filter($names, fn (string $name) => $name !== '')));
    }

    public static function sharedTables(?string $list, array $tables): array
    {
        $capacities = [];
        foreach (self::cafeTables($list) as $entry) {
            $separator = strrpos($entry, '=');
            $table = $separator === false ? '' : trim(substr($entry, 0, $separator));
            $seats = $separator === false ? '' : trim(substr($entry, $separator + 1));
            if (! in_array($table, $tables, true) || isset($capacities[$table])
                || ! preg_match('/^(?:[2-9]|[1-9][0-9])$/D', $seats)) {
                throw ValidationException::withMessages([
                    'cafe_shared_tables' => 'Enter each configured shared table once as table=seats, with 2 to 99 seats.',
                ]);
            }
            $capacities[$table] = (int) $seats;
        }

        return $capacities;
    }

    public static function get(string $key, bool $lock = false): array
    {
        $defaults = array_map(fn (array $field) => $field[3], config("operations.settings.$key"));
        $saved = DB::table('pos_settings')->where('key', $key)->when($lock, fn ($query) => $query->lockForUpdate())->value('value');

        return array_replace($defaults, $saved ? json_decode($saved, true, flags: JSON_THROW_ON_ERROR) : []);
    }
}
