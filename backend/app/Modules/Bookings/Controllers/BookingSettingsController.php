<?php

namespace App\Modules\Bookings\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Bookings\Services\PublicBookingService;
use CodeIgniter\HTTP\ResponseInterface;

final class BookingSettingsController extends ApiController
{
    public function show(): ResponseInterface
    {
        return $this->ok(service('moduleService')->configuration($this->context()->requireTenantId(), 'bookings'));
    }

    public function update(): ResponseInterface
    {
        $data = $this->validated([
            'public_policy' => 'required|in_list[' . implode(',', PublicBookingService::POLICIES) . ']',
            'default_hold_minutes' => 'required|is_natural_no_zero|greater_than_equal_to[5]|less_than_equal_to[1440]',
            'customer_cancellation' => 'permit_empty|in_list[before_confirmation,never]',
        ]);
        $data = array_filter($data, static fn ($v) => $v !== null && $v !== '');

        return $this->ok(
            service('moduleService')->updateConfiguration($this->context()->requireTenantId(), 'bookings', $data),
            'Booking settings updated.',
        );
    }
}
