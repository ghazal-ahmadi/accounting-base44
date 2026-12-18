<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Security\Auth;

/**
 * Binds the authenticated user's tenant to the request.
 *
 * Every tenant owned query reads its tenant id from TenantContext, so this
 * guard is the single place where isolation is established.
 */
final class EnsureTenant implements Middleware
{
    public function handle(Request $request, callable $next): Response
    {
        $user = $request->user ?? Auth::user();
        $tenantId = (int) ($user['tenant_id'] ?? 0);

        if ($user === null || $tenantId <= 0) {
            return Response::error('حساب کاربری به هیچ کسب‌وکاری متصل نیست.', [], 403);
        }

        TenantContext::set($tenantId);

        return $next($request);
    }
}
