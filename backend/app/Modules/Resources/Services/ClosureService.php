<?php

namespace App\Modules\Resources\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Tenancy\TenantContext;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Resources\Availability\Window;
use App\Modules\Resources\Models\ClosureModel;
use App\Modules\Resources\Models\ResourceModel;

/**
 * Blackouts, maintenance windows and closures for a resource, a branch or
 * the whole organisation.
 */
final class ClosureService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {
    }

    public function list(array $filters): array
    {
        $model = new ClosureModel();
        if (! empty($filters['resource_id'])) {
            $resource = (new ResourceModel())->find($filters['resource_id']) ?? throw new NotFoundException('Resource not found.');
            // Everything that affects the resource: its own, its branch's and organisation-wide closures.
            $model->groupStart()
                ->where('resource_id', $resource['id'])
                ->orGroupStart()->where('resource_id', null)->where('branch_id', $resource['branch_id'])->groupEnd()
                ->orGroupStart()->where('resource_id', null)->where('branch_id', null)->groupEnd()
                ->groupEnd();
        }
        if (! empty($filters['branch_id'])) {
            $model->where('branch_id', $filters['branch_id']);
        }
        if (! empty($filters['type'])) {
            $model->where('type', $filters['type']);
        }
        if (! empty($filters['from'])) {
            $model->where('ends_at >', Window::parse($filters['from'], 'from')->format(Window::FORMAT));
        }
        if (! empty($filters['to'])) {
            $model->where('starts_at <', Window::parse($filters['to'], 'to')->modify('+1 day')->format(Window::FORMAT));
        }
        $this->applyBranchVisibility($model);

        return array_map([$this, 'present'], $model->orderBy('starts_at')->findAll(500));
    }

    public function create(array $data): array
    {
        $row = $this->normalise($data);
        $id  = (new ClosureModel())->create([...$row, 'created_by' => $this->context->userId()]);
        $this->audit->log('closure.created', 'resource_closure', $id, null, $row);

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $existing = $this->find($id);
        $row      = $this->normalise([...$existing, ...$data]);
        (new ClosureModel())->update($id, $row);
        $this->audit->log('closure.updated', 'resource_closure', $id, array_intersect_key($existing, $row), $row);

        return $this->find($id);
    }

    public function delete(string $id): void
    {
        $existing = $this->find($id);
        (new ClosureModel())->delete($id);
        $this->audit->log('closure.deleted', 'resource_closure', $id, $existing);
    }

    public function find(string $id): array
    {
        $model = new ClosureModel();
        $this->applyBranchVisibility($model);

        return $this->present($model->find($id) ?? throw new NotFoundException('Closure not found.'));
    }

    private function normalise(array $data): array
    {
        $start = Window::parse((string) $data['starts_at'], 'starts_at');
        $end   = Window::parse((string) $data['ends_at'], 'ends_at');
        if (strlen(trim((string) $data['ends_at'])) === 10) {
            $end = $end->modify('+1 day'); // a date-only end means "through that day"
        }
        if ($end <= $start) {
            throw new ValidationException('The end must be after the start.', ['ends_at' => 'The end must be after the start.']);
        }

        $resourceId = $data['resource_id'] ?? null ?: null;
        $branchId   = $data['branch_id'] ?? null ?: null;

        if ($resourceId !== null) {
            $resource = (new ResourceModel())->find($resourceId) ?? throw new ValidationException('Unknown resource.', ['resource_id' => 'Unknown resource.']);
            $branchId = $resource['branch_id'];
        } elseif ($branchId !== null) {
            if (! $this->context->canAccessBranch($branchId) || (new BranchModel())->find($branchId) === null) {
                throw new ValidationException('Unknown branch.', ['branch_id' => 'Unknown branch.']);
            }
        } elseif ($this->context->branchIds() !== null) {
            throw new ForbiddenException('Only users with access to all branches can close the whole organisation.');
        }

        $quantity = $data['quantity'] ?? null;

        return [
            'resource_id' => $resourceId,
            'branch_id'   => $branchId,
            'type'        => $data['type'] ?? 'blackout',
            'title'       => trim((string) $data['title']),
            'starts_at'   => $start->format(Window::FORMAT),
            'ends_at'     => $end->format(Window::FORMAT),
            'quantity'    => $quantity === null || $quantity === '' ? null : max(1, (int) $quantity),
            'notes'       => $data['notes'] ?? null,
        ];
    }

    private function applyBranchVisibility(ClosureModel $model): void
    {
        $branches = $this->context->branchIds();
        if ($branches === null) {
            return;
        }
        $model->groupStart()->where('branch_id', null)->orWhereIn('branch_id', $branches === [] ? [''] : $branches)->groupEnd();
    }

    private function present(array $row): array
    {
        return [...$row, 'quantity' => $row['quantity'] === null ? null : (int) $row['quantity']];
    }
}
