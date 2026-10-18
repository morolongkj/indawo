<?php

namespace App\Modules\Bookings\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Bookings\Models\BookingSeriesModel;
use App\Modules\Bookings\Services\BookingSeriesService;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Resources\Services\AvailabilityService;
use App\Modules\Resources\Services\PricingService;
use CodeIgniter\HTTP\ResponseInterface;

final class BookingSeriesController extends ApiController
{
    private function service(): BookingSeriesService
    {
        $availability = new AvailabilityService($this->context(), service('moduleService'));

        return new BookingSeriesService(
            $this->context(),
            new BookingService($this->context(), $availability, new PricingService($this->context()), service('audit')),
            $availability,
            service('audit'),
        );
    }

    private function rules(): array
    {
        return [
            'branch_id'        => 'permit_empty|is_uuid',
            'customer_id'      => 'required|is_uuid',
            'title'            => 'required|string|min_length[2]|max_length[191]',
            'source'           => 'permit_empty|in_list[' . implode(',', BookingModel::SOURCES) . ']',
            'attendee_count'   => 'permit_empty|is_natural_no_zero',
            'notes'            => 'permit_empty|string|max_length[5000]',
            'internal_notes'   => 'permit_empty|string|max_length[5000]',
            'items'            => 'required|is_array_value',
            'recurrence'       => 'required|is_array_value',
            'skip_unavailable' => 'permit_empty|bool_like',
            'submit'           => 'permit_empty|bool_like',
        ];
    }

    public function index(): ResponseInterface
    {
        $filters = $this->validated([
            'branch_id' => 'permit_empty|is_uuid',
            'customer_id' => 'permit_empty|is_uuid',
            'status' => 'permit_empty|in_list[' . implode(',', BookingSeriesModel::STATUSES) . ']',
        ], $this->request->getGet() ?? []);

        return $this->paginated($this->service()->paginate($this->listParams(), $filters));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->service()->find($id));
    }

    public function preview(): ResponseInterface
    {
        return $this->ok($this->service()->preview($this->validated($this->rules())));
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->service()->create($this->validated($this->rules())), 'Booking series created.');
    }

    public function cancel(string $id): ResponseInterface
    {
        $data = $this->validated([
            'reason' => 'required|string|min_length[2]|max_length[500]',
            'from' => 'permit_empty|valid_date[Y-m-d]',
        ]);

        return $this->ok($this->service()->cancel($id, $data['reason'], $data['from'] ?? null), 'Booking series cancelled.');
    }
}
