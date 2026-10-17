<?php

namespace App\Platform\Controllers;

use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Models\FeatureModel;
use App\Models\ModuleModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Platform-wide module catalog. A super admin can globally disable a module
 * (kill switch) — it then stops working for every tenant.
 */
final class ModulesController extends PlatformController
{
    public function index(): ResponseInterface
    {
        $registry = service('moduleRegistry');
        $rows     = array_column((new ModuleModel())->findAll(), null, 'module_key');
        $out      = [];

        foreach ($registry->all() as $key => $module) {
            $out[] = [
                ...$module->toArray(),
                'availability' => service('moduleService')->globalStatus($key),
                'dependents'   => $registry->dependentsOf($key),
                'permissions'  => array_keys($module->permissions()),
                'features'     => array_keys($module->features()),
                'synced'       => isset($rows[$key]),
            ];
        }

        return $this->ok($out);
    }

    public function update(string $key): ResponseInterface
    {
        $data     = $this->validated(['status' => 'required|in_list[active,disabled]']);
        $registry = service('moduleRegistry');
        if (! $registry->has($key)) {
            throw new NotFoundException("Unknown module '{$key}'.");
        }
        $module = $registry->get($key);
        if ($module->isCore() && $data['status'] === 'disabled') {
            throw new ConflictException('Core modules cannot be disabled.', [], 'MODULE_IS_CORE');
        }
        if ($module->status() === 'planned') {
            throw new ConflictException('This module has not been released yet.', [], 'MODULE_PLANNED');
        }

        $model = new ModuleModel();
        $old   = $model->find($key);
        $model->update($key, ['status' => $data['status']]);
        service('moduleService')->forget();
        service('audit')->log('platform.module_status_changed', 'module', $key, ['status' => $old['status'] ?? null], ['status' => $data['status']], tenantId: null);

        return $this->ok(['module_key' => $key, 'status' => $data['status']], 'Module updated.');
    }

    public function features(): ResponseInterface
    {
        return $this->ok((new FeatureModel())->orderBy('module_key')->orderBy('feature_key')->findAll());
    }
}
