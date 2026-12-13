<?php

namespace App\Http\Controllers;

use App\Models\PosRecord;
use App\Operations\StoreSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class ReceiptDeliveryController extends Controller
{
    public function options(Request $request, int $record): JsonResponse
    {
        $sale = $this->sale($request, $record);
        $store = StoreSettings::get('store-config');
        $link = $this->link($sale);
        $message = 'Sales receipt '.$sale->reference;

        return response()->json([
            'email_url' => $store['receipt_email'] ? route('register.receipts.email', $sale) : null,
            'email' => $store['receipt_email'] ? $sale->customer?->email : null,
            'whatsapp' => $store['receipt_whatsapp']
                ? 'https://wa.me/?'.http_build_query(['text' => $message."\n".$link], '', '&', PHP_QUERY_RFC3986) : null,
            'telegram' => $store['receipt_telegram']
                ? 'https://t.me/share/url?'.http_build_query(['url' => $link, 'text' => $message], '', '&', PHP_QUERY_RFC3986) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function email(Request $request, int $record): JsonResponse
    {
        $sale = $this->sale($request, $record);
        $store = StoreSettings::get('store-config');
        abort_unless($store['receipt_email'], 403);
        $email = $request->validate(['email' => 'required|email|max:254'])['email'];
        $transport = config('mail.mailers.'.config('mail.default').'.transport');
        if (in_array($transport, ['log', 'array', null], true)) {
            throw ValidationException::withMessages(['email' => 'Configure an outgoing mail service before sending receipts.']);
        }
        $body = $store['store_name']."\nSales receipt ".$sale->reference
            ."\nTotal: Rp ".number_format($sale->amount, 0, ',', '.')
            ."\n\nView and print your receipt (available for 7 days):\n".$this->link($sale);

        Mail::raw($body, fn ($message) => $message->to($email)->subject('Sales receipt '.$sale->reference));

        return response()->json(['sent' => true]);
    }

    public function shared(int $record): Response
    {
        $sale = PosRecord::where('kind', 'sales')->where('status', 'completed')
            ->with(['location', 'lines'])->findOrFail($record);
        $template = StoreSettings::get('receipt-template');
        $template['show_customer'] = false;

        return response()->view('register-receipt', [
            'sale' => $sale, 'kitchen' => false, 'template' => $template,
            'store' => StoreSettings::get('store-config'), 'shared' => true,
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function sale(Request $request, int $record): PosRecord
    {
        return PosRecord::where('kind', 'sales')->where('status', 'completed')
            ->where('user_id', $request->user()->id)->findOrFail($record);
    }

    private function link(PosRecord $sale): string
    {
        return URL::temporarySignedRoute('receipts.shared', now()->addDays(7), ['record' => $sale->id]);
    }
}
