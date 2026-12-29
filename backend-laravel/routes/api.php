<?php

use App\Http\AuthController;
use App\Http\InventoryController;
use App\Http\SalesController;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->group(function () {
    Route::get('health', fn () => config('wartin.demo') ? ['ok' => true, 'demo' => true] : ['ok' => true]);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);
    Route::post('change-password', [AuthController::class, 'changePassword']);
    Route::get('users', [AuthController::class, 'index']);
    Route::post('users', [AuthController::class, 'create']);
    Route::post('users/{id}', [AuthController::class, 'update'])->whereNumber('id');
    Route::post('users/{id}/toggle', [AuthController::class, 'toggle'])->whereNumber('id');

    Route::get('bootstrap', [InventoryController::class, 'bootstrap']);
    Route::put('collection/{name}', [InventoryController::class, 'saveCollection']);
    Route::post('products/{id}/availability', [InventoryController::class, 'availability'])->whereNumber('id');
    Route::put('opname', [InventoryController::class, 'opname']);
    Route::get('settings', [InventoryController::class, 'getSettings']);
    Route::put('settings', [InventoryController::class, 'putSettings']);

    Route::post('transactions', [SalesController::class, 'create']);
    Route::post('transactions/{id}/status', [SalesController::class, 'status']);
    Route::get('transactions/{id}/receipt', [SalesController::class, 'receipt']);
    Route::get('summary', [SalesController::class, 'summary']);
    Route::get('finance', [SalesController::class, 'finance']);
});

Route::get('receipt/{id}', [SalesController::class, 'print']);

Route::get('{asset?}', function (string $asset = '') {
    $dist = realpath(base_path('../dist'));
    if (!$dist || !is_file($dist.'/index.html')) return response('Belum ada build. Jalankan: npm run build', 503);
    $file = $asset === '' ? false : realpath($dist.DIRECTORY_SEPARATOR.$asset);
    if (!$file || !str_starts_with($file, $dist.DIRECTORY_SEPARATOR) || !is_file($file)) $file = $dist.'/index.html';
    $types = ['html' => 'text/html; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'css' => 'text/css; charset=utf-8',
        'webmanifest' => 'application/manifest+json', 'svg' => 'image/svg+xml', 'webp' => 'image/webp', 'json' => 'application/json'];
    return response()->file($file, [
        'Content-Type' => $types[pathinfo($file, PATHINFO_EXTENSION)] ?? mime_content_type($file) ?: 'application/octet-stream',
        'Cache-Control' => 'no-cache',
        'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: https:; connect-src 'self'; object-src 'none'; frame-ancestors 'none'",
    ]);
})->where('asset', '(?!(?:api|receipt)(?:/|$)).*')->fallback();
