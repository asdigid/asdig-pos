<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Throwable;

class SetupController extends Controller
{
    private const CONNECTION = 'pos_setup';

    private const TOKEN_PATH = 'storage/app/pos-setup.key';

    public function show(Request $request): Response
    {
        $this->ensureAvailable($request);

        $errors = $this->permissionErrors();

        return $errors ? $this->permissionPage($errors) : $this->page();
    }

    public function install(Request $request): Response
    {
        $this->ensureAvailable($request);

        if ($errors = $this->permissionErrors()) {
            return $this->permissionPage($errors);
        }

        $keyPath = base_path(self::TOKEN_PATH);
        $keyFile = @fopen($keyPath, 'rb');
        abort_if($keyFile === false, 404);

        try {
            if (! flock($keyFile, LOCK_EX | LOCK_NB)) {
                return $this->page(['A setup request is already running. Try again shortly.'], 409);
            }

            $this->ensureAvailable($request);
            if ($errors = $this->permissionErrors()) {
                return $this->permissionPage($errors);
            }

            $token = $request->post('setup_token');
            $key = trim((string) stream_get_contents($keyFile));

            if (strlen($key) !== 64 || ! is_string($token) || ! hash_equals($key, $token)) {
                return $this->page(['Enter the setup token printed on the server.'], 403);
            }

            $validator = Validator::make($request->post(), [
                'app_url' => ['required', 'string', 'max:255', 'url:https', 'regex:~^https://[^/?#@]+(?:/[^?#]*)?$~iD'],
                'database' => ['required', 'in:sqlite,mysql'],
                'db_host' => ['exclude_unless:database,mysql', 'required', 'string', 'max:255', 'regex:/\A[a-zA-Z0-9.:-]+\z/'],
                'db_port' => ['exclude_unless:database,mysql', 'required', 'integer', 'between:1,65535'],
                'db_name' => ['exclude_unless:database,mysql', 'required', 'string', 'max:64', 'regex:/\A[a-zA-Z0-9_-]+\z/'],
                'db_user' => ['exclude_unless:database,mysql', 'required', 'string', 'max:128', 'not_regex:/[\x00\r\n]/'],
                'db_password' => ['exclude_unless:database,mysql', 'nullable', 'string', 'max:1024', 'not_regex:/[\x00\r\n]/'],
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:254'],
                'password' => ['required', 'string', 'confirmed', Password::min(12)],
            ]);

            if ($validator->fails()) {
                return $this->page($validator->errors()->all(), 422);
            }

            $input = $validator->validated();
            if (strlen($input['password']) > 72 || str_contains($input['password'], "\0")) {
                return $this->page(['Use an administrator password of at most 72 bytes without null characters.'], 422);
            }

            if (! extension_loaded('pdo_'.$input['database'])) {
                return $this->page(['Enable the PHP PDO extension for the selected database and try again.'], 422);
            }

            if ($input['database'] === 'sqlite' && ($errors = $this->sqlitePermissionErrors())) {
                return $this->permissionPage($errors);
            }

            return $this->complete($input, $keyPath);
        } finally {
            fclose($keyFile);
        }
    }

    private function ensureAvailable(Request $request): void
    {
        $keyPath = base_path(self::TOKEN_PATH);
        abort_unless(
            $request->isSecure()
            && ! file_exists(app()->environmentFilePath())
            && ! is_link(app()->environmentFilePath())
            && ! app()->configurationIsCached()
            && blank(config('app.key'))
            && (file_exists($keyPath) || is_link($keyPath)),
            404,
        );
    }

    private function permissionErrors(): array
    {
        $errors = [];
        foreach (['.', 'bootstrap/cache', 'storage/app', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $directory) {
            $path = base_path($directory);
            if (! is_dir($path) || ! is_writable($path) || ! is_executable($path)) {
                $errors[] = "The PHP process needs write and traversal access to $directory/.";
            }
        }

        if (! is_readable(base_path('.env.example'))) {
            $errors[] = 'The PHP process needs read access to .env.example.';
        }

        $keyPath = base_path(self::TOKEN_PATH);
        if (! $this->hasPrivateMode($keyPath, [0400, 0440, 0600, 0640]) || ! is_readable($keyPath)) {
            $errors[] = 'Keep '.self::TOKEN_PATH.' as a regular file with mode 600 or 640 and readable by PHP.';
        }

        return $errors;
    }

    private function sqlitePermissionErrors(): array
    {
        $errors = [];
        if (! is_dir(database_path()) || ! is_writable(database_path()) || ! is_executable(database_path())) {
            $errors[] = 'SQLite needs the PHP process to have write and traversal access to database/.';
        }

        foreach (['database.sqlite', 'database.sqlite-journal', 'database.sqlite-wal', 'database.sqlite-shm'] as $file) {
            $path = database_path($file);
            if ((file_exists($path) || is_link($path))
                && (! $this->hasPrivateMode($path, [0600, 0640, 0660]) || ! is_readable($path) || ! is_writable($path))) {
                $errors[] = "Keep database/$file private (600 or restricted-group 660), readable and writable by PHP.";
            }
        }

        return $errors;
    }

    private function hasPrivateMode(string $path, array $allowed): bool
    {
        clearstatcache(true, $path);
        if (is_link($path) || ! is_file($path)) {
            return false;
        }

        $mode = @fileperms($path);

        return $mode !== false && in_array($mode & 07777, $allowed, true);
    }

    private function permissionPage(array $errors): Response
    {
        return response("ASDIG POS setup needs permission changes.\n\n".implode("\n", $errors)."\n", 503, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function complete(array $input, string $keyPath): Response
    {
        $envPath = app()->environmentFilePath();
        $directory = dirname($envPath);
        $pending = is_writable($directory) ? @tempnam($directory, '.env.install-') : false;

        if ($pending === false || dirname($pending) !== $directory) {
            if ($pending !== false) {
                @unlink($pending);
            }

            return $this->page(['The PHP process needs permission to create the application .env file.'], 500);
        }

        $published = false;

        try {
            if (! chmod($pending, 0600)) {
                return $this->page(['Could not set private permissions on .env.'], 500);
            }

            $environment = $this->environment($input);
            if (file_put_contents($pending, $environment) !== strlen($environment)) {
                return $this->page(['Could not save the application settings. Check the project folder permissions.'], 500);
            }

            $connection = $this->connect($input);
            if ($this->hasUsers($connection)) {
                return $this->page(['This database already has users. Choose a fresh database for setup.'], 409);
            }

            if (Artisan::call('migrate', ['--database' => self::CONNECTION, '--force' => true, '--no-interaction' => true]) !== 0) {
                return $this->page(['Migrations failed. Check the selected database and its permissions, then try again.'], 500);
            }

            $connection->transaction(function () use ($connection, $input, $pending, $envPath, &$published): void {
                abort_if($this->hasUsers($connection), 409);

                $user = new User([
                    'name' => $input['name'],
                    'email' => $input['email'],
                    'password' => Hash::make($input['password']),
                ]);
                $user->setConnection(self::CONNECTION);
                $user->is_admin = true;
                $user->save();

                // Publish atomically and refuse to overwrite settings created by another installer.
                $published = @link($pending, $envPath);
                abort_unless($published, 500);
            });
        } catch (Throwable) {
            if ($published) {
                @unlink($envPath);
            }

            return $this->page(['Setup could not finish. Check the database details and file permissions, then try again.'], 500);
        } finally {
            DB::purge(self::CONNECTION);
            @unlink($pending);
        }

        @unlink($keyPath);

        return $this->page(complete: true);
    }

    private function connect(array $input): Connection
    {
        $driver = $input['database'];
        $settings = config("database.connections.$driver");
        $settings['url'] = null;

        if ($driver === 'sqlite') {
            $path = database_path('database.sqlite');
            abort_if(is_link($path), 500);
            if (! file_exists($path)) {
                $file = fopen($path, 'xb');
                abort_if($file === false, 500);
                fclose($file);
                abort_unless(chmod($path, 0600), 500);
            }
            $settings['database'] = $path;
        } else {
            $settings = array_replace($settings, [
                'host' => $input['db_host'],
                'port' => $input['db_port'],
                'database' => $input['db_name'],
                'username' => $input['db_user'],
                'password' => $input['db_password'] ?? '',
                'unix_socket' => '',
            ]);
        }

        config(['database.connections.'.self::CONNECTION => $settings]);

        return DB::connection(self::CONNECTION);
    }

    private function hasUsers(Connection $connection): bool
    {
        return $connection->getSchemaBuilder()->hasTable('users') && $connection->table('users')->exists();
    }

    private function environment(array $input): string
    {
        $settings = [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_URL' => rtrim($input['app_url'], '/'),
            'DB_CONNECTION' => $input['database'],
            'SESSION_SECURE_COOKIE' => 'true',
        ];

        if ($input['database'] === 'mysql') {
            $settings += [
                'DB_HOST' => $input['db_host'],
                'DB_PORT' => (string) $input['db_port'],
                'DB_DATABASE' => $input['db_name'],
                'DB_USERNAME' => $input['db_user'],
                'DB_PASSWORD' => $input['db_password'] ?? '',
            ];
        }

        $template = file_get_contents(base_path('.env.example'));
        abort_if($template === false, 500);

        foreach ($settings as $name => $value) {
            $template = preg_replace('/^'.preg_quote($name, '/').'=.*\R/m', '', $template);
            $encoded = addcslashes($value, "\\\"$\r\n");
            $template .= "\n$name=\"$encoded\"\n";
        }

        return $template;
    }

    private function page(array $errors = [], int $status = 200, bool $complete = false): Response
    {
        return response()->view('setup', compact('errors', 'complete'), $status)
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Frame-Options', 'DENY');
    }
}
