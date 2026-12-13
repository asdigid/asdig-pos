<?php

namespace App\Installation;

use Illuminate\Http\Request;

class WebSetup
{
    public const TOKEN_PATH = 'storage/app/pos-setup.key';

    public static function isAvailable(Request $request): bool
    {
        $keyPath = base_path(self::TOKEN_PATH);
        $envPath = app()->environmentFilePath();

        return $request->isSecure()
            && ! file_exists($envPath)
            && ! is_link($envPath)
            && ! app()->configurationIsCached()
            && blank(config('app.key'))
            && (file_exists($keyPath) || is_link($keyPath));
    }
}
