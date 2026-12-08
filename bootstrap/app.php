<?php

use Illuminate\Foundation\Application;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Exceptions\InvalidStatusTransitionException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        // Browser visitors to the dashboard go to its login page. The API keeps answering with JSON.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson() ? null : route('admin.login'),
        );
        $middleware->redirectUsersTo(fn () => route('admin.queue'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (!$request->is('api/*')) return null;
            
            return response()->json([
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'Data yang dikirim belum sesuai.',
                    'details' => $exception->errors(),
                    'request_id' => (string) Str::uuid(),
                ],
            ], $exception->status);
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
           if (!$request->is('api/*')) return null;

            return response()->json([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Silakan login terlebih dahulu.',
                    'request_id' => (string) Str::uuid(),
                ],
            ], 401);
        });

        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) {
            if (!$request->is('api/*')) return null;

            return response()->json([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Kamu tidak memiliki izin untuk melakukan tindakan ini.',
                    'request_id' => (string) Str::uuid(),
                ],
            ], 403);
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if (!$request->is('api/*')) return null;

            return response()->json([
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => 'Data tidak ditemukan.',
                    'request_id' => (string) Str::uuid(),
                ],
            ], 404);
        });

        $exceptions->render(function (TooManyRequestsHttpException $exception, Request $request) {
            if (!$request->is('api/*')) return null;

            return response()->json([
                'error' => [
                    'code' => 'RATE_LIMITED',
                    'message' => 'Terlalu banyak percobaan. Coba lagi beberapa saat lagi.',
                    'request_id' => (string) Str::uuid(),
                ],
            ], 429, $exception->getHeaders());
        });

        $exceptions->render(function (ConflictHttpException $exception, Request $request) {
            if (!$request->is('api/*')) return null;

            return response()->json([
                'error' => [
                    'code' => $exception instanceof InvalidStatusTransitionException
                    ? 'INVALID_STATUS_TRANSITION'
                    : 'VERSION_CONFLICT',
                    'message' => $exception->getMessage(),
                    'request_id' => (string) Str::uuid(),
                ],
            ], 409);
        });
        
    })->create();
