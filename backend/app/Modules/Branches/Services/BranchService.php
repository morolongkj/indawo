<?php

namespace App\Modules\Branches\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Subscriptions\SubscriptionService;
use App\Core\Support\Input;
use App\Core\Support\Paginator;
use App\Core\Tenancy\TenantContext;
use App\Modules\Branches\Models\BranchModel;

final class BranchService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionService $subscriptions,
        private readonly AuditService $audit,
    ) {
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new BranchModel();
        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $model->where('is_active', Input::flag($filters['is_active']));
        }

        return Paginator::paginate($model, $params, ['name', 'code', 'city'], ['name', 'code', 'city', 'created_at'], 'name', self::present(...));
    }

    public function find(string $id): array
    {
        $branch = (new BranchModel())->find($id) ?? throw new NotFoundException('Branch not found.');

        return self::present($branch);
    }

    public function create(array $data): array
    {
        if ($this->context->branchIds() !== null) {
            throw new ForbiddenException('Only users with access to all branches can create branches.');
        }

        $tenantId = $this->context->requireTenantId();
        $this->subscriptions->assertWithinLimit($tenantId, 'branches');
        $data = Input::flags($data, ['is_main', 'is_active']);

        $data['code'] = strtoupper($data['code']);
        $this->assertUniqueCode($data['code']);

        $model = new BranchModel();
        $first = $model->countAllResults() === 0;
        $id    = $model->create([...$data, 'is_main' => $first ? 1 : (int) ($data['is_main'] ?? 0), 'is_active' => (int) ($data['is_active'] ?? 1)]);

        if (! $first && ! empty($data['is_main'])) {
            $this->makeMain($id);
        }

        $this->audit->log('branch.created', 'branch', $id, null, $data);

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $model    = new BranchModel();
        $existing = $model->find($id) ?? throw new NotFoundException('Branch not found.');
        $data     = Input::flags($data, ['is_main', 'is_active']);

        if (isset($data['code'])) {
            $data['code'] = strtoupper($data['code']);
            $this->assertUniqueCode($data['code'], $id);
        }
        if (isset($data['is_active']) && ! $data['is_active'] && (int) $existing['is_main'] === 1) {
            throw new ConflictException('The main branch cannot be deactivated. Make another branch the main branch first.');
        }

        $makeMain = ! empty($data['is_main']) && (int) $existing['is_main'] === 0;
        unset($data['is_main']);

        $model->update($id, $data);
        if ($makeMain) {
            $this->makeMain($id);
        }

        $this->audit->log('branch.updated', 'branch', $id, array_intersect_key($existing, $data), $data);

        return $this->find($id);
    }

    public function delete(string $id): void
    {
        $model  = new BranchModel();
        $branch = $model->find($id) ?? throw new NotFoundException('Branch not found.');

        if ((int) $branch['is_main'] === 1) {
            throw new ConflictException('The main branch cannot be deleted.');
        }

        $model->delete($id);
        $this->audit->log('branch.deleted', 'branch', $id, ['name' => $branch['name'], 'code' => $branch['code']]);
    }

    public static function present(array $branch): array
    {
        $branch['is_main']   = (bool) (int) $branch['is_main'];
        $branch['is_active'] = (bool) (int) $branch['is_active'];
        unset($branch['deleted_at']);

        return $branch;
    }

    private function makeMain(string $id): void
    {
        $model = new BranchModel();
        foreach ($model->where('is_main', 1)->findAll() as $row) {
            if ($row['id'] !== $id) {
                (new BranchModel())->update($row['id'], ['is_main' => 0]);
            }
        }
        (new BranchModel())->update($id, ['is_main' => 1, 'is_active' => 1]);
    }

    private function assertUniqueCode(string $code, ?string $ignoreId = null): void
    {
        $model = (new BranchModel())->withDeleted()->where('code', $code);
        if ($ignoreId !== null) {
            $model->where('id !=', $ignoreId);
        }
        if ($model->countAllResults() > 0) {
            throw new ConflictException('A branch with this code already exists.', ['code' => 'Code is already in use.'], 'BRANCH_CODE_TAKEN');
        }
    }
}
