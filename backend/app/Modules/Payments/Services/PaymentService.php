<?php

namespace App\Modules\Payments\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\DocumentNumberService;
use App\Core\Support\Money;
use App\Core\Support\Paginator;
use App\Core\Support\Transaction;
use App\Core\Support\Uuid;
use App\Core\Tenancy\TenantContext;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Finance\Models\InvoiceModel;
use App\Modules\Finance\Services\InvoiceService;
use App\Modules\Payments\Models\PaymentAllocationModel;
use App\Modules\Payments\Models\PaymentModel;
use App\Modules\Payments\Models\ReceiptModel;
use App\Modules\Payments\Models\RefundModel;
use App\Modules\Payments\Providers\HandlesCallbacks;
use App\Modules\Payments\Providers\PaymentProviderRegistry;
use App\Modules\Payments\Providers\PaymentRequest;
use App\Modules\Payments\Providers\ProviderResult;
use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Payments, allocations, receipts and refunds.
 *
 *   pending → awaiting_review (proof uploaded) → completed | rejected
 *   completed → partially_refunded → refunded
 *
 * Only completed payments touch invoice balances. Every money movement runs
 * in one transaction with the payment and invoice rows locked, so retries
 * and concurrent reviewers cannot double-allocate.
 */
final class PaymentService
{
    private const PROOF_TYPES = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly DocumentNumberService $numbers,
        private readonly InvoiceService $invoices,
        private readonly PaymentProviderRegistry $providers,
    ) {
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new PaymentModel();
        foreach (['branch_id', 'customer_id', 'invoice_id', 'status', 'provider', 'channel'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['from'])) {
            $model->where('created_at >=', $filters['from'] . ' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $model->where('created_at <=', $filters['to'] . ' 23:59:59');
        }
        if (array_key_exists('invoice_ids', $filters) && is_array($filters['invoice_ids'])) {
            $model->whereIn('invoice_id', $filters['invoice_ids'] === [] ? [''] : $filters['invoice_ids']);
        }
        $page = Paginator::paginate($model, $params, ['payment_number', 'external_reference'], ['payment_number', 'amount', 'status', 'received_at', 'created_at']);
        $page['items'] = $this->presentMany($page['items']);

        return $page;
    }

    public function find(string $id): array
    {
        return $this->presentMany([$this->load($id)], true)[0];
    }

    /** Staff-recorded payment (cash at the desk, confirmed EFT, card machine). */
    public function record(array $data): array
    {
        $provider = $this->providers->get((string) $data['provider']);
        $idempotencyKey = $this->idempotencyKey($data['idempotency_key'] ?? null);
        if ($idempotencyKey !== null && ($existing = (new PaymentModel())->where('idempotency_key', $idempotencyKey)->first()) !== null) {
            return $this->find($existing['id']);
        }
        [$invoice, $customer] = $this->target($data['invoice_id'] ?? null, $data['customer_id'] ?? null);
        $amountCents = $this->amount($data['amount'] ?? null);

        $id = Transaction::run(function () use ($provider, $invoice, $customer, $amountCents, $data, $idempotencyKey): string {
            $payment = $this->insertPayment($provider->key(), $invoice, $customer, $amountCents, 'staff', [
                'external_reference' => $data['external_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'idempotency_key' => $idempotencyKey,
            ]);
            $result = $provider->initiatePayment(new PaymentRequest($payment['id'], $payment['payment_number'], $amountCents, $payment['currency'], 'staff', $invoice['invoice_number'] ?? null, $payment['external_reference'] ?? null));
            $this->audit->log('payment.recorded', 'payment', $payment['id'], null, ['provider' => $provider->key(), 'amount' => Money::amount($amountCents), 'invoice_id' => $invoice['id'] ?? null]);
            if ($result->status === ProviderResult::COMPLETED) {
                $this->complete($payment['id'], $data['received_at'] ?? null, $result->providerReference);
            }

            return $payment['id'];
        });

        return $this->find($id);
    }

    /**
     * Customer self-service: starts a payment against one of their invoices
     * and returns the provider's instructions (e.g. bank details). Amount
     * defaults to the outstanding deposit, otherwise the balance.
     */
    public function initiateForCustomer(string $customerId, string $invoiceId, string $providerKey, mixed $amount = null): array
    {
        $provider = $this->providers->get($providerKey, true);
        $invoice = $this->invoices->load($invoiceId);
        if ($invoice['customer_id'] !== $customerId) {
            throw new NotFoundException('Invoice not found.');
        }
        if (! in_array($invoice['status'], InvoiceModel::RECEIVABLE_STATUSES, true)) {
            throw new ConflictException('This invoice is not awaiting payment.', [], 'INVOICE_NOT_PAYABLE');
        }
        $balance = Money::cents($invoice['balance_due']);
        $netPaid = Money::cents($invoice['amount_paid']) - Money::cents($invoice['amount_refunded']);
        $depositOutstanding = max(0, Money::cents($invoice['deposit_amount']) - $netPaid);
        $amountCents = $amount === null || $amount === '' ? ($depositOutstanding > 0 ? $depositOutstanding : $balance) : $this->amount($amount);
        if ($amountCents <= 0 || $amountCents > $balance) {
            throw new ValidationException('The amount must be between 0 and the balance due.', ['amount' => 'Maximum ' . Money::amount($balance) . '.']);
        }

        // One open self-service payment per invoice and method: retries reuse it.
        $open = (new PaymentModel())->where('invoice_id', $invoiceId)->where('provider', $provider->key())->where('channel', 'customer')
            ->whereIn('status', ['pending', 'awaiting_review'])->first();
        if ($open !== null) {
            if ($open['status'] === 'pending' && Money::cents($open['amount']) !== $amountCents) {
                (new PaymentModel())->update($open['id'], ['amount' => Money::amount($amountCents)]);
            }
            $payment = $this->load($open['id']);
            $result = $provider->initiatePayment(new PaymentRequest($payment['id'], $payment['payment_number'], Money::cents($payment['amount']), $payment['currency'], 'customer', $invoice['invoice_number']));

            return ['payment' => $this->find($payment['id']), 'instructions' => $result->instructions];
        }

        $customer = (new CustomerModel())->find($customerId) ?? throw new NotFoundException('Customer not found.');
        [$paymentId, $instructions] = Transaction::run(function () use ($provider, $invoice, $customer, $amountCents): array {
            $payment = $this->insertPayment($provider->key(), $invoice, $customer, $amountCents, 'customer', []);
            $result = $provider->initiatePayment(new PaymentRequest($payment['id'], $payment['payment_number'], $amountCents, $payment['currency'], 'customer', $invoice['invoice_number']));
            (new PaymentModel())->update($payment['id'], ['status' => $result->status === ProviderResult::COMPLETED ? 'pending' : $result->status, 'provider_reference' => $result->providerReference, 'provider_data' => $result->data ?: null]);
            $this->audit->log('payment.initiated', 'payment', $payment['id'], null, ['provider' => $provider->key(), 'amount' => Money::amount($amountCents), 'invoice_id' => $invoice['id'], 'channel' => 'customer']);
            if ($result->status === ProviderResult::COMPLETED) {
                $this->complete($payment['id'], null, $result->providerReference);
            }

            return [$payment['id'], $result->instructions];
        });

        return ['payment' => $this->find($paymentId), 'instructions' => $instructions];
    }

    /** Proof of payment, uploaded by staff or by the paying customer ($customerId). */
    public function uploadProof(string $id, ?UploadedFile $file, ?string $customerId = null): array
    {
        $payment = $this->load($id);
        if ($customerId !== null && $payment['customer_id'] !== $customerId) {
            throw new NotFoundException('Payment not found.');
        }
        if (! in_array($payment['status'], ['pending', 'awaiting_review', 'rejected'], true)) {
            throw new ConflictException('Proof can only be added to a payment awaiting confirmation.', [], 'PAYMENT_NOT_PENDING');
        }
        $stored = $this->storeProof($file);
        Transaction::run(function () use ($payment, $stored): void {
            if ($payment['proof_path'] && is_file(WRITEPATH . $payment['proof_path'])) {
                @unlink(WRITEPATH . $payment['proof_path']);
            }
            (new PaymentModel())->update($payment['id'], [...$stored, 'status' => 'awaiting_review', 'rejection_reason' => null, 'proof_uploaded_at' => date('Y-m-d H:i:s')]);
            $this->audit->log('payment.proof_uploaded', 'payment', $payment['id'], ['status' => $payment['status']], ['status' => 'awaiting_review', 'proof_name' => $stored['proof_name']]);
        });
        Events::trigger('payment.proofUploaded', ['payment_id' => $id]);

        return $this->find($id);
    }

    public function approve(string $id, ?string $receivedAt = null): array
    {
        Transaction::run(function () use ($id, $receivedAt): void {
            $payment = $this->load($id, true);
            if (! in_array($payment['status'], ['pending', 'awaiting_review'], true)) {
                throw new ConflictException('Only pending payments can be approved.', [], 'PAYMENT_NOT_PENDING');
            }
            (new PaymentModel())->update($id, ['reviewed_by' => $this->context->userId(), 'reviewed_at' => date('Y-m-d H:i:s')]);
            $this->audit->log('payment.approved', 'payment', $id, ['status' => $payment['status']], ['status' => 'completed', 'amount' => $payment['amount']]);
            $this->complete($id, $receivedAt);
        });

        return $this->find($id);
    }

    public function reject(string $id, string $reason): array
    {
        Transaction::run(function () use ($id, $reason): void {
            $payment = $this->load($id, true);
            if (! in_array($payment['status'], ['pending', 'awaiting_review'], true)) {
                throw new ConflictException('Only pending payments can be rejected.', [], 'PAYMENT_NOT_PENDING');
            }
            (new PaymentModel())->update($id, ['status' => 'rejected', 'rejection_reason' => mb_substr(trim($reason), 0, 500), 'reviewed_by' => $this->context->userId(), 'reviewed_at' => date('Y-m-d H:i:s')]);
            $this->audit->log('payment.rejected', 'payment', $id, ['status' => $payment['status']], ['status' => 'rejected', 'reason' => $reason]);
        });
        Events::trigger('payment.rejected', ['payment_id' => $id]);

        return $this->find($id);
    }

    /**
     * Refunds part or all of a completed payment. Unallocated credit is
     * returned first; any remainder reverses the invoice allocation.
     */
    public function refund(string $id, mixed $amount, string $reason, ?string $idempotencyKey = null): array
    {
        $idempotencyKey = $this->idempotencyKey($idempotencyKey);
        if ($idempotencyKey !== null && ($existing = (new RefundModel())->where('idempotency_key', $idempotencyKey)->first()) !== null) {
            return $existing;
        }
        $amountCents = $this->amount($amount);

        $refundId = Transaction::run(function () use ($id, $amountCents, $reason, $idempotencyKey): string {
            $payment = $this->load($id, true);
            if (! in_array($payment['status'], ['completed', 'partially_refunded'], true)) {
                throw new ConflictException('Only completed payments can be refunded.', [], 'PAYMENT_NOT_REFUNDABLE');
            }
            $paid = Money::cents($payment['amount']);
            $refunded = Money::cents($payment['amount_refunded']);
            if ($amountCents > $paid - $refunded) {
                throw new ValidationException('The refund exceeds the refundable amount.', ['amount' => 'Maximum ' . Money::amount($paid - $refunded) . '.']);
            }
            $result = ($this->providers->all()[$payment['provider']] ?? null)?->refundPayment($payment, $amountCents, $reason)
                ?? throw new ConflictException('The payment provider is no longer available.', [], 'PROVIDER_UNAVAILABLE');
            if ($result->status === ProviderResult::FAILED) {
                throw new ConflictException($result->message ?? 'The provider rejected the refund.', [], 'REFUND_FAILED');
            }
            $completed = $result->status === ProviderResult::COMPLETED;
            $refundId = (new RefundModel())->create([
                'branch_id' => $payment['branch_id'],
                'payment_id' => $payment['id'],
                'invoice_id' => $payment['invoice_id'],
                'customer_id' => $payment['customer_id'],
                'refund_number' => $this->numbers->next('RFD'),
                'amount' => Money::amount($amountCents),
                'currency' => $payment['currency'],
                'reason' => mb_substr(trim($reason), 0, 500),
                'status' => $completed ? 'completed' : 'pending',
                'provider_reference' => $result->providerReference,
                'idempotency_key' => $idempotencyKey,
                'processed_at' => $completed ? date('Y-m-d H:i:s') : null,
                'created_by' => $this->context->userId(),
            ]);
            if ($completed) {
                $this->applyRefund($payment, $amountCents);
            }
            $this->audit->log('payment.refunded', 'refund', $refundId, null, ['payment_id' => $payment['id'], 'amount' => Money::amount($amountCents), 'reason' => $reason, 'status' => $completed ? 'completed' : 'pending']);

            return $refundId;
        });

        return (new RefundModel())->find($refundId);
    }

    /**
     * Webhook entry for online gateways. Idempotent: a payment that is
     * already settled is returned unchanged.
     */
    public function handleCallback(string $providerKey, array $payload, array $headers): array
    {
        $provider = $this->providers->enabled()[$providerKey] ?? null;
        if (! $provider instanceof HandlesCallbacks) {
            throw new NotFoundException('Unknown payment callback.');
        }
        $number = $provider->paymentNumberFromCallback($payload, $headers) ?? throw new ForbiddenException('Invalid payment callback.');
        $payment = (new PaymentModel())->where('payment_number', $number)->where('provider', $providerKey)->first() ?? throw new NotFoundException('Payment not found.');

        Transaction::run(function () use ($payment, $provider, $payload): void {
            $locked = $this->load($payment['id'], true);
            if (! in_array($locked['status'], ['pending', 'awaiting_review'], true)) {
                return;
            }
            $result = $provider->verifyPayment($locked, $payload);
            if ($result->status === ProviderResult::COMPLETED) {
                $this->complete($locked['id'], null, $result->providerReference);
            } elseif ($result->status === ProviderResult::FAILED) {
                (new PaymentModel())->update($locked['id'], ['status' => 'failed', 'rejection_reason' => $result->message]);
            }
            $this->audit->log('payment.callback', 'payment', $locked['id'], ['status' => $locked['status']], ['status' => $result->status]);
        });

        return $this->find($payment['id']);
    }

    /** @return array{0:string,1:string,2:string} absolute path, download name, mime */
    public function proofFile(string $id, ?string $customerId = null): array
    {
        $payment = $this->load($id);
        if ($customerId !== null && $payment['customer_id'] !== $customerId) {
            throw new NotFoundException('Payment not found.');
        }
        $prefix = 'uploads/tenants/' . $this->context->requireTenantId() . '/payments/';
        $path = (string) $payment['proof_path'];
        if ($path === '' || ! str_starts_with($path, $prefix) || str_contains($path, '..') || ! is_file(WRITEPATH . $path)) {
            throw new NotFoundException('Proof of payment not found.');
        }

        return [WRITEPATH . $path, $payment['proof_name'] ?: basename($path), $payment['proof_mime'] ?: 'application/octet-stream'];
    }

    public function receiptPdf(string $receiptId, ?string $customerId = null): array
    {
        $receipt = (new ReceiptModel())->find($receiptId) ?? throw new NotFoundException('Receipt not found.');
        if ($customerId !== null && $receipt['customer_id'] !== $customerId) {
            throw new NotFoundException('Receipt not found.');
        }
        $bytes = (new \App\Core\Pdf\PdfRenderer())->render('receipt', [
            'org' => \App\Core\Pdf\PdfRenderer::organisation($this->context->tenant() ?? []),
            'receipt' => $receipt,
        ]);

        return [$bytes, $receipt['receipt_number'] . '.pdf'];
    }

    public function receipts(array $params, array $filters = []): array
    {
        $model = new ReceiptModel();
        foreach (['customer_id', 'invoice_id', 'payment_id'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }

        return Paginator::paginate($model, $params, ['receipt_number'], ['receipt_number', 'amount', 'issued_at', 'created_at']);
    }

    public function refunds(array $params, array $filters = []): array
    {
        $model = new RefundModel();
        foreach (['customer_id', 'invoice_id', 'payment_id', 'status'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }

        return Paginator::paginate($model, $params, ['refund_number', 'reason'], ['refund_number', 'amount', 'created_at']);
    }

    /** @return list<array{key:string,label:string,capabilities:array}> */
    public function methods(bool $customer = false): array
    {
        $pool = $customer ? $this->providers->customerFacing() : $this->providers->enabled();

        return array_values(array_map(static fn ($p) => ['key' => $p->key(), 'label' => $p->label(), 'capabilities' => $p->capabilities()], $pool));
    }

    public function load(string $id, bool $lock = false): array
    {
        if ($lock && db_connect()->DBDriver === 'MySQLi') {
            db_connect()->query('SELECT id FROM payments WHERE id = ? AND tenant_id = ? FOR UPDATE', [$id, $this->context->requireTenantId()]);
        }

        return (new PaymentModel())->find($id) ?? throw new NotFoundException('Payment not found.');
    }

    /** Marks a payment received, allocates it, settles the invoice and issues the receipt. */
    private function complete(string $id, ?string $receivedAt = null, ?string $providerReference = null): void
    {
        $payment = $this->load($id, true);
        if (in_array($payment['status'], PaymentModel::SETTLED_STATUSES, true)) {
            return;
        }
        $allocated = 0;
        $balanceAfter = null;
        if ($payment['invoice_id'] !== null) {
            $invoice = $this->invoices->load($payment['invoice_id'], true);
            if (in_array($invoice['status'], InvoiceModel::RECEIVABLE_STATUSES, true)) {
                $allocated = min(Money::cents($payment['amount']), Money::cents($invoice['balance_due']));
                if ($allocated > 0) {
                    (new PaymentAllocationModel())->insert([
                        'payment_id' => $id, 'invoice_id' => $invoice['id'], 'amount' => Money::amount($allocated),
                        'created_by' => $this->context->userId(), 'created_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }
        }
        (new PaymentModel())->update($id, [
            'status' => 'completed',
            'amount_allocated' => Money::amount($allocated),
            'received_at' => $this->receivedAt($receivedAt),
            'provider_reference' => $providerReference ?? $payment['provider_reference'],
        ]);
        if ($payment['invoice_id'] !== null) {
            $balanceAfter = $this->settle($payment['invoice_id'])['balance_due'];
        }
        $this->issueReceipt($this->load($id), $balanceAfter);
        Events::trigger('payment.completed', ['payment_id' => $id, 'invoice_id' => $payment['invoice_id']]);
    }

    private function applyRefund(array $payment, int $amountCents): void
    {
        $paid = Money::cents($payment['amount']);
        $allocatedNet = Money::cents($payment['amount_allocated']);
        $refundedBefore = Money::cents($payment['amount_refunded']);
        $unallocated = max(0, $paid - $refundedBefore - $allocatedNet);
        $reversal = max(0, $amountCents - $unallocated);
        $refundedAfter = $refundedBefore + $amountCents;

        if ($reversal > 0 && $payment['invoice_id'] !== null) {
            (new PaymentAllocationModel())->insert([
                'payment_id' => $payment['id'], 'invoice_id' => $payment['invoice_id'], 'amount' => -Money::amount($reversal),
                'created_by' => $this->context->userId(), 'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        (new PaymentModel())->update($payment['id'], [
            'amount_refunded' => Money::amount($refundedAfter),
            'amount_allocated' => Money::amount($allocatedNet - $reversal),
            'status' => $refundedAfter >= $paid ? 'refunded' : 'partially_refunded',
        ]);
        if ($payment['invoice_id'] !== null) {
            $this->settle($payment['invoice_id']);
        }
        Events::trigger('payment.refunded', ['payment_id' => $payment['id'], 'amount' => Money::amount($amountCents)]);
    }

    /** Re-derives an invoice's paid/refunded totals from the allocation ledger. */
    private function settle(string $invoiceId): array
    {
        $rows = (new PaymentAllocationModel())->where('invoice_id', $invoiceId)->findAll();
        $paid = array_sum(array_map(static fn ($r) => max(0, Money::cents($r['amount'])), $rows));
        $reversed = array_sum(array_map(static fn ($r) => max(0, -Money::cents($r['amount'])), $rows));

        return $this->invoices->applySettlement($invoiceId, $paid, $reversed);
    }

    private function issueReceipt(array $payment, mixed $balanceAfter): void
    {
        if ((new ReceiptModel())->where('payment_id', $payment['id'])->first() !== null) {
            return;
        }
        $customer = (new CustomerModel())->find($payment['customer_id']);
        $invoice = $payment['invoice_id'] ? (new InvoiceModel())->find($payment['invoice_id']) : null;
        $providers = $this->providers->all();
        $receiptNumber = $this->numbers->next('RCT');
        $receiptId = (new ReceiptModel())->create([
            'branch_id' => $payment['branch_id'],
            'payment_id' => $payment['id'],
            'invoice_id' => $payment['invoice_id'],
            'customer_id' => $payment['customer_id'],
            'receipt_number' => $receiptNumber,
            'amount' => $payment['amount'],
            'currency' => $payment['currency'],
            'balance_after' => $balanceAfter,
            'issued_at' => date('Y-m-d H:i:s'),
            'snapshot' => [
                'customer_name' => $customer ? CustomerService::present($customer)['display_name'] : null,
                'customer_email' => $customer['email'] ?? null,
                'payment_number' => $payment['payment_number'],
                'external_reference' => $payment['external_reference'],
                'invoice_number' => $invoice['invoice_number'] ?? null,
                'method' => $payment['provider'],
                'method_label' => isset($providers[$payment['provider']]) ? $providers[$payment['provider']]->label() : $payment['provider'],
            ],
        ]);
        $this->audit->log('receipt.issued', 'receipt', $receiptId, null, ['receipt_number' => $receiptNumber, 'payment_id' => $payment['id'], 'amount' => $payment['amount']]);
        Events::trigger('receipt.issued', ['receipt_id' => $receiptId, 'payment_id' => $payment['id']]);
    }

    private function insertPayment(string $provider, ?array $invoice, array $customer, int $amountCents, string $channel, array $extra): array
    {
        $id = Uuid::v7();
        $row = [
            'id' => $id,
            'branch_id' => $invoice['branch_id'] ?? $this->mainBranch(),
            'customer_id' => $customer['id'],
            'invoice_id' => $invoice['id'] ?? null,
            'payment_number' => $this->numbers->next('PAY'),
            'provider' => $provider,
            'status' => 'pending',
            'amount' => Money::amount($amountCents),
            'currency' => $invoice['currency'] ?? ($this->context->tenant()['currency'] ?? 'LSL'),
            'channel' => $channel,
            'created_by' => $this->context->userId(),
            ...array_filter($extra, static fn ($v) => $v !== null),
        ];
        (new PaymentModel())->insert($row);

        return $row;
    }

    /** @return array{0:?array,1:array} */
    private function target(?string $invoiceId, ?string $customerId): array
    {
        if ($invoiceId !== null && $invoiceId !== '') {
            $invoice = $this->invoices->load($invoiceId);
            if (! in_array($invoice['status'], InvoiceModel::RECEIVABLE_STATUSES, true)) {
                throw new ConflictException('This invoice is not awaiting payment.', [], 'INVOICE_NOT_PAYABLE');
            }
            $customer = (new CustomerModel())->find($invoice['customer_id']) ?? throw new NotFoundException('Customer not found.');

            return [$invoice, $customer];
        }
        $customer = (new CustomerModel())->find((string) $customerId) ?? throw new ValidationException('Select an invoice or a customer.', ['customer_id' => 'Customer is required without an invoice.']);

        return [null, $customer];
    }

    private function storeProof(?UploadedFile $file): array
    {
        if ($file === null || ! $file->isValid()) {
            throw new ValidationException('Please upload a valid file.', ['proof' => 'A PDF or image is required.']);
        }
        $maxKb = (int) (service('moduleService')->configuration($this->context->requireTenantId(), 'payments')['max_proof_kb'] ?? 5120);
        if ($file->getSize() > $maxKb * 1024) {
            throw new ValidationException("Proof of payment must be smaller than {$maxKb} KB.", ['proof' => 'File too large.']);
        }
        $mime = $file->getMimeType();
        $extension = strtolower($file->getClientExtension());
        $allowed = self::PROOF_TYPES[$mime] ?? null;
        $validExtension = $allowed !== null && ($extension === $allowed || ($allowed === 'jpg' && $extension === 'jpeg'));
        $head = (string) file_get_contents($file->getTempName(), false, null, 0, 5);
        $validContent = $mime === 'application/pdf' ? str_starts_with($head, '%PDF-') : @getimagesize($file->getTempName()) !== false;
        if (! $validExtension || ! $validContent) {
            throw new ValidationException('Proof of payment must be a PDF, PNG, JPG or WEBP file.', ['proof' => 'Unsupported file type.']);
        }
        $dir = 'uploads/tenants/' . $this->context->requireTenantId() . '/payments';
        if (! is_dir(WRITEPATH . $dir)) {
            mkdir(WRITEPATH . $dir, 0775, true);
        }
        $name = bin2hex(random_bytes(16)) . '.' . $allowed;
        $size = $file->getSize();
        $original = preg_replace('/[^A-Za-z0-9._ -]+/', '', $file->getClientName()) ?: 'proof.' . $allowed;
        $file->move(WRITEPATH . $dir, $name);

        return ['proof_path' => $dir . '/' . $name, 'proof_name' => mb_substr($original, 0, 191), 'proof_mime' => $mime, 'proof_size' => $size];
    }

    private function amount(mixed $value): int
    {
        $amount = filter_var($value, FILTER_VALIDATE_FLOAT);
        if ($amount === false || $amount <= 0 || $amount > 100000000) {
            throw new ValidationException('Enter a positive amount.', ['amount' => 'Invalid amount.']);
        }

        return Money::cents($amount);
    }

    private function idempotencyKey(mixed $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }
        if (! is_string($key) || ! preg_match('/^[A-Za-z0-9_.:-]{8,100}$/', $key)) {
            throw new ValidationException('Invalid idempotency key.', ['idempotency_key' => '8–100 letters, digits or -_.:']);
        }

        return $key;
    }

    private function receivedAt(?string $value): string
    {
        if ($value === null || $value === '') {
            return date('Y-m-d H:i:s');
        }
        $time = strtotime($value);
        if ($time === false || $time > time() + 300) {
            throw new ValidationException('The received date cannot be in the future.', ['received_at' => 'Invalid date.']);
        }

        return date('Y-m-d H:i:s', $time);
    }

    private function mainBranch(): string
    {
        $branch = (new BranchModel())->where('is_main', 1)->first() ?? (new BranchModel())->first();

        return $branch['id'] ?? throw new ValidationException('No branch available.', ['branch_id' => 'Branch is required.']);
    }

    private function presentMany(array $rows, bool $detail = false): array
    {
        if ($rows === []) {
            return [];
        }
        $customers = array_column((new CustomerModel())->whereIn('id', array_unique(array_column($rows, 'customer_id')))->findAll(), null, 'id');
        $invoiceIds = array_values(array_filter(array_unique(array_column($rows, 'invoice_id'))));
        $invoices = $invoiceIds === [] ? [] : array_column((new InvoiceModel())->select('id, invoice_number, total, balance_due, status')->whereIn('id', $invoiceIds)->findAll(), null, 'id');
        $ids = array_column($rows, 'id');
        $receipts = array_column((new ReceiptModel())->select('id, payment_id, receipt_number')->whereIn('payment_id', $ids)->findAll(), null, 'payment_id');
        $refunds = $detail ? (new RefundModel())->whereIn('payment_id', $ids)->orderBy('created_at')->findAll() : [];
        $labels = array_map(static fn ($p) => $p->label(), $this->providers->all());

        return array_map(static function (array $p) use ($customers, $invoices, $receipts, $refunds, $labels, $detail): array {
            $p['has_proof'] = ! empty($p['proof_path']);
            unset($p['proof_path'], $p['idempotency_key'], $p['created_by']);
            $p['provider_label'] = $labels[$p['provider']] ?? $p['provider'];
            $p['customer'] = isset($customers[$p['customer_id']]) ? CustomerService::present($customers[$p['customer_id']]) : null;
            $p['invoice'] = $invoices[$p['invoice_id']] ?? null;
            $p['receipt'] = $receipts[$p['id']] ?? null;
            if ($detail) {
                $p['refunds'] = array_values(array_filter($refunds, static fn ($r) => $r['payment_id'] === $p['id']));
            }

            return $p;
        }, $rows);
    }
}
