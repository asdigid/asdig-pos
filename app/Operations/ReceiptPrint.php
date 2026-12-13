<?php

namespace App\Operations;

use App\Models\PosRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReceiptPrint
{
    public static function allowedAction(PosRecord $record, User $user): ?string
    {
        $action = $record->postings()->where('action', 'receipt-print')->exists()
            ? 'reprint-receipt' : 'print-receipt';

        return $user->hasModulePermission('register', $action) ? $action : null;
    }

    public static function issue(PosRecord $record, User $user): void
    {
        DB::transaction(function () use ($record, $user): void {
            $locked = PosRecord::lockForUpdate()->findOrFail($record->id);
            $action = self::allowedAction($locked, $user);
            abort_unless($action, 403);
            $locked->postings()->create(['action' => 'receipt-print', 'note' => $action.' by user '.$user->id]);
        }, 5);
    }
}
