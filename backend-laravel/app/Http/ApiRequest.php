<?php

namespace App\Http;

use Closure;
use Illuminate\Http\Request;
use JsonException;
use stdClass;

final class ApiRequest
{
    public function handle(Request $request, Closure $next)
    {
        $api = $request->is('api', 'api/*');
        if ($api && !$request->isMethodSafe()) {
            $site = $request->header('Sec-Fetch-Site');
            $origin = $request->header('Origin');
            abort_if(($site !== null && !in_array($site, ['same-origin', 'none'], true))
                || ($origin !== null && $origin !== $request->getSchemeAndHttpHost()), 403, 'Asal permintaan tidak diizinkan.');
        }
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Frame-Options', 'DENY');
        if ($api || $request->is('receipt/*')) $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }

    public static function body(Request $request): stdClass
    {
        $raw = $request->getContent();
        abort_if(strlen($raw) > 1048576, 413, 'Body terlalu besar.');
        try {
            $body = $raw === '' ? new stdClass : json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(400, 'JSON tidak valid.');
        }
        abort_unless($body instanceof stdClass, 400, 'JSON harus berupa objek.');
        return $body;
    }

    public static function list(mixed $value, string $name): array
    {
        abort_unless(is_array($value), 400, "Format $name tidak valid.");
        foreach ($value as $row) abort_unless($row instanceof stdClass, 400, 'Format item tidak valid.');
        return $value;
    }

    public static function text(mixed $value, string $fallback = ''): string
    {
        return is_scalar($value) && $value !== '' && $value !== false && $value !== 0 ? (string) $value : $fallback;
    }

    public static function number(mixed $value): int|float
    {
        if (is_bool($value)) return (int) $value;
        return is_numeric($value) && is_finite((float) $value) ? $value + 0 : 0;
    }
}
