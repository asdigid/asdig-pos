<?php

namespace App\Http\Controllers;

use App\Models\PosRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesQuotationController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => 'nullable|string|max:120', 'status' => 'nullable|in:issued,converted,expired']);
        $today = now(config('inventory.timezone'))->toDateString();
        $status = $filters['status'] ?? null;
        $search = $filters['q'] ?? '';
        $quotes = PosRecord::where('kind', 'quotations')->with(['customer', 'location'])
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->whereLike('reference', "%$search%")
                ->orWhereHas('customer', fn ($customer) => $customer->whereLike('name', "%$search%"))))
            ->when($status === 'converted', fn ($query) => $query->where('status', 'converted'))
            ->when($status === 'expired', fn ($query) => $query->where('status', 'issued')->where('details->expires_on', '<', $today))
            ->when($status === 'issued', fn ($query) => $query->where('status', 'issued')->where(fn ($issued) => $issued
                ->whereNull('details->expires_on')->orWhere('details->expires_on', '>=', $today)))
            ->latest('id')->simplePaginate(25)->withQueryString();
        $sales = PosRecord::where('kind', 'sales')->whereIn('related_id', $quotes->getCollection()->modelKeys())
            ->get()->keyBy('related_id');

        return view('admin.operations.quotations', [
            'title' => 'Quotations', 'description' => 'Find quotations, check expiry, and open converted sales.',
            ...compact('quotes', 'sales', 'search', 'status'),
        ]);
    }

    public function show(int $record): View
    {
        $quote = PosRecord::where('kind', 'quotations')->with(['customer', 'lines'])->findOrFail($record);

        return view('register.quotation', ['quote' => $quote, 'backUrl' => route('admin.sales-quotations')]);
    }

    public function expiry(Request $request, int $record): RedirectResponse
    {
        $data = $request->validate(['expires_on' => 'required|date_format:Y-m-d']);
        DB::transaction(function () use ($data, $record): void {
            $quote = PosRecord::where('kind', 'quotations')->lockForUpdate()->findOrFail($record);
            if ($quote->status !== 'issued' || $data['expires_on'] < $quote->occurred_on) {
                throw ValidationException::withMessages(['expires_on' => 'Set an expiry on or after the quote date for an unconverted quotation.']);
            }
            $quote->update(['details' => [...$quote->details, 'expires_on' => $data['expires_on']]]);
        }, 5);

        return back()->with('quotation_status', 'Quotation expiry saved.');
    }
}
