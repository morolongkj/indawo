<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Finance\Models\InvoiceModel;
use App\Modules\Finance\Services\FinanceIntegration;
use App\Modules\Finance\Services\InvoiceService;
use CodeIgniter\HTTP\ResponseInterface;

final class InvoicesController extends ApiController
{
    private function service(): InvoiceService
    {
        return FinanceIntegration::invoices();
    }

    private function rules(): array
    {
        return [
            'customer_id' => 'permit_empty|is_uuid',
            'booking_id' => 'permit_empty|is_uuid',
            'branch_id' => 'permit_empty|is_uuid',
            'due_date' => 'permit_empty|valid_date[Y-m-d]',
            'notes' => 'permit_empty|string|max_length[5000]',
            'terms' => 'permit_empty|string|max_length[5000]',
            'items' => 'permit_empty|is_array_value',
        ];
    }

    public function index(): ResponseInterface
    {
        $filters = $this->validated([
            'branch_id' => 'permit_empty|is_uuid', 'customer_id' => 'permit_empty|is_uuid', 'booking_id' => 'permit_empty|is_uuid',
            'status' => 'permit_empty|in_list[' . implode(',', InvoiceModel::STATUSES) . ']', 'outstanding' => 'permit_empty|bool_like',
            'source_type' => 'permit_empty|alpha_dash', 'from' => 'permit_empty|valid_date[Y-m-d]', 'to' => 'permit_empty|valid_date[Y-m-d]',
        ], $this->request->getGet() ?? []);
        $filters['outstanding'] = filter_var($filters['outstanding'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return $this->paginated($this->service()->paginate($this->listParams(), $filters));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->service()->find($id));
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->service()->create($this->validated(['customer_id' => 'required|is_uuid', ...array_diff_key($this->rules(), ['customer_id' => 1])])), 'Draft invoice created.');
    }

    public function update(string $id): ResponseInterface
    {
        return $this->ok($this->service()->update($id, $this->validated($this->rules())), 'Invoice updated.');
    }

    public function issue(string $id): ResponseInterface
    {
        return $this->ok($this->service()->issue($id), 'Invoice issued.');
    }

    public function cancel(string $id): ResponseInterface
    {
        $data = $this->validated(['reason' => 'required|string|min_length[2]|max_length[500]']);

        return $this->ok($this->service()->cancel($id, $data['reason']), 'Invoice cancelled.');
    }

    public function fromBooking(string $bookingId): ResponseInterface
    {
        return $this->ok($this->service()->generateForBooking($bookingId), 'Invoice ready.');
    }

    public function creditNote(string $id): ResponseInterface
    {
        $data = $this->validated(['amount' => 'required|decimal|greater_than[0]', 'reason' => 'required|string|min_length[2]|max_length[500]']);

        return $this->created(FinanceIntegration::creditNotes()->issue($id, (float) $data['amount'], $data['reason']), 'Credit note issued.');
    }

    public function pdf(string $id): ResponseInterface
    {
        [$bytes, $name] = $this->service()->pdf($id);

        return $this->download($bytes, $name);
    }
}
