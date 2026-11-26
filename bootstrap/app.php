<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureBusinessMember;
use App\Http\Middleware\EnsurePanelAbility;
use App\Http\Middleware\EnsureRealAccount;
use App\Http\Middleware\EnsureVerifiedStudent;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\SharePanel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'panel' => EnsureBusinessMember::class,
            'panel.can' => EnsurePanelAbility::class,
            'panel.2fa' => RequireTwoFactor::class,
            'panel.share' => SharePanel::class,
            'real' => EnsureRealAccount::class,
            'admin' => EnsureAdmin::class,
            'student' => EnsureVerifiedStudent::class,
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // API appky odpovedá vždy JSON‑om, aj keď klient nepošle hlavičku Accept.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // Priveľa pokusov: v Inertia formulároch ukážeme zrozumiteľnú chybu namiesto holej stránky 429.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! $request->header('X-Inertia')) {
                return null;
            }
            $seconds = (int) ($e->getHeaders()['Retry-After'] ?? 60);

            return back()->withErrors(['throttle' => "Priveľa pokusov za krátky čas. Skúste to znova o {$seconds} s."]);
        });
    })->create();
