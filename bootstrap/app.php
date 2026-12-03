<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api', 'api/*')) {
                return null;
            }

            $status = match (true) {
                $exception instanceof ValidationException => $exception->status,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };
            $message = match ($status) {
                403 => 'Akses dibatasi ke lingkungan pengujian lokal.',
                404 => 'Akun atau endpoint tidak ditemukan.',
                422 => 'Parameter tidak valid atau filter akun ambigu.',
                default => $status >= 500 ? 'Terjadi kesalahan server.' : 'Permintaan tidak dapat diproses.',
            };
            $body = ['success' => false, 'message' => $message, 'data' => null];
            if ($exception instanceof ValidationException) {
                $body['meta'] = ['errors' => $exception->errors()];
            }

            return response()->json($body, $status, $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : []);
        });
    })->create();
