<?php

use App\Http\Controllers\SetupController;
use App\Http\Middleware\EnsurePosAccountIsEnabled;
use App\Http\Middleware\RedirectToSetup;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Setup runs before the application key and database-backed sessions exist.
            Route::get('/setup', [SetupController::class, 'show'])->name('setup.show');
            Route::post('/setup', [SetupController::class, 'install'])->name('setup.install');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [RedirectToSetup::class], append: [EnsurePosAccountIsEnabled::class]);
        $middleware->trimStrings(except: ['db_password']);
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->is_admin
            ? url('/admin').'/'
            : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
