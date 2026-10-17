<?php

namespace App\Modules\Resources\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Input;
use App\Modules\Resources\Models\PriceRuleModel;
use App\Modules\Resources\Models\ResourceModel;

final class PriceRuleService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function forResource(string $resourceId): array
    {
        $this->resource($resourceId);

        return array_map([$this, 'present'], (new PriceRuleModel())->where('resource_id', $resourceId)
            ->orderBy('priority', 'desc')->orderBy('created_at')->findAll());
    }

    public function create(string $resourceId, array $data): array
    {
        $this->resource($resourceId);
        $id = (new PriceRuleModel())->create([...$this->columns($data), 'resource_id' => $resourceId]);
        $this->audit->log('price_rule.created', 'resource_price_rule', $id, null, $data);

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $existing = $this->find($id);
        $cols     = $this->columns([...$existing, ...$data]);
        (new PriceRuleModel())->update($id, $cols);
        $this->audit->log('price_rule.updated', 'resource_price_rule', $id, $existing, $cols);

        return $this->find($id);
    }

    public function delete(string $id): void
    {
        $existing = $this->find($id);
        (new PriceRuleModel())->delete($id);
        $this->audit->log('price_rule.deleted', 'resource_price_rule', $id, $existing);
    }

    public function find(string $id): array
    {
        $rule = (new PriceRuleModel())->find($id) ?? throw new NotFoundException('Price rule not found.');
        $this->resource($rule['resource_id']); // branch visibility

        return $this->present($rule);
    }

    private function resource(string $id): array
    {
        return (new ResourceModel())->find($id) ?? throw new NotFoundException('Resource not found.');
    }

    private function columns(array $data): array
    {
        $days = $data['days_of_week'] ?? null;
        if ($days !== null && $days !== []) {
            $days = array_values(array_unique(array_map('intval', (array) $days)));
            if (array_diff($days, range(1, 7)) !== []) {
                throw new ValidationException('Days must be 1 (Mon) to 7 (Sun).', ['days_of_week' => 'Invalid weekday.']);
            }
            sort($days);
        } else {
            $days = null;
        }
        $startsOn = $data['starts_on'] ?? null ?: null;
        $endsOn   = $data['ends_on'] ?? null ?: null;
        if ($startsOn !== null && $endsOn !== null && $endsOn < $startsOn) {
            throw new ValidationException('End date must be after start date.', ['ends_on' => 'Must be after the start date.']);
        }
        if (($data['rule_type'] ?? 'override') === 'override' && (float) $data['value'] < 0) {
            throw new ValidationException('Price cannot be negative.', ['value' => 'Price cannot be negative.']);
        }

        return Input::flags([
            'name'         => trim((string) $data['name']),
            'rule_type'    => $data['rule_type'] ?? 'override',
            'value'        => (float) $data['value'],
            'days_of_week' => $days,
            'starts_on'    => $startsOn,
            'ends_on'      => $endsOn,
            'priority'     => (int) ($data['priority'] ?? 0),
            'is_active'    => $data['is_active'] ?? true,
        ], ['is_active']);
    }

    private function present(array $rule): array
    {
        return [
            ...$rule,
            'value'        => (float) $rule['value'],
            'priority'     => (int) $rule['priority'],
            'is_active'    => (bool) (int) $rule['is_active'],
            'days_of_week' => $rule['days_of_week'] ?: [],
        ];
    }
}
