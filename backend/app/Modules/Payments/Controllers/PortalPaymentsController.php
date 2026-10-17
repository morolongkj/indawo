<?php

namespace App\Modules\Payments\Controllers;

use App\Core\Exceptions\ForbiddenException;
use App\Core\Http\ApiController;
use App\Core\Portal\PortalScope;
use App\Modules\Payments\Models\PaymentModel;
use App\Modules\Payments\Models\ReceiptModel;
use App\Modules\Payments\Services\Payments;
use CodeIgniter\HTTP\ResponseInterface;

/** Customer portal: pay invoices, upload proof of payment, download receipts. */
final class PortalPaymentsController extends ApiController
{
    public function methods(): ResponseInterface
    {
        $config = service('moduleService')->configuration($this->context()->requireTenantId(), 'payments');

        return $this->ok([
            'enabled' => service('featureService')->isEnabled('online_payments'),
            'methods' => Payments::service()->methods(true),
            'bank_details' => array_filter(is_array($config['bank_details'] ?? null) ? $config['bank_details'] : []),
        ]);
    }

    public function pay(string $invoiceId): ResponseInterface
    {
        if (! service('featureService')->isEnabled('online_payments')) {
            throw new ForbiddenException('Online payment is not available. Please contact the organisation.', [], 'ONLINE_PAYMENTS_DISABLED');
        }
        PortalScope::assert(PortalScope::invoiceIds(), $invoiceId);
        $data = $this->validated(['provider' => 'required|alpha_dash|max_length[30]', 'amount' => 'permit_empty|decimal|greater_than[0]']);

        return $this->created(Payments::service()->initiateForCustomer(PortalScope::customerId(), $invoiceId, $data['provider'], $data['amount'] ?? null), 'Payment started.');
    }

    public function uploadProof(string $id): ResponseInterface
    {
        $payment = $this->ownPayment($id);

        return $this->ok($this->present(Payments::service()->uploadProof($payment['id'], $this->request->getFile('proof'), PortalScope::customerId())), 'Thank you — we will confirm your payment shortly.');
    }

    public function payments(): ResponseInterface
    {
        $page = Payments::service()->paginate($this->listParams(), ['customer_id' => PortalScope::customerId(), 'invoice_ids' => PortalScope::invoiceIds()]);
        $page['items'] = array_map([$this, 'present'], $page['items']);

        return $this->paginated($page);
    }

    public function receiptPdf(string $id): ResponseInterface
    {
        $receipt = (new ReceiptModel())->where('customer_id', PortalScope::customerId())->find($id) ?? throw new \App\Core\Exceptions\NotFoundException('Receipt not found.');
        PortalScope::assert(PortalScope::invoiceIds(), (string) $receipt['invoice_id']);
        [$bytes, $name] = Payments::service()->receiptPdf($id, PortalScope::customerId());

        return $this->download($bytes, $name);
    }

    private function ownPayment(string $id): array
    {
        $payment = (new PaymentModel())->where('customer_id', PortalScope::customerId())->find($id) ?? throw new \App\Core\Exceptions\NotFoundException('Payment not found.');
        PortalScope::assert(PortalScope::invoiceIds(), (string) $payment['invoice_id']);

        return $payment;
    }

    private function present(array $p): array
    {
        return array_intersect_key($p, array_flip(['id', 'payment_number', 'provider', 'provider_label', 'status', 'amount', 'currency', 'invoice', 'receipt', 'has_proof', 'rejection_reason', 'received_at', 'created_at']));
    }
}
