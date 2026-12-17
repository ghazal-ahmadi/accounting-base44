<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Repositories\UserRepository;
use App\Security\Auth;
use App\Security\Permissions;

/**
 * Dashboard data endpoints. Every figure is read from the database scoped to
 * the caller's tenant — nothing is hardcoded.
 */
final class DashboardController
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    public function summary(Request $request): Response
    {
        $user = $request->user ?? Auth::user();
        $tenantId = TenantContext::id();

        $data = [
            'tenant' => [
                'id' => $tenantId,
                'name' => $user['tenant_name'] ?? null,
            ],
            'user' => [
                'name' => $user['name'] ?? null,
                'role' => $user['role'] ?? null,
            ],
        ];

        if (Permissions::allows((string) ($user['role'] ?? ''), 'user.view')) {
            $data['users_count'] = $this->users->countByTenant($tenantId);
        }

        return Response::success('آمار داشبورد.', $data);
    }
}
