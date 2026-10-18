<?php

namespace App\Modules\Bookings\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Resources\Services\AvailabilityService;
use App\Modules\Resources\Services\PricingService;
use CodeIgniter\HTTP\ResponseInterface;

final class BookingsController extends ApiController
{
    private function service(): BookingService
    {
        return new BookingService(
            $this->context(),
            new AvailabilityService($this->context(), service('moduleService')),
            new PricingService($this->context()),
            service('audit'),
        );
    }

    private function rules(bool $create): array
    {
        $required = $create ? 'required' : 'permit_empty';

        return [
            'branch_id'      => 'permit_empty|is_uuid',
            'customer_id'    => $required . '|is_uuid',
            'title'          => $required . '|string|min_length[2]|max_length[191]',
            'source'         => 'permit_empty|in_list[' . implode(',', BookingModel::SOURCES) . ']',
            'attendee_count' => 'permit_empty|is_natural_no_zero',
            'notes'          => 'permit_empty|string|max_length[5000]',
            'internal_notes' => 'permit_empty|string|max_length[5000]',
            'items'          => $required . '|is_array_value',
        ];
    }

    public function index(): ResponseInterface
    {
        $query = $this->request->getGet() ?? [];
        $filters = $this->validated([
            'branch_id' => 'permit_empty|is_uuid',
            'customer_id' => 'permit_empty|is_uuid',
            'series_id' => 'permit_empty|is_uuid',
            'status' => 'permit_empty|in_list[' . implode(',', BookingModel::STATUSES) . ']',
            'source' => 'permit_empty|in_list[' . implode(',', BookingModel::SOURCES) . ']',
            'from' => 'permit_empty|valid_date[Y-m-d]',
            'to' => 'permit_empty|valid_date[Y-m-d]',
        ], $query);

        return $this->paginated($this->service()->paginate($this->listParams(), $filters));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->service()->find($id));
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->service()->create($this->validated($this->rules(true))), 'Booking draft created.');
    }

    public function update(string $id): ResponseInterface
    {
        return $this->ok($this->service()->update($id, $this->validated($this->rules(false))), 'Booking updated.');
    }

    public function submit(string $id): ResponseInterface
    {
        $data = $this->validated(['hold_expires_at' => 'permit_empty|string|max_length[25]']);

        return $this->ok($this->service()->submit($id, $data['hold_expires_at'] ?? null), 'Booking submitted.');
    }

    public function confirm(string $id): ResponseInterface
    {
        return $this->ok($this->service()->confirm($id), 'Booking confirmed.');
    }

    public function cancel(string $id): ResponseInterface
    {
        $data = $this->validated(['reason' => 'required|string|min_length[2]|max_length[500]']);

        return $this->ok($this->service()->cancel($id, $data['reason']), 'Booking cancelled.');
    }

    public function transition(string $id, string $action): ResponseInterface
    {
        $status = match ($action) {
            'check-in' => 'checked_in',
            'start' => 'in_progress',
            'complete' => 'completed',
            'no-show' => 'no_show',
            default => '',
        };
        if ($status === '') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->ok($this->service()->transition($id, $status), 'Booking status updated.');
    }

    public function calendar(): ResponseInterface
    {
        $query = $this->request->getGet() ?? [];
        $data = $this->validated([
            'from' => 'required|valid_date[Y-m-d]', 'to' => 'required|valid_date[Y-m-d]',
            'branch_id' => 'permit_empty|is_uuid', 'resource_type_id' => 'permit_empty|is_uuid',
            'booking_mode' => 'permit_empty|alpha_dash',
        ], $query);
        if (! empty($query['resource_ids'])) {
            $data['resource_ids'] = array_filter(explode(',', (string) $query['resource_ids']));
        }

        $availability = new AvailabilityService($this->context(), service('moduleService'));

        return $this->ok($availability->calendar($data['from'], $data['to'], $data));
    }
}
