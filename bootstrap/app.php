<?php

use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxies = env('TRUSTED_PROXIES');
        if (! empty($trustedProxies)) {
            $middleware->trustProxies(
                at: $trustedProxies === '*' ? '*' : array_filter(array_map('trim', explode(',', $trustedProxies))),
            );
        }

        $middleware->append(SecurityHeadersMiddleware::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'superadmin' => EnsureSuperAdmin::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request) {
            return $request->is('admin*') ? route('admin.login') : route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            $maxSize = ini_get('post_max_size') ?: '8M';
            $message = "Ukuran data/file yang diunggah melebihi batas maksimal server ({$maxSize}). Silakan kompres file atau gunakan ukuran yang lebih kecil.";

            if ($request->is('api/*') || (! $request->header('X-Inertia') && $request->expectsJson())) {
                return response()->json([
                    'status' => false,
                    'message' => $message,
                    'error_code' => 'PAYLOAD_TOO_LARGE',
                ], 413);
            }

            return redirect()->back()->with('error', $message)->withErrors([
                'media_file' => $message,
            ]);
        });
    })->create();
