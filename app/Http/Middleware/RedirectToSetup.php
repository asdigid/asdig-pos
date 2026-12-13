<?php

namespace App\Http\Middleware;

use App\Installation\WebSetup;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectToSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->path() === '/' && ($request->isMethod('GET') || $request->isMethod('HEAD'))
            && WebSetup::isAvailable($request)) {
            return redirect()->route('setup.show')->header('Cache-Control', 'no-store');
        }

        return $next($request);
    }
}
