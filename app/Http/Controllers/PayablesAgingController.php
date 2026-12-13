<?php

namespace App\Http\Controllers;

use App\Models\PosRecord;
use App\Operations\SupplierInvoiceApproval;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PayablesAgingController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'supplier' => ['nullable', 'integer', Rule::exists('pos_records', 'id')->where('kind', 'suppliers')],
            'focus' => 'nullable|in:due-soon,overdue,approval',
        ]);
        $today = now(config('inventory.timezone'))->startOfDay();
        $asOf = $today->toDateString();
        $soon = $today->copy()->addDays(7)->toDateString();
        $supplier = $filters['supplier'] ?? null;
        $focus = $filters['focus'] ?? null;
        $page = Paginator::resolveCurrentPage();
        $perPage = 25;
        $empty = ['outstanding' => 0, 'soon' => 0, 'overdue' => 0, 'blocked' => 0];
        $outstanding = PosRecord::where('kind', 'supplier-invoices')->where('status', 'unpaid')->where('balance', '>', 0);
        $suppliers = PosRecord::where('kind', 'suppliers')->where(fn ($query) => $query
            ->whereIn('id', (clone $outstanding)->select('related_id'))
            ->when($supplier !== null, fn ($query) => $query->orWhereKey($supplier)))
            ->orderBy('title')->pluck('title', 'id');

        [$totals, $summary, $visible] = DB::transaction(function () use ($outstanding, $supplier, $focus, $asOf, $soon, $page, $perPage, $empty): array {
            $totals = $empty;
            $summary = [];
            $visible = [];
            $position = 0;

            $outstanding->when($supplier !== null, fn ($query) => $query->where('related_id', $supplier))
                ->with('related')->orderBy('occurred_on')->orderBy('id')
                ->chunk(100, function ($invoices) use (&$totals, &$summary, &$visible, &$position, $focus, $asOf, $soon, $page, $perPage, $empty): void {
                    $reviews = SupplierInvoiceApproval::inspect($invoices);
                    foreach ($invoices as $invoice) {
                        $due = $invoice->occurred_on;
                        $overdue = $due < $asOf;
                        $dueSoon = ! $overdue && $due <= $soon;
                        $review = $reviews[$invoice->id];
                        $blocked = $review['required'] && $review['decision'] !== 'approved';
                        $group = $invoice->related_id ?? 0;
                        $summary[$group] ??= [...$empty, 'supplier' => $invoice->related?->title ?? 'No supplier'];
                        $amounts = [
                            'outstanding' => $invoice->balance,
                            'soon' => $dueSoon ? $invoice->balance : 0,
                            'overdue' => $overdue ? $invoice->balance : 0,
                            'blocked' => $blocked ? $invoice->balance : 0,
                        ];
                        foreach ($amounts as $field => $amount) {
                            $totals[$field] += $amount;
                            $summary[$group][$field] += $amount;
                        }

                        $matches = match ($focus) {
                            'due-soon' => $dueSoon,
                            'overdue' => $overdue,
                            'approval' => $blocked,
                            default => true,
                        };
                        if ($matches && $position++ >= ($page - 1) * $perPage && count($visible) <= $perPage) {
                            $visible[] = [
                                'invoice' => $invoice, 'approval' => $review['label'], 'blocked' => $blocked,
                                'dueLabel' => match (true) {
                                    $overdue => 'Overdue',
                                    $due === $asOf => 'Due today',
                                    $dueSoon => 'Due soon',
                                    default => 'Upcoming',
                                },
                            ];
                        }
                    }
                });

            uasort($summary, fn (array $first, array $second) => strnatcasecmp($first['supplier'], $second['supplier']));

            return [$totals, $summary, $visible];
        });

        return view('admin.operations.payables-aging', [
            'title' => 'Payables Aging',
            'description' => 'Review current supplier balances, upcoming due dates, and invoices blocked by approval.',
            'recentBatches' => PosRecord::where('kind', 'supplier-payment-batch')
                ->when($supplier !== null, fn ($query) => $query->where('related_id', $supplier))
                ->with('related')->latest('id')->limit(10)->get(),
            ...compact('asOf', 'supplier', 'suppliers', 'focus', 'totals', 'summary'),
            'rows' => (new Paginator($visible, $perPage, $page, ['path' => $request->url()]))->withQueryString(),
        ]);
    }
}
