<?php

namespace App\Modules\Core\Services;

use App\Core\Auth\PermissionService;
use App\Core\Modules\ModuleService;
use App\Core\Tenancy\TenantContext;

/**
 * Collects dashboard cards from every enabled module the user may see.
 * Modules contribute cards via ModuleDefinition::dashboardCards(), so a
 * disabled module's cards disappear automatically.
 */
final class DashboardService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ModuleService $modules,
        private readonly PermissionService $permissions,
    ) {
    }

    public function cards(): array
    {
        $tenantId = $this->context->requireTenantId();
        $cards    = [];

        foreach ($this->modules->registry()->all() as $key => $module) {
            if (! $this->modules->isEnabled($key, $tenantId)) {
                continue;
            }
            foreach ($module->dashboardCards() as $card) {
                if (isset($card['permission']) && ! $this->permissions->has($card['permission'])) {
                    continue;
                }
                $resolve = $card['resolve'];
                unset($card['resolve']);
                $cards[] = ['module' => $key, ...$card, 'value' => $resolve()];
            }
        }

        return $cards;
    }
}
