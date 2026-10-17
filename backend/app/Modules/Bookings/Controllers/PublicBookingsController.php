<?php

namespace App\Modules\Bookings\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Bookings\Services\PublicBookingService;
use App\Modules\Resources\Services\AvailabilityService;
use App\Modules\Resources\Services\PricingService;
use CodeIgniter\HTTP\ResponseInterface;

final class PublicBookingsController extends ApiController
{
    private function service(): PublicBookingService
    {
        $availability = new AvailabilityService($this->context(), service('moduleService'));
        $pricing = new PricingService($this->context());

        return new PublicBookingService(
            $this->context(),
            $availability,
            $pricing,
            new BookingService($this->context(), $availability, $pricing, service('audit')),
        );
    }

    public function options(): ResponseInterface
    {
        return $this->ok($this->service()->options());
    }

    public function availability(): ResponseInterface
    {
        $data = $this->validated($this->selectionRules());

        return $this->ok($this->service()->availability($data['resource_id'], $data['start'], $data['end'], (int) ($data['quantity'] ?? 1)));
    }

    public function quote(): ResponseInterface
    {
        $data = $this->validated($this->selectionRules());

        return $this->ok($this->service()->quote($data['resource_id'], $data['start'], $data['end'], (int) ($data['quantity'] ?? 1)));
    }

    public function create(): ResponseInterface
    {
        $data = $this->validated([
            'title' => 'permit_empty|string|max_length[191]',
            'attendee_count' => 'permit_empty|is_natural_no_zero',
            'notes' => 'permit_empty|string|max_length[2000]',
            'customer' => 'required|is_array_value',
            'items' => 'required|is_array_value',
            'marketplace_ref' => 'permit_empty|string|max_length[60]',
        ]);

        return $this->created($this->service()->request($data), 'Your booking request has been received.');
    }

    private function selectionRules(): array
    {
        return [
            'resource_id' => 'required|is_uuid', 'start' => 'required|string|max_length[30]',
            'end' => 'required|string|max_length[30]', 'quantity' => 'permit_empty|is_natural_no_zero',
        ];
    }
}
