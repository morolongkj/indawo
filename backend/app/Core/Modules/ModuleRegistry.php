<?php

namespace App\Core\Modules;

use App\Models\FeatureModel;
use App\Models\ModuleModel;
use App\Models\PermissionModel;
use CodeIgniter\Router\RouteCollection;
use Config\Indawo;
use LogicException;

/**
 * In-memory registry of module manifests (code-level truth) plus syncing of
 * the catalog into the database (modules, permissions, features tables).
 */
final class ModuleRegistry
{
    /** @var array<string, ModuleDefinition> */
    private array $modules = [];

    /**
     * @param list<class-string<ModuleDefinition>> $classes
     */
    public function __construct(array $classes)
    {
        foreach ($classes as $class) {
            $module = new $class();
            if (isset($this->modules[$module->key()])) {
                throw new LogicException("Duplicate module key '{$module->key()}'.");
            }
            $this->modules[$module->key()] = $module;
        }

        $this->assertDependencyGraph();
    }

    public static function fromConfig(): self
    {
        return new self(config(Indawo::class)->modules);
    }

    /** @return array<string, ModuleDefinition> */
    public function all(): array
    {
        return $this->modules;
    }

    public function has(string $key): bool
    {
        return isset($this->modules[$key]);
    }

    public function get(string $key): ModuleDefinition
    {
        return $this->modules[$key] ?? throw new LogicException("Unknown module '{$key}'.");
    }

    /** @return list<string> */
    public function coreKeys(): array
    {
        return array_keys(array_filter($this->modules, static fn (ModuleDefinition $m) => $m->isCore()));
    }

    /**
     * Every module that (transitively) requires $key.
     *
     * @return list<string>
     */
    public function dependentsOf(string $key): array
    {
        $result = [];
        $queue  = [$key];
        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($this->modules as $module) {
                if (in_array($current, $module->dependencies(), true) && ! in_array($module->key(), $result, true)) {
                    $result[] = $module->key();
                    $queue[]  = $module->key();
                }
            }
        }

        return $result;
    }

    /**
     * Every module $key (transitively) requires, dependencies first.
     *
     * @return list<string>
     */
    public function dependenciesOf(string $key): array
    {
        $result = [];
        $visit  = function (string $k) use (&$visit, &$result): void {
            foreach ($this->get($k)->dependencies() as $dep) {
                $visit($dep);
                if (! in_array($dep, $result, true)) {
                    $result[] = $dep;
                }
            }
        };
        $visit($key);

        return $result;
    }

    /** Which module owns a permission key, or null if unknown. */
    public function moduleForPermission(string $permission): ?string
    {
        foreach ($this->modules as $module) {
            if (array_key_exists($permission, $module->permissions())) {
                return $module->key();
            }
        }

        return null;
    }

    /**
     * Registers all module routes under /api/v1, wrapped in the right filters.
     */
    public function registerRoutes(RouteCollection $routes): void
    {
        foreach ($this->modules as $module) {
            if ($module->status() === ModuleDefinition::STATUS_PLANNED) {
                continue;
            }
            $key = $module->key();

            $routes->group('api/v1', ['filter' => ['auth', 'tenant', "module:{$key}"]], static function (RouteCollection $routes) use ($module): void {
                $module->routes($routes);
            });

            $routes->group('api/v1/public', ['filter' => ['throttle:public', 'publicTenant', "module:{$key}"]], static function (RouteCollection $routes) use ($module): void {
                $module->publicRoutes($routes);
            });

            $routes->group('api/v1/portal', ['filter' => ['customer', "module:{$key}"]], static function (RouteCollection $routes) use ($module): void {
                $module->portalRoutes($routes);
            });
        }
    }

    /**
     * Writes the catalog to the database. Safe to run repeatedly (deploys).
     * Super-admin choices (e.g. a module globally disabled) are preserved.
     */
    public function sync(): void
    {
        $modules     = new ModuleModel();
        $permissions = new PermissionModel();
        $features    = new FeatureModel();

        foreach ($this->modules as $module) {
            $row = $module->toArray();
            unset($row['status']);
            $existing = $modules->find($module->key());

            $status = match (true) {
                $module->status() === ModuleDefinition::STATUS_PLANNED => ModuleModel::STATUS_PLANNED,
                $existing !== null && $existing['status'] === ModuleModel::STATUS_DISABLED => ModuleModel::STATUS_DISABLED,
                default => ModuleModel::STATUS_ACTIVE,
            };
            $row['status']       = $status;
            $row['is_core']      = $module->isCore() ? 1 : 0;

            if ($existing === null) {
                $modules->insert($row);
            } else {
                $modules->update($module->key(), $row);
            }

            foreach ($module->permissions() as $key => $description) {
                $data = [
                    'permission_key' => $key,
                    'module_key'     => $module->key(),
                    'description'    => $description,
                    'group_name'     => $module->name(),
                ];
                $permissions->find($key) === null ? $permissions->insert($data) : $permissions->update($key, $data);
            }

            foreach ($module->features() as $key => $feature) {
                $data = [
                    'feature_key'     => $key,
                    'module_key'      => $module->key(),
                    'name'            => $feature['name'],
                    'description'     => $feature['description'] ?? '',
                    'default_enabled' => ($feature['default'] ?? false) ? 1 : 0,
                ];
                $features->find($key) === null ? $features->insert($data) : $features->update($key, $data);
            }
        }
    }

    private function assertDependencyGraph(): void
    {
        foreach ($this->modules as $module) {
            foreach ($module->dependencies() as $dep) {
                if (! isset($this->modules[$dep])) {
                    throw new LogicException("Module '{$module->key()}' depends on unknown module '{$dep}'.");
                }
            }
        }

        // Cycle detection (DFS)
        $state = [];
        $walk  = function (string $key, array $path) use (&$walk, &$state): void {
            if (($state[$key] ?? null) === 'done') {
                return;
            }
            if (in_array($key, $path, true)) {
                throw new LogicException('Module dependency cycle: ' . implode(' -> ', [...$path, $key]));
            }
            foreach ($this->modules[$key]->dependencies() as $dep) {
                $walk($dep, [...$path, $key]);
            }
            $state[$key] = 'done';
        };
        foreach (array_keys($this->modules) as $key) {
            $walk($key, []);
        }
    }
}
