<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            \App\Http\Middleware\VerifyLicense::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'speedtest/*',
        ]);
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'job_function' => \App\Http\Middleware\JobFunctionMiddleware::class,
            'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
            'radius.nas_secret' => \App\Http\Middleware\Radius\VerifyNasSecret::class,
            'verify.license' => \App\Http\Middleware\VerifyLicense::class,
            'workforce.checked_in' => \App\Http\Middleware\EnsureWorkforceCheckedIn::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return response()->json([
                    'message' => 'Sesi Anda telah berakhir. Silakan muat ulang halaman.',
                    'csrf' => $request->hasSession() ? $request->session()->token() : null,
                ], 419);
            }

            if ($request->hasSession()) {
                $request->session()->regenerateToken();
            }

            $message = 'Sesi Anda telah berakhir karena tidak aktif terlalu lama. Silakan coba lagi.';
            $safeInput = $request->except(['password', 'password_confirmation', 'current_password', '_token']);

            if ($request->is('logout')) {
                return redirect()->route('home')->with('warning', $message);
            }

            if ($request->is('login')) {
                $targetRoute = $request->input('login_type') === 'customer' ? 'customer.login' : 'login';
                return redirect()->route($targetRoute)
                    ->withInput($safeInput)
                    ->with('warning', $message);
            }

            $previous = url()->previous();
            if (!$previous || $previous === $request->fullUrl()) {
                return redirect()->route('login')
                    ->withInput($safeInput)
                    ->with('warning', $message);
            }

            return redirect()->to($previous)
                ->withInput($safeInput)
                ->with('warning', $message);
        });
    })->create();

// Override the package manifest path to storage/framework/cache
$app->instance('path.packages', $app->storagePath('framework/cache'));

return $app;
