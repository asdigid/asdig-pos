<?php

namespace App\Http\Middleware;

use App\Http\Controllers\IntegrationController;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCatalogIntegration
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if ($token && preg_match('/^pos_([0-9a-f-]{36})\.([0-9a-f]{64})$/D', $token, $parts)) {
            $value = DB::table('pos_settings')->where('key', IntegrationController::KEY_PREFIX.$parts[1])->value('value');
            $hash = $value ? json_decode($value, true, flags: JSON_THROW_ON_ERROR)['secret_hash'] : null;

            if ($hash && hash_equals($hash, hash('sha256', $parts[2]))) {
                $response = $next($request);
                $response->headers->set('Cache-Control', 'no-store, private');

                return $response;
            }
        }

        return response()->json(['message' => 'A valid integration API key is required.'], 401, [
            'WWW-Authenticate' => 'Bearer',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
