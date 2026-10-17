<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Finance\Services\FinanceIntegration;
use CodeIgniter\HTTP\ResponseInterface;

final class CreditNotesController extends ApiController
{
    public function index(): ResponseInterface
    {
        $filters = $this->validated(['invoice_id' => 'permit_empty|is_uuid', 'customer_id' => 'permit_empty|is_uuid', 'branch_id' => 'permit_empty|is_uuid'], $this->request->getGet() ?? []);

        return $this->paginated(FinanceIntegration::creditNotes()->paginate($this->listParams(), $filters));
    }

    public function pdf(string $id): ResponseInterface
    {
        [$bytes, $name] = FinanceIntegration::creditNotes()->pdf($id);

        return $this->download($bytes, $name);
    }
}
