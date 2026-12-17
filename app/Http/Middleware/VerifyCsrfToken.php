<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Security\Csrf;

/**
 * Rejects state changing requests without a valid CSRF token.
 */
final class VerifyCsrfToken implements Middleware
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function handle(Request $request, callable $next): Response
    {
        if (in_array($request->method, self::SAFE_METHODS, true)) {
            return $next($request);
        }

        $token = $request->header('X-CSRF-Token') ?? $request->body['_token'] ?? null;

        if (!Csrf::validate(is_string($token) ? $token : null)) {
            return Response::error('نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.', [], 419);
        }

        return $next($request);
    }
}
