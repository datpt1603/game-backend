<?php

use App\Http\Middleware\RequireGameAdmin;
use App\Http\Middleware\RequireAdminApiAccess;
use App\Http\Middleware\ResolveGameAndTelegram;
use App\Http\Middleware\SetApiLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Added by EnvKit so shared (public) URLs keep the https scheme and
        // public host. Trusts loopback only (the tunnel/Octane proxy); remove to opt out.
        $middleware->trustProxies(at: ['127.0.0.1', '::1', '::ffff:127.0.0.1']);
        $middleware->alias([
            'tg.game' => ResolveGameAndTelegram::class,
            'tg.admin' => RequireGameAdmin::class,
            'admin.api' => RequireAdminApiAccess::class,
        ]);
        $middleware->appendToGroup('api', SetApiLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Dữ liệu không hợp lệ.',
                    'errors' => $exception->errors(),
                ], 422);
            }

            return null;
        });
        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Bạn thao tác quá nhanh, vui lòng thử lại sau.',
                ], 429);
            }

            return null;
        });
    })->create();
