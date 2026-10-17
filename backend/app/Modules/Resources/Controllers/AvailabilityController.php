<?php

namespace App\Modules\Resources\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Resources\Services\AvailabilityService;
use App\Modules\Resources\Services\PricingService;
use CodeIgniter\HTTP\ResponseInterface;

final class AvailabilityController extends ApiController
{
    private const RANGE = [
        'resource_id' => 'required|is_uuid',
        'start'       => 'required|string|max_length[19]',
        'end'         => 'required|string|max_length[19]',
        'quantity'    => 'permit_empty|is_natural_no_zero',
    ];

    private function availability(): AvailabilityService
    {
        return new AvailabilityService($this->context(), service('moduleService'));
    }

    public function check(): ResponseInterface
    {
        $data   = $this->validated(self::RANGE);
        $result = $this->availability()->check($data['resource_id'], $data['start'], $data['end'], (int) ($data['quantity'] ?? 1));

        return $this->ok($result->toArray());
    }

    public function series(): ResponseInterface
    {
        $data = $this->validated([...self::RANGE, 'recurrence' => 'required|is_array_value']);

        return $this->ok($this->availability()->checkSeries(
            $data['resource_id'],
            $data['start'],
            $data['end'],
            $data['recurrence'],
            (int) ($data['quantity'] ?? 1),
        ));
    }

    public function slots(): ResponseInterface
    {
        $data = $this->validated([
            'resource_id' => 'required|is_uuid',
            'date'        => 'required|valid_date[Y-m-d]',
            'duration'    => 'required|is_natural_no_zero',
            'step'        => 'permit_empty|is_natural_no_zero',
            'quantity'    => 'permit_empty|is_natural_no_zero',
        ], $this->request->getGet() ?? []);

        return $this->ok($this->availability()->slots(
            $data['resource_id'],
            $data['date'],
            (int) $data['duration'],
            isset($data['step']) ? (int) $data['step'] : null,
            (int) ($data['quantity'] ?? 1),
        ));
    }

    public function quote(): ResponseInterface
    {
        $data = $this->validated(self::RANGE);

        return $this->ok((new PricingService($this->context()))->quote($data['resource_id'], $data['start'], $data['end'], (int) ($data['quantity'] ?? 1)));
    }

    public function calendar(): ResponseInterface
    {
        $query = $this->request->getGet() ?? [];
        $data  = $this->validated([
            'from'             => 'required|valid_date[Y-m-d]',
            'to'               => 'required|valid_date[Y-m-d]',
            'branch_id'        => 'permit_empty|is_uuid',
            'resource_type_id' => 'permit_empty|is_uuid',
            'booking_mode'     => 'permit_empty|alpha_dash',
        ], $query);
        if (! empty($query['resource_ids'])) {
            $data['resource_ids'] = array_filter(explode(',', (string) $query['resource_ids']));
        }

        return $this->ok($this->availability()->calendar($data['from'], $data['to'], $data));
    }
}
