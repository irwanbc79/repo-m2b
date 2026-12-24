<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        /*
        |--------------------------------------------------------------------------
        | ROUTING CONFIGURATION (Laravel 11/12)
        |--------------------------------------------------------------------------
        | Semua route WEB harus didaftarkan di sini.
        | File tambahan (cashier.php) WAJIB dimasukkan agar ter-load.
        */
        web: [
            __DIR__ . '/../routes/web.php',
            __DIR__ . '/../routes/cashier.php',
            __DIR__ . '/../routes/mobile.php',
        ],

        api: __DIR__ . '/../routes/api.php',

        commands: __DIR__ . '/../routes/console.php',

        health: '/up',
    )

    ->withMiddleware(function (Middleware $middleware) {
        /*
        |--------------------------------------------------------------------------
        | SANCTUM API MIDDLEWARE (Laravel 11/12)
        |--------------------------------------------------------------------------
        */
        $middleware->statefulApi();

        /*
        |--------------------------------------------------------------------------
        | CORS — izinkan Flutter app dari semua origin
        |--------------------------------------------------------------------------
        */
        $middleware->api(prepend: [
            \Illuminate\Http\Middleware\HandleCors::class,
        ]);

        /*
        |--------------------------------------------------------------------------
        | MIDDLEWARE ALIAS (Laravel 11/12)
        |--------------------------------------------------------------------------
        | Pengganti Kernel.php (yang sudah tidak ada)
        */
        $middleware->alias([
            'admin'          => \App\Http\Middleware\AdminMiddleware::class,
            'permission'     => \App\Http\Middleware\PermissionMiddleware::class,
            'customer'       => \App\Http\Middleware\CustomerMiddleware::class,
            'field_uploader' => \App\Http\Middleware\FieldUploaderMiddleware::class,
            'account_active' => \App\Http\Middleware\EnsureAccountIsActive::class,
        ]);

        /*
        |--------------------------------------------------------------------------
        | LITESPEED CACHE — disable caching for Livewire endpoints
        |--------------------------------------------------------------------------
        */
        $middleware->web(append: [
            \App\Http\Middleware\DisableLivewireCache::class,
        ]);
    })

    ->withExceptions(function (Exceptions $exceptions) {
        // Tangani GET /livewire/update atau /lw-update yang di-cache oleh LiteSpeed
        $exceptions->render(function (
            \Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException $e,
            \Illuminate\Http\Request $request
        ) {
            if (($request->is('livewire/*') || $request->is('lw-update')) && $request->isMethod('get')) {
                return redirect('/admin/dashboard');
            }
        });

        // Tangani 419 Page Expired (CSRF stale di mobile/PWA/LiteSpeed) agar tidak buntu di layar hitam
        $exceptions->render(function (
            \Illuminate\Session\TokenMismatchException $e,
            \Illuminate\Http\Request $request
        ) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sesi halaman kedaluwarsa, silakan muat ulang.'], 419);
            }

            $target = $request->is('login') || $request->is('logout')
                ? route('login')
                : url()->previous();

            return redirect($target)
                ->withInput($request->except(['password', '_token']))
                ->with('status', 'Sesi halaman diperbarui otomatis. Silakan ulangi sekali lagi.');
        });

        $exceptions->render(function (
            \Symfony\Component\HttpKernel\Exception\HttpException $e,
            \Illuminate\Http\Request $request
        ) {
            if ($e->getStatusCode() === 419 && !$request->expectsJson()) {
                $target = $request->is('login') || $request->is('logout')
                    ? route('login')
                    : url()->previous();

                return redirect($target)
                    ->withInput($request->except(['password', '_token']))
                    ->with('status', 'Sesi halaman diperbarui otomatis. Silakan ulangi sekali lagi.');
            }
        });
    })

    ->create();
