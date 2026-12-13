<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class IntegrationController extends Controller
{
    public const KEY_PREFIX = 'api:';

    public function index(): Response
    {
        return $this->page();
    }

    public function issue(Request $request): Response
    {
        $data = $request->validate(['label' => 'required|string|max:80']);
        $id = (string) Str::uuid();
        $secret = bin2hex(random_bytes(32));

        DB::table('pos_settings')->insert([
            'key' => self::KEY_PREFIX.$id,
            'value' => json_encode([
                'label' => $data['label'],
                'created_at' => now(config('inventory.timezone'))->toDateTimeString(),
                'secret_hash' => hash('sha256', $secret),
            ], JSON_THROW_ON_ERROR),
        ]);

        return $this->page("pos_$id.$secret", 201);
    }

    public function revoke(string $key): RedirectResponse
    {
        DB::table('pos_settings')->where('key', self::KEY_PREFIX.$key)->delete();

        return to_route('admin.integrations')->with('integration_status', 'API key revoked.');
    }

    private function page(?string $secret = null, int $status = 200): Response
    {
        $keys = DB::table('pos_settings')->whereLike('key', self::KEY_PREFIX.'%')->get(['key', 'value'])
            ->map(function (object $row): array {
                $record = json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);

                return [
                    'id' => Str::after($row->key, self::KEY_PREFIX),
                    'label' => $record['label'],
                    'created_at' => $record['created_at'],
                ];
            })->sortByDesc('created_at');

        return response()->view('admin.operations.integrations', [
            'title' => 'Integrations',
            'description' => 'Connect an external system to your product catalog and outlet stock.',
            'keys' => $keys,
            'secret' => $secret,
        ], $status)->header('Cache-Control', 'no-store, private');
    }
}
