<?php

namespace App\Http\Controllers;

use App\Models\PosRecord;
use App\Models\PosPosting;
use App\Operations\RegisterTill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegisterShiftController extends Controller
{
    public function index(Request $request, RegisterTill $till): JsonResponse
    {
        return DB::transaction(fn () => $this->snapshot($request->user()->id, $till));
    }

    public function store(Request $request, RegisterTill $till): JsonResponse
    {
        $data = $request->validate([
            'action' => 'required|in:open,cash-in,cash-out,close',
            'amount' => 'required|integer|min:0|max:999999999',
            'note' => 'required_if:action,cash-in,cash-out|nullable|string|max:150',
            'token' => 'required|uuid',
        ]);
        $cashier = $request->user()->id;

        DB::transaction(function () use ($cashier, $data, $till): void {
            $shift = $till->lock($cashier);
            $token = $data['token'];
            if (PosRecord::where('kind', 'register-shift')->where('user_id', $cashier)->where('submission_token', $token)->exists()
                || PosPosting::where('submission_token', $token)->whereIn('pos_record_id',
                    PosRecord::where('kind', 'register-shift')->where('user_id', $cashier)->select('id'))->exists()) {
                return;
            }
            $amount = (int) $data['amount'];
            $action = $data['action'];
            if ($action === 'open' && ! $shift) {
                PosRecord::create([
                    'kind' => 'register-shift', 'status' => 'open', 'title' => 'Cashier shift',
                    'user_id' => $cashier, 'reference' => (string) Str::ulid(), 'submission_token' => $token,
                    'amount' => $amount, 'occurred_on' => now(config('inventory.timezone'))->toDateString(), 'details' => [],
                ]);
                return;
            }
            if (! $shift || $action === 'open') {
                throw ValidationException::withMessages(['action' => $shift ? 'Close the current shift first.' : 'Open a shift first.']);
            }
            $expected = $till->expected($shift);
            if ($action === 'close') {
                $shift->update(['status' => 'closed', 'details' => [
                    'expected' => $expected, 'counted' => $amount, 'difference' => $amount - $expected,
                    'closed_at' => now()->toIso8601String(),
                ]]);
            } elseif ($amount < 1 || ($action === 'cash-out' && $amount > $expected)) {
                throw ValidationException::withMessages(['amount' => 'Enter a positive amount within the available till cash.']);
            }
            $shift->postings()->create([
                'submission_token' => $token, 'action' => $action,
                'value' => match ($action) { 'cash-in' => $amount, 'cash-out' => -$amount, default => 0 },
                'note' => $data['note'] ?? null,
            ]);
        }, 5);

        return DB::transaction(fn () => $this->snapshot($cashier, $till));
    }

    private function snapshot(int $cashier, RegisterTill $till): JsonResponse
    {
        $open = $till->lock($cashier);
        $last = PosRecord::where('kind', 'register-shift')->where('user_id', $cashier)->where('status', 'closed')->latest('id')->first();

        return response()->json([
            'open' => $open ? [
                'opening' => $open->amount, 'expected' => $till->expected($open),
                'movements' => $open->postings()->latest('id')->limit(20)->get(['action', 'value', 'note']),
            ] : null,
            'last_closed' => $last?->details,
        ]);
    }
}
