<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Security\Auth;

/**
 * Requires an authenticated, active user and enforces the idle timeout.
 */
final class Authenticate implements Middleware
{
    private const IDLE_TIMEOUT_SECONDS = 7200;

    public function handle(Request $request, callable $next): Response
    {
        $lastActivity = $_SESSION['last_activity'] ?? null;

        if (is_int($lastActivity) && (time() - $lastActivity) > self::IDLE_TIMEOUT_SECONDS) {
            Auth::logout();
        }

        $user = Auth::user();

        if ($user === null) {
            if ($request->expectsJson()) {
                return Response::error('برای دسترسی به این بخش باید وارد شوید.', [], 401);
            }

            return Response::redirect('/login');
        }

        $_SESSION['last_activity'] = time();
        $request->user = $user;

        return $next($request);
    }
}
