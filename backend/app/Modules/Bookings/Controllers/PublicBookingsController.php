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

    /** Package rules shared by quote and request: spaces, an optional stay, optional catering. */
    private function packageRules(): array
    {
        return [
            'items' => 'permit_empty|is_array_value',
            'stay' => 'permit_empty|is_array_value',
            'catering' => 'permit_empty|is_array_value',
        ];
    }

    public function packageQuote(): ResponseInterface
    {
        return $this->ok($this->service()->quotePackage($this->validated($this->packageRules())));
    }

    public function packageCreate(): ResponseInterface
    {
        $data = $this->validated([
            ...$this->packageRules(),
            'title' => 'permit_empty|string|max_length[191]',
            'attendee_count' => 'permit_empty|is_natural_no_zero',
            'notes' => 'permit_empty|string|max_length[2000]',
            'customer' => 'required|is_array_value',
            'marketplace_ref' => 'permit_empty|string|max_length[60]',
        ]);

        return $this->created($this->service()->requestPackage($data), 'Your package request has been received.');
    }

    private function packages(): \App\Modules\Bookings\Services\PublicPackageService
    {
        $availability = new AvailabilityService($this->context(), service('moduleService'));

        return new \App\Modules\Bookings\Services\PublicPackageService(
            $this->context(), $availability, new BookingService($this->context(), $availability, new PricingService($this->context()), service('audit')),
        );
    }

    private function packageWindowRules(): array
    {
        return [
            'start_date' => 'required|valid_date[Y-m-d]', 'end_date' => 'permit_empty|valid_date[Y-m-d]',
            'start_time' => 'permit_empty|regex_match[/^([01]\\d|2[0-3]):[0-5]\\d$/]', 'end_time' => 'permit_empty|regex_match[/^([01]\\d|2[0-3]):[0-5]\\d$/]',
            'guests' => 'required|is_natural_no_zero',
        ];
    }

    public function offeredPackages(): ResponseInterface
    {
        return $this->ok($this->packages()->list());
    }

    public function offeredPackageQuote(string $slug, string $id): ResponseInterface
    {
        return $this->ok($this->packages()->quote($id, $this->validated($this->packageWindowRules())));
    }

    public function offeredPackageRequest(string $slug, string $id): ResponseInterface
    {
        $data = $this->validated([
            ...$this->packageWindowRules(),
            'title' => 'permit_empty|string|max_length[191]', 'notes' => 'permit_empty|string|max_length[2000]',
            'customer' => 'required|is_array_value', 'marketplace_ref' => 'permit_empty|string|max_length[60]',
        ]);

        return $this->created($this->packages()->request($id, $data, $this->service()), 'Your package request has been received.');
    }
}
