<?php

namespace App\Http\Controllers;

use App\Models\PosRecord;
use App\Operations\BankStatementCsv;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierPaymentReconciliationController extends Controller
{
    private const AMOUNT_DIFFERENCE = 'Amount difference for this payment reference.';

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => 'nullable|in:unmatched,matched,difference,cleared',
            'batch' => 'nullable|integer|min:1',
            'bank_q' => 'nullable|string|max:150',
            'bank_status' => 'nullable|in:cleared,matched,unmatched,difference',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $status = $filters['status'] ?? null;
        $bankSearch = $filters['bank_q'] ?? '';
        $bankStatus = $filters['bank_status'] ?? null;
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $batches = PosRecord::where('kind', 'supplier-payment-batch')->with(['related', 'bankPaymentEntry'])
            ->when($status === 'unmatched', fn ($query) => $query->whereDoesntHave('bankPaymentEntry'))
            ->when($status !== null && $status !== 'unmatched', fn ($query) => $query
                ->whereHas('bankPaymentEntry', fn ($entry) => $entry->where('status', $status)))
            ->latest('id')->simplePaginate(20, pageName: 'batches')->withQueryString();
        $selected = isset($filters['batch'])
            ? PosRecord::where('kind', 'supplier-payment-batch')->with(['related', 'bankPaymentEntry'])->findOrFail($filters['batch'])
            : null;
        // Imported amount differences are unmatched until someone reviews and links them.
        $bankEntries = PosRecord::where('kind', 'supplier-bank-entry')
            ->when($from, fn ($query) => $query->where('occurred_on', '>=', $from))
            ->when($to, fn ($query) => $query->where('occurred_on', '<=', $to));
        $reasonColumn = $bankEntries->getQuery()->getGrammar()->wrap('details->review_reason');
        $bankBucket = "CASE WHEN status = 'unmatched' AND $reasonColumn = ? THEN 'difference' ELSE status END";
        $summary = (clone $bankEntries)->toBase()
            ->selectRaw("$bankBucket AS bank_bucket, COUNT(*) AS entry_count, SUM(amount) AS total", [self::AMOUNT_DIFFERENCE])
            ->groupBy('bank_bucket')->get()->keyBy('bank_bucket');
        $bankEntries->when($bankStatus,
            fn ($query) => $query->whereRaw("($bankBucket) = ?", [self::AMOUNT_DIFFERENCE, $bankStatus]),
            fn ($query) => $query->where('status', 'unmatched'),
        );
        $entries = $bankEntries
            ->when($bankSearch !== '', fn ($query) => $query->whereLike('details->bank_reference', "%$bankSearch%"))
            ->with('related')->orderByDesc('occurred_on')->orderByDesc('id')
            ->simplePaginate(25, pageName: 'entries')->withQueryString();
        $matchEntries = $entries->where('status', 'unmatched');
        $imports = PosRecord::where('kind', 'supplier-bank-import')->with('user')
            ->latest('id')->simplePaginate(15, pageName: 'imports')->withQueryString();

        return view('admin.operations.supplier-payment-reconciliation', [
            'title' => 'Supplier Payment Reconciliation',
            'description' => 'Match recorded supplier payments to bank statement debits.',
            ...compact('batches', 'status', 'selected', 'entries', 'bankSearch'),
            ...compact('summary', 'from', 'to', 'bankStatus', 'matchEntries', 'imports'),
            'selectedEntry' => $selected?->bankPaymentEntry,
        ]);
    }

    public function addEntry(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bank_reference' => 'required|string|max:150',
            'bank_date' => 'required|date_format:Y-m-d',
            'amount' => 'required|integer|min:1|max:24999999975',
            'token' => 'required|uuid',
        ]);
        $entry = PosRecord::firstOrCreate(
            ['kind' => 'supplier-bank-entry', 'submission_token' => $data['token']],
            [
                'status' => 'unmatched', 'title' => 'Bank statement debit',
                'reference' => (string) Str::ulid(), 'user_id' => $request->user()->id,
                'occurred_on' => $data['bank_date'], 'amount' => (int) $data['amount'],
                'details' => ['bank_reference' => $data['bank_reference']],
            ],
        );
        abort_unless($entry->user_id === $request->user()->id, 403);
        if ($entry->amount !== (int) $data['amount'] || $entry->occurred_on !== $data['bank_date']
            || $entry->details['bank_reference'] !== $data['bank_reference']) {
            throw ValidationException::withMessages(['bank_reference' => 'This entry was already submitted with different values. Reload the form.']);
        }

        return back()->with('reconciliation_status', 'Bank entry recorded.');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            echo implode(',', BankStatementCsv::HEADERS)."\n";
        }, 'bank-statement-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['statement' => 'required|file|extensions:csv|max:1024']);
        $rows = BankStatementCsv::read($request->file('statement'));
        $filename = Str::limit(mb_scrub($request->file('statement')->getClientOriginalName(), 'UTF-8'), 150, '');
        $references = array_values(array_unique(array_column($rows, 'payment_reference')));

        [$imported, $matched, $duplicates] = DB::transaction(function () use ($request, $rows, $references, $filename): array {
            $batches = PosRecord::where('kind', 'supplier-payment-batch')->where('status', 'posted')
                ->whereIn('details->payment_reference', $references)->orderBy('id')->lockForUpdate()->get()
                ->groupBy(fn (PosRecord $batch) => $batch->details['payment_reference']);

            $newEntries = [];
            $duplicates = 0;
            foreach ($rows as $row) {
                $hash = hash('sha256', serialize(['supplier-bank-entry', $row]));
                $token = implode('-', [
                    substr($hash, 0, 8), substr($hash, 8, 4), '8'.substr($hash, 13, 3),
                    '8'.substr($hash, 17, 3), substr($hash, 20, 12),
                ]);
                $entry = PosRecord::where('kind', 'supplier-bank-entry')->lockForUpdate()->firstOrCreate(
                    ['kind' => 'supplier-bank-entry', 'submission_token' => $token],
                    [
                        'status' => 'unmatched', 'title' => 'Bank statement debit',
                        'reference' => (string) Str::ulid(), 'user_id' => $request->user()->id,
                        'occurred_on' => $row['bank_date'], 'amount' => $row['amount'],
                        'details' => ['bank_reference' => $row['payment_reference']],
                    ],
                );
                if ($entry->wasRecentlyCreated) {
                    $newEntries[] = $entry;
                } else {
                    $duplicates++;
                }
            }

            $unmatched = PosRecord::where('kind', 'supplier-bank-entry')->where('status', 'unmatched')
                ->whereIn('details->bank_reference', $references)->orderBy('id')->lockForUpdate()->get()
                ->groupBy([fn (PosRecord $entry) => $entry->details['bank_reference'], 'amount']);

            $matched = 0;
            foreach ($newEntries as $entry) {
                $reference = $entry->details['bank_reference'];
                $referenceBatches = $batches->get($reference, collect());
                $exactBatches = $referenceBatches->where('amount', $entry->amount);
                $batch = $exactBatches->first();
                $reason = match (true) {
                    $referenceBatches->isEmpty() => 'No batch with this payment reference.',
                    $exactBatches->isEmpty() => self::AMOUNT_DIFFERENCE,
                    $exactBatches->count() !== 1 || $unmatched[$reference][$entry->amount]->count() !== 1 => 'Multiple possible matches.',
                    $batch->bankPaymentEntry()->lockForUpdate()->first(['id']) !== null => 'The matching batch already has a bank entry.',
                    default => null,
                };
                if ($reason !== null) {
                    $entry->update(['details' => [...$entry->details, 'review_reason' => $reason]]);
                    continue;
                }

                $entry->update(['related_id' => $batch->id, 'status' => 'matched']);
                $this->log($batch, $entry, 'bank-match', $request);
                $matched++;
            }

            $imported = count($newEntries);
            PosRecord::create([
                'kind' => 'supplier-bank-import', 'status' => 'completed', 'title' => $filename,
                'occurred_on' => now(config('inventory.timezone'))->toDateString(),
                'user_id' => $request->user()->id,
                'details' => [
                    'imported' => $imported, 'matched' => $matched,
                    'needs_review' => $imported - $matched, 'duplicates' => $duplicates,
                ],
            ]);

            return [$imported, $matched, $duplicates];
        }, 5);

        $review = $imported - $matched;

        return to_route('admin.invoices.suppliers.reconciliation')
            ->with('reconciliation_status', "Imported $imported. Matched $matched. Needs review $review. Duplicates skipped $duplicates.");
    }

    public function update(Request $request, int $record): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'required|in:match,clear,unmatch',
            'entry' => 'required_if:action,match|nullable|integer|min:1',
        ]);

        $message = DB::transaction(function () use ($request, $record, $data): string {
            $batch = PosRecord::where('kind', 'supplier-payment-batch')->lockForUpdate()->findOrFail($record);
            $linked = $batch->bankPaymentEntry()->lockForUpdate()->first();

            if ($data['action'] === 'match') {
                $entry = PosRecord::where('kind', 'supplier-bank-entry')->lockForUpdate()->findOrFail($data['entry']);
                if ($linked?->id === $entry->id) {
                    return 'The bank entry is already linked to this batch.';
                }
                if ($linked || $entry->related_id !== null || $entry->status !== 'unmatched') {
                    throw ValidationException::withMessages(['entry' => 'One of these records is already linked. Refresh the report and choose an unmatched entry.']);
                }
                $matches = $batch->amount === $entry->amount;
                $entry->update([
                    'related_id' => $batch->id, 'status' => $matches ? 'matched' : 'difference',
                    'details' => collect($entry->details)->except('review_reason')->all(),
                ]);
                $this->log($batch, $entry, 'bank-match', $request);

                return $matches ? 'Bank entry matched. Mark the batch as cleared when ready.' : 'Bank entry linked. The amount difference is flagged.';
            }

            if (! $linked) {
                throw ValidationException::withMessages(['entry' => 'Link a bank entry first.']);
            }
            if ($data['action'] === 'clear' && $linked->status === 'cleared') {
                return 'This batch is already cleared.';
            }
            if ($linked->status === 'cleared') {
                throw ValidationException::withMessages(['entry' => 'A cleared batch cannot be unlinked.']);
            }
            if ($data['action'] === 'unmatch') {
                $this->log($batch, $linked, 'bank-unmatch', $request);
                $linked->update(['related_id' => null, 'status' => 'unmatched']);

                return 'Bank entry unlinked.';
            }
            if ($linked->status !== 'matched' || $linked->amount !== $batch->amount) {
                throw ValidationException::withMessages(['entry' => 'Resolve the amount difference before clearing the batch.']);
            }

            $linked->update(['status' => 'cleared', 'details' => [
                ...$linked->details, 'cleared_at' => now(config('inventory.timezone'))->toDateTimeString(),
                'cleared_by' => $request->user()->id,
            ]]);
            $this->log($batch, $linked, 'bank-clear', $request);

            return 'Payment batch marked as cleared.';
        }, 5);

        return to_route('admin.invoices.suppliers.reconciliation', ['batch' => $record])->with('reconciliation_status', $message);
    }

    private function log(PosRecord $batch, PosRecord $entry, string $action, Request $request): void
    {
        $batch->postings()->create([
            'action' => $action, 'value' => $entry->amount,
            'note' => $entry->details['bank_reference'].' · '.$request->user()->name,
        ]);
    }
}
