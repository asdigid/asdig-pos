<?php

namespace App\Http\Controllers;

use App\Models\PosLine;
use App\Models\PosRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfitReportController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'location' => ['nullable', 'integer', Rule::exists('pos_records', 'id')->where('kind', 'locations')],
        ]);
        $today = now(config('inventory.timezone'));
        $from = $filters['from'] ?? $today->copy()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? $today->toDateString();
        if ($to < $from) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }

        $location = $filters['location'] ?? null;
        $locations = PosRecord::where('kind', 'locations')->orderBy('title')->pluck('title', 'id');
        $activity = PosRecord::whereBetween('occurred_on', [$from, $to])
            ->where(fn ($query) => $query
                ->where(fn ($sale) => $sale->where('kind', 'sales')->where('status', 'completed')
                    ->when($location !== null, fn ($sale) => $sale->where('location_id', $location)))
                ->orWhere(fn ($return) => $return->verifiedSalesReturns($location)))
            ->with(['lines', 'related.lines']);

        $empty = ['revenue' => 0, 'covered_revenue' => 0, 'cost' => 0, 'costed_lines' => 0, 'uncosted_lines' => 0];
        $byOutlet = [];
        $totals = $empty;
        foreach ($activity->lazyById(250) as $record) {
            $outlet = ($record->kind === 'sales' ? $record->location_id : $record->related?->location_id) ?? 0;
            $byOutlet[$outlet] ??= $empty;
            foreach ($this->entries($record) as [$revenue, $cost]) {
                $values = [
                    'revenue' => $revenue,
                    'covered_revenue' => $cost === null ? 0 : $revenue,
                    'cost' => $cost ?? 0,
                    'costed_lines' => $cost === null ? 0 : 1,
                    'uncosted_lines' => $cost === null ? 1 : 0,
                ];
                foreach ($values as $field => $amount) {
                    $byOutlet[$outlet][$field] += $amount;
                    $totals[$field] += $amount;
                }
            }
        }
        uksort($byOutlet, fn ($left, $right) => strnatcasecmp($locations[$left] ?? 'No outlet', $locations[$right] ?? 'No outlet'));

        return view('admin.operations.profit', [
            'title' => 'Gross profit',
            'description' => 'Review net sales, cost of goods, and gross margin by outlet.',
            'from' => $from, 'to' => $to, 'location' => $location, 'locations' => $locations,
            'byOutlet' => $byOutlet, 'totals' => $totals,
        ]);
    }

    private function entries(PosRecord $record): iterable
    {
        if ($record->kind === 'sales') {
            if ($record->lines->isEmpty()) {
                yield [$record->amount - ($record->details['tax']['total'] ?? 0), null];
            }
            foreach ($record->lines as $line) {
                yield $this->saleAmounts($record, $line, (int) $line->quantity);
            }

            return;
        }

        $original = $record->related;
        $quantities = $record->details['returned_quantities'] ?? [];
        if ($original === null || $quantities === []) {
            foreach ($record->lines as $line) {
                yield [-$line->unit_price * $line->quantity, null];
            }

            return;
        }

        foreach ($original->lines as $line) {
            if (isset($quantities[$line->id])) {
                [$revenue, $cost] = $this->saleAmounts($original, $line, (int) $quantities[$line->id]);
                yield [-$revenue, $cost === null ? null : -$cost];
            }
        }
    }

    private function saleAmounts(PosRecord $sale, PosLine $line, int $quantity): array
    {
        $tax = $sale->details['tax'] ?? [];
        $unitTax = ($tax['inclusive'] ?? false)
            ? intdiv($tax['lines'][$line->id]['amount'] ?? 0, (int) $line->quantity)
            : 0;
        $unitCost = $sale->details['unit_costs'][$line->id] ?? null;

        return [
            ($line->unit_price - $unitTax) * $quantity,
            $unitCost === null ? null : $unitCost * $quantity,
        ];
    }
}
