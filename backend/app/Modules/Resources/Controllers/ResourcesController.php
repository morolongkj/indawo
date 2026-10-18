<?php

namespace App\Modules\Resources\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Resources\Models\ResourceModel;
use App\Modules\Resources\Services\PriceRuleService;
use App\Modules\Resources\Services\ResourceService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Indawo;

final class ResourcesController extends ApiController
{
    private function rules(bool $create): array
    {
        $req = $create ? 'required' : 'permit_empty';

        return [
            'branch_id'         => "{$req}|is_uuid",
            'resource_type_id'  => "{$req}|is_uuid",
            'name'              => "{$req}|string|min_length[2]|max_length[150]",
            'code'              => "{$req}|alpha_dash|max_length[30]",
            'description'       => 'permit_empty|string|max_length[5000]',
            'capacity'          => 'permit_empty|is_natural',
            'quantity'          => 'permit_empty|is_natural_no_zero|less_than_equal_to[100000]',
            'booking_mode'      => 'permit_empty|in_list[' . implode(',', ResourceModel::BOOKING_MODES) . ']',
            'status'            => 'permit_empty|in_list[' . implode(',', ResourceModel::STATUSES) . ']',
            'price'             => 'permit_empty|decimal|greater_than_equal_to[0]',
            'currency'          => 'permit_empty|alpha|exact_length[3]',
            'deposit'           => 'permit_empty|decimal|greater_than_equal_to[0]',
            'minimum_duration'  => 'permit_empty|is_natural',
            'maximum_duration'  => 'permit_empty|is_natural',
            'buffer_before'     => 'permit_empty|is_natural|less_than_equal_to[1440]',
            'buffer_after'      => 'permit_empty|is_natural|less_than_equal_to[1440]',
            'check_in_time'     => 'permit_empty|regex_match[/^([01]\d|2[0-3]):[0-5]\d$/]',
            'check_out_time'    => 'permit_empty|regex_match[/^([01]\d|2[0-3]):[0-5]\d$/]',
            'operating_hours'   => 'permit_empty',
            'publicly_bookable' => 'permit_empty|bool_like',
            'requires_approval' => 'permit_empty|bool_like',
            'attributes'        => 'permit_empty|is_array_value',
            'configuration'     => 'permit_empty|is_array_value',
            'amenity_ids'       => 'permit_empty|uuid_list',
            'sort_order'        => 'permit_empty|integer',
        ];
    }

    private function service(): ResourceService
    {
        return new ResourceService($this->context(), service('audit'));
    }

    public function index(): ResponseInterface
    {
        $filters = array_intersect_key($this->request->getGet() ?? [], array_flip(['branch_id', 'resource_type_id', 'status', 'booking_mode', 'publicly_bookable']));

        return $this->paginated($this->service()->paginate($this->listParams(), $filters));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->service()->find($id));
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->service()->create($this->validated($this->rules(true))), 'Resource created.');
    }

    public function update(string $id): ResponseInterface
    {
        return $this->ok($this->service()->update($id, $this->validated($this->rules(false))), 'Resource updated.');
    }

    public function delete(string $id): ResponseInterface
    {
        $this->service()->delete($id);

        return $this->ok(null, 'Resource deleted.');
    }

    public function addImage(string $id): ResponseInterface
    {
        return $this->ok(
            $this->service()->addImage($id, $this->request->getFile('image'), config(Indawo::class)->maxBrandingUploadKb * 2),
            'Image uploaded.',
        );
    }

    public function removeImage(string $id, string $index): ResponseInterface
    {
        return $this->ok($this->service()->removeImage($id, (int) $index), 'Image removed.');
    }

    public function reorderImages(string $id): ResponseInterface
    {
        return $this->ok($this->service()->reorderImages($id, $this->input()['order'] ?? null), 'Image order saved.');
    }

    // ---- price rules ----

    private const RULE_RULES = [
        'name'         => 'required|string|max_length[100]',
        'rule_type'    => 'permit_empty|in_list[override,percentage]',
        'value'        => 'required|decimal',
        'days_of_week' => 'permit_empty|is_array_value',
        'starts_on'    => 'permit_empty|valid_date[Y-m-d]',
        'ends_on'      => 'permit_empty|valid_date[Y-m-d]',
        'priority'     => 'permit_empty|integer',
        'is_active'    => 'permit_empty|bool_like',
    ];

    public function priceRules(string $id): ResponseInterface
    {
        return $this->ok((new PriceRuleService(service('audit')))->forResource($id));
    }

    public function createPriceRule(string $id): ResponseInterface
    {
        return $this->created((new PriceRuleService(service('audit')))->create($id, $this->validated(self::RULE_RULES)), 'Price rule created.');
    }

    public function updatePriceRule(string $ruleId): ResponseInterface
    {
        $rules = array_map(static fn ($r) => str_replace('required|', 'permit_empty|', $r), self::RULE_RULES);

        return $this->ok((new PriceRuleService(service('audit')))->update($ruleId, $this->validated($rules)), 'Price rule updated.');
    }

    public function deletePriceRule(string $ruleId): ResponseInterface
    {
        (new PriceRuleService(service('audit')))->delete($ruleId);

        return $this->ok(null, 'Price rule deleted.');
    }
}
