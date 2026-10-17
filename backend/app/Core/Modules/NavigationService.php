<?php

namespace App\Core\Modules;

use App\Core\Auth\PermissionService;

/**
 * Builds navigation and settings menus from module manifests, keeping only
 * entries whose module is enabled and whose permission the user holds.
 */
final class NavigationService
{
    public function __construct(
        private readonly ModuleService $modules,
        private readonly PermissionService $permissions,
    ) {
    }

    public function navigation(string $tenantId): array
    {
        return $this->collect($tenantId, static fn (ModuleDefinition $m) => $m->navigation());
    }

    public function settingsSections(string $tenantId): array
    {
        return $this->collect($tenantId, static fn (ModuleDefinition $m) => $m->settingsSections());
    }

    private function collect(string $tenantId, callable $extract): array
    {
        $items = [];
        foreach ($this->modules->registry()->all() as $key => $module) {
            if (! $this->modules->isEnabled($key, $tenantId)) {
                continue;
            }
            foreach ($extract($module) as $item) {
                if (isset($item['permission']) && ! $this->permissions->has($item['permission'])) {
                    continue;
                }
                $items[] = ['module' => $key, 'order' => 100, 'section' => 'General', ...$item];
            }
        }
        usort($items, static fn ($a, $b) => $a['order'] <=> $b['order']);

        return $items;
    }
}
