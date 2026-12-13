<?php

namespace App\Http\Controllers;

use App\Models\PosRecord;
use App\Operations\SalesApproval;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesApprovalController extends Controller
{
    public function index(Request $request): View
    {
        $requests = PosRecord::where('kind', SalesApproval::KIND)
            ->with(['user', 'location', 'related'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', ['pending'])
            ->latest('id')->simplePaginate(25);
        $reviewerIds = $requests->getCollection()->pluck('details.reviewer_id')->filter()->unique();
        $reviewers = \App\Models\User::whereIn('id', $reviewerIds)->pluck('name', 'id');

        return view('admin.operations.sales-approvals', [
            'title' => 'Sales approvals',
            'description' => 'Review register exceptions. Approval applies to one submission with the same amounts and items.',
            ...compact('requests', 'reviewers'),
        ]);
    }

    public function decide(Request $request, int $record): RedirectResponse
    {
        $data = $request->validate([
            'decision' => 'required|in:approved,denied',
            'note' => 'required|string|max:500',
        ]);
        DB::transaction(function () use ($request, $record, $data): void {
            $approval = PosRecord::where('kind', SalesApproval::KIND)->lockForUpdate()->findOrFail($record);
            abort_if($approval->user_id === $request->user()->id, 403, 'Another supervisor must review this request.');
            if ($approval->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'This request has already been reviewed.']);
            }
            $approval->update([
                'status' => $data['decision'],
                'details' => [
                    ...$approval->details, 'reviewer_id' => $request->user()->id, 'review_note' => $data['note'],
                    'reviewed_at' => now(config('inventory.timezone'))->toDateTimeString(),
                ],
            ]);
        }, 5);

        return back()->with('approval_status', 'Decision recorded.');
    }
}
