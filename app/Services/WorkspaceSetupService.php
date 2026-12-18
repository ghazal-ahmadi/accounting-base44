<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CashRepository;
use App\Repositories\ExpenseRepository;
use App\Repositories\SettingsRepository;

/**
 * Creates the default records every new workspace needs: company settings,
 * a cash account and the standard expense categories.
 */
final class WorkspaceSetupService
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly CashRepository $cash,
        private readonly ExpenseRepository $expenses
    ) {
    }

    public function initialize(int $tenantId): void
    {
        $this->settings->ensureDefaults($tenantId);
        $this->cash->ensureDefaultAccount($tenantId);
        $this->expenses->ensureDefaultCategories($tenantId);
    }
}
