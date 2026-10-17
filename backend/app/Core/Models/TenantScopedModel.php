<?php

namespace App\Core\Models;

use App\Core\Exceptions\TenantScopeException;
use App\Core\Tenancy\TenantContext;

/**
 * Base model for every tenant-owned table.
 *
 * Tenant isolation is enforced here, centrally, at the lowest level that all
 * reads and writes go through:
 *
 *  - every SELECT / COUNT / UPDATE / DELETE gets `WHERE <table>.tenant_id = ?`
 *  - every INSERT gets tenant_id stamped from the context (a mismatching
 *    tenant_id in the payload is rejected, never silently accepted)
 *  - tenant_id can never be changed by an update
 *  - with no tenant in context the model fails closed (throws)
 *
 * Optional branch scoping restricts rows to the branches the current user
 * is assigned to.
 *
 * The only way to operate on another tenant is the explicit forTenant() call,
 * reserved for trusted platform/system code.
 */
abstract class TenantScopedModel extends BaseModel
{
    protected string $tenantColumn = 'tenant_id';

    /** Column holding the branch id for branch-level scoping, or null. */
    protected ?string $branchColumn = null;

    private ?string $explicitTenantId = null;

    protected array $immutableFields = ['id', 'tenant_id'];

    /**
     * Returns a copy of this model bound to an explicit tenant. Use only from
     * trusted system code (platform admin, provisioning, CLI jobs).
     */
    public function forTenant(string $tenantId): static
    {
        $clone                   = clone $this;
        $clone->explicitTenantId = $tenantId;
        $clone->builder          = null;

        return $clone;
    }

    public function currentTenantId(): string
    {
        $tenantId = $this->explicitTenantId ?? service('tenantContext')->tenantId();

        if ($tenantId === null || $tenantId === '') {
            throw new TenantScopeException(
                sprintf('%s accessed without a tenant context.', static::class),
            );
        }

        return $tenantId;
    }

    protected function applyTenantScope(): void
    {
        $builder = $this->builder();
        $builder->where($this->table . '.' . $this->tenantColumn, $this->currentTenantId());

        if ($this->branchColumn !== null && $this->explicitTenantId === null) {
            /** @var TenantContext $context */
            $context   = service('tenantContext');
            $branchIds = $context->branchIds();

            if ($branchIds !== null) {
                // An empty list must match nothing, never everything.
                $builder->whereIn($this->table . '.' . $this->branchColumn, $branchIds === [] ? [''] : $branchIds);
            }
        }
    }

    protected function doFind(bool $singleton, $id = null)
    {
        $this->applyTenantScope();

        return parent::doFind($singleton, $id);
    }

    protected function doFindAll(?int $limit = null, int $offset = 0)
    {
        $this->applyTenantScope();

        return parent::doFindAll($limit, $offset);
    }

    protected function doFirst()
    {
        $this->applyTenantScope();

        return parent::doFirst();
    }

    public function countAllResults(bool $reset = true, bool $test = false)
    {
        $this->applyTenantScope();

        return parent::countAllResults($reset, $test);
    }

    protected function doInsert(array $row)
    {
        return parent::doInsert($this->stampTenant($row));
    }

    protected function doInsertBatch(?array $set = null, ?bool $escape = null, int $batchSize = 100, bool $testing = false)
    {
        $set = array_map(fn (array $row): array => $this->stampTenant($row), $set ?? []);

        return parent::doInsertBatch($set, $escape, $batchSize, $testing);
    }

    protected function doUpdate($id = null, $row = null): bool
    {
        $this->applyTenantScope();

        return parent::doUpdate($id, $row);
    }

    protected function doUpdateBatch(?array $set = null, ?string $index = null, int $batchSize = 100, bool $returnSQL = false)
    {
        throw new TenantScopeException('updateBatch() is not supported on tenant-scoped models.');
    }

    protected function doDelete($id = null, bool $purge = false)
    {
        $this->applyTenantScope();

        return parent::doDelete($id, $purge);
    }

    protected function doPurgeDeleted()
    {
        $this->applyTenantScope();

        return parent::doPurgeDeleted();
    }

    protected function doReplace(?array $row = null, bool $returnSQL = false)
    {
        throw new TenantScopeException('replace() is not supported on tenant-scoped models.');
    }

    public function chunk(int $size, \Closure $userFunc)
    {
        $this->applyTenantScope();

        parent::chunk($size, $userFunc);
    }

    private function stampTenant(array $row): array
    {
        $tenantId = $this->currentTenantId();

        if (isset($row[$this->tenantColumn]) && $row[$this->tenantColumn] !== $tenantId) {
            throw new TenantScopeException('Attempted to write a row for a different tenant.');
        }

        $row[$this->tenantColumn] = $tenantId;

        return $row;
    }
}
