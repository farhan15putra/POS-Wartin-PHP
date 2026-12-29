<?php

use App\Http\ApiRequest;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(using: fn () => require base_path('routes/api.php'), commands: __DIR__.'/../routes/console.php')
    ->withMiddleware(fn (Middleware $middleware) => $middleware->append(ApiRequest::class))
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (Throwable $error, Request $request) {
            if (!$request->is('api', 'api/*', 'receipt/*')) return null;
            $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;
            $message = match ($status) {
                404 => $error->getMessage() ?: 'Endpoint tidak ditemukan.',
                405 => 'Metode tidak diizinkan.',
                413 => 'Body terlalu besar.',
                default => $status < 500 ? $error->getMessage() : 'Kesalahan server.',
            };
            return response()->json(['error' => $message], $status, [
                'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff',
                ...($error instanceof HttpExceptionInterface ? $error->getHeaders() : []),
            ]);
        });
    })->create();
