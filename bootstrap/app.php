<?php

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
        $middleware->trustProxies(at: '*');
        $middleware->append(\App\Http\Middleware\SecurityHeadersMiddleware::class);
        $middleware->redirectGuestsTo(fn (Request $request): string => str_contains($request->path(), 'servicio-social')
            ? '/servicio-social/login'
            : '/admin/login');
        $middleware->alias([
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Reportar errores no controlados a Sentry solo cuando SENTRY_DSN está configurado
        $exceptions->reportable(static function (\Throwable $e): void {
            if (! filled(config('sentry.dsn'))) {
                return;
            }

            if (auth()->check()) {
                $user = auth()->user();
                \Sentry\Laravel\Integration::configureScope(static function (\Sentry\State\Scope $scope) use ($user): void {
                    $scope->setUser([
                        'id' => $user?->getAuthIdentifier(),
                        'email' => $user?->email,
                        'tipo' => $user?->tipo_usuario,
                    ]);
                });
            }

            \Sentry\Laravel\Integration::captureUnhandledException($e);
        });
    })->create();
