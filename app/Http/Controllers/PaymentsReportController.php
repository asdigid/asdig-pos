<?php

namespace App\Http\Controllers;

use App\Models\PosRecord;
use App\Operations\SalePayments;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentsReportController extends Controller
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
        if ($from > $to) {
            throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }

        $location = $filters['location'] ?? null;
        $locations = PosRecord::where('kind', 'locations')->orderBy('title')->get(['id', 'title']);
        $sales = PosRecord::where('kind', 'sales')->where('status', 'completed')
            ->whereBetween('occurred_on', [$from, $to])
            ->when($location !== null, fn ($query) => $query->where('location_id', $location));

        $totals = [];
        $splits = [];
        $saleCount = 0;
        foreach ($sales->lazyById(500, 'id') as $sale) {
            $saleCount++;
            $parts = SalePayments::breakdown($sale);
            $method = $sale->details['payment_method'] ?? '';
            if (str_starts_with($method, 'cash-')) {
                $second = substr($method, 5);
                if (isset($parts['cash'], $parts[$second]) && $second !== 'cash') {
                    $splits[$second] ??= ['count' => 0, 'cash' => 0, 'second' => 0];
                    $splits[$second]['count']++;
                    $splits[$second]['cash'] += $parts['cash'];
                    $splits[$second]['second'] += $parts[$second];
                }
            }

            foreach ($parts as $key => $value) {
                $totals[$key] ??= ['count' => 0, 'amount' => 0];
                $totals[$key]['count']++;
                $totals[$key]['amount'] += $value;
            }
        }

        $total = array_sum(array_column($totals, 'amount'));

        return view('admin.operations.reports-payments', [
            ...compact('from', 'to', 'location', 'locations', 'totals', 'splits', 'saleCount', 'total'),
            'methods' => SalePayments::LABELS,
            'title' => 'Payments',
            'sectionTitle' => 'Reports',
            'description' => 'Review payment amounts recorded at checkout for completed sales.',
        ]);
    }
}
