<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Exceptions\NotFoundException;
use App\Core\Http\ApiController;
use App\Core\Portal\PortalScope;
use App\Core\Support\Paginator;
use App\Modules\Finance\Models\InvoiceModel;
use App\Modules\Finance\Models\QuotationModel;
use App\Modules\Finance\Services\FinanceIntegration;
use CodeIgniter\HTTP\ResponseInterface;

/** Customer portal: the signed-in customer's quotations and invoices. */
final class PortalFinanceController extends ApiController
{
    public function quotations(): ResponseInterface
    {
        $model = PortalScope::apply((new QuotationModel())->where('customer_id', PortalScope::customerId())->whereNotIn('status', ['draft', 'cancelled']), PortalScope::quotationIds());
        $page = Paginator::paginate($model, $this->listParams(), ['quotation_number', 'title'], ['created_at', 'total']);
        $page['items'] = array_map([$this, 'presentQuotation'], $page['items']);

        return $this->paginated($page);
    }

    public function quotation(string $id): ResponseInterface
    {
        $quotations = FinanceIntegration::quotations();
        $quotation = $this->ownQuotation($id);
        $quotations->markViewed($id);

        return $this->ok($this->presentQuotation($quotations->find($quotation['id']), true));
    }

    public function accept(string $id): ResponseInterface
    {
        $quotation = $this->ownQuotation($id);
        $customer = $this->context()->customer();
        FinanceIntegration::quotations()->accept($quotation['id'], 'Customer: ' . ($customer['name'] ?? '') . ' <' . ($customer['email'] ?? '') . '>');

        return $this->ok($this->presentQuotation(FinanceIntegration::quotations()->find($id), true), 'Quotation accepted. Thank you!');
    }

    public function reject(string $id): ResponseInterface
    {
        $data = $this->validated(['reason' => 'permit_empty|string|max_length[500]']);
        $this->ownQuotation($id);

        return $this->ok($this->presentQuotation(FinanceIntegration::quotations()->reject($id, $data['reason'] ?? null), true), 'Quotation declined.');
    }

    public function quotationPdf(string $id): ResponseInterface
    {
        $this->ownQuotation($id);
        [$bytes, $name] = FinanceIntegration::quotations()->pdf($id);

        return $this->download($bytes, $name);
    }

    public function invoices(): ResponseInterface
    {
        $model = PortalScope::apply((new InvoiceModel())->where('customer_id', PortalScope::customerId())->where('status !=', 'draft'), PortalScope::invoiceIds());
        $page = Paginator::paginate($model, $this->listParams(), ['invoice_number'], ['issue_date', 'total', 'created_at']);
        $page['items'] = FinanceIntegration::invoices()->presentMany($page['items'], false);

        return $this->paginated($page);
    }

    public function invoice(string $id): ResponseInterface
    {
        $this->ownInvoice($id);

        return $this->ok(FinanceIntegration::invoices()->find($id));
    }

    public function invoicePdf(string $id): ResponseInterface
    {
        $this->ownInvoice($id);
        [$bytes, $name] = FinanceIntegration::invoices()->pdf($id);

        return $this->download($bytes, $name);
    }

    private function ownQuotation(string $id): array
    {
        PortalScope::assert(PortalScope::quotationIds(), $id);
        $quotation = (new QuotationModel())->where('customer_id', PortalScope::customerId())->find($id);
        if ($quotation === null || in_array($quotation['status'], ['draft', 'cancelled'], true)) {
            throw new NotFoundException('Quotation not found.');
        }

        return $quotation;
    }

    private function ownInvoice(string $id): array
    {
        PortalScope::assert(PortalScope::invoiceIds(), $id);
        $invoice = (new InvoiceModel())->where('customer_id', PortalScope::customerId())->find($id);
        if ($invoice === null || $invoice['status'] === 'draft') {
            throw new NotFoundException('Invoice not found.');
        }

        return $invoice;
    }

    private function presentQuotation(array $q, bool $detail = false): array
    {
        $keep = ['id', 'quotation_number', 'title', 'status', 'current_version', 'currency', 'issue_date', 'valid_until', 'subtotal', 'discount_total', 'tax_total', 'total', 'notes', 'terms', 'booking_id', 'invoice_id', 'accepted_at', 'is_expired'];
        if ($detail) {
            $keep[] = 'items';
        }
        $out = array_intersect_key($q, array_flip($keep));
        $out['can_respond'] = in_array($q['status'], QuotationModel::OPEN_STATUSES, true) && ($q['valid_until'] === null || $q['valid_until'] >= date('Y-m-d'));

        return $out;
    }
}
