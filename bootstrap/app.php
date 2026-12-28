<?php

use App\Http\Middleware\EnsureAccountReady;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\RestrictIp;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [SecurityHeaders::class, RestrictIp::class]);
        $middleware->encryptCookies(except: ['menu']);
        $middleware->alias(['ready' => EnsureAccountReady::class, 'admin' => RequireAdmin::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('tickets.index'));
        // Đặt TRUSTED_PROXIES khi chạy sau Nginx/HAProxy để nhận đúng HTTPS và IP.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : explode(',', $proxies));
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->expectsJson());
    })->create();
