<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Finance\Models\QuotationModel;
use App\Modules\Finance\Services\FinanceIntegration;
use App\Modules\Finance\Services\QuotationService;
use CodeIgniter\HTTP\ResponseInterface;

final class QuotationsController extends ApiController
{
    private function service(): QuotationService
    {
        return FinanceIntegration::quotations();
    }

    private function rules(bool $create): array
    {
        return [
            'customer_id' => 'permit_empty|is_uuid',
            'booking_id' => 'permit_empty|is_uuid',
            'event_id' => 'permit_empty|is_uuid',
            'branch_id' => 'permit_empty|is_uuid',
            'title' => ($create ? 'permit_empty' : 'permit_empty') . '|string|max_length[191]',
            'valid_until' => 'permit_empty|valid_date[Y-m-d]',
            'notes' => 'permit_empty|string|max_length[5000]',
            'terms' => 'permit_empty|string|max_length[5000]',
            'include_booking_lines' => 'permit_empty|bool_like',
            'items' => 'permit_empty|is_array_value',
        ];
    }

    public function index(): ResponseInterface
    {
        $filters = $this->validated([
            'branch_id' => 'permit_empty|is_uuid', 'customer_id' => 'permit_empty|is_uuid', 'booking_id' => 'permit_empty|is_uuid',
            'event_id' => 'permit_empty|is_uuid', 'status' => 'permit_empty|in_list[open,' . implode(',', QuotationModel::STATUSES) . ']',
        ], $this->request->getGet() ?? []);

        return $this->paginated($this->service()->paginate($this->listParams(), $filters));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->service()->find($id));
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->service()->create($this->validated($this->rules(true))), 'Quotation created.');
    }

    public function update(string $id): ResponseInterface
    {
        return $this->ok($this->service()->update($id, $this->validated($this->rules(false))), 'Quotation updated.');
    }

    public function send(string $id): ResponseInterface
    {
        return $this->ok($this->service()->send($id), 'Quotation sent.');
    }

    public function revise(string $id): ResponseInterface
    {
        $data = $this->validated(['note' => 'permit_empty|string|max_length[500]']);

        return $this->ok($this->service()->revise($id, $data['note'] ?? null), 'New quotation version started.');
    }

    public function accept(string $id): ResponseInterface
    {
        $user = $this->context()->user();

        return $this->ok($this->service()->accept($id, 'Staff: ' . ($user['name'] ?? $user['email'] ?? 'unknown')), 'Quotation accepted.');
    }

    public function reject(string $id): ResponseInterface
    {
        $data = $this->validated(['reason' => 'permit_empty|string|max_length[500]']);

        return $this->ok($this->service()->reject($id, $data['reason'] ?? null), 'Quotation rejected.');
    }

    public function cancel(string $id): ResponseInterface
    {
        return $this->ok($this->service()->cancel($id), 'Quotation cancelled.');
    }

    public function convertToInvoice(string $id): ResponseInterface
    {
        return $this->ok($this->service()->convertToInvoice($id), 'Invoice created from quotation.');
    }

    public function convertToBooking(string $id): ResponseInterface
    {
        return $this->ok($this->service()->convertToBooking($id), 'Booking created from quotation.');
    }

    public function pdf(string $id): ResponseInterface
    {
        [$bytes, $name] = $this->service()->pdf($id);

        return $this->download($bytes, $name);
    }
}
