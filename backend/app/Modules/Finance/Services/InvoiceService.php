<?php

namespace App\Modules\Finance\Services;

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
use App\Modules\Finance\Models\CreditNoteModel;
use App\Modules\Finance\Models\InvoiceItemModel;
use App\Modules\Finance\Models\InvoiceModel;
use App\Modules\Finance\Models\QuotationModel;
use CodeIgniter\Events\Events;

/**
 * Invoices. Draft invoices are editable; once issued the lines and totals
 * are frozen and only settlement fields change (payments, refunds, credit
 * notes). Corrections are made with credit notes, never by editing.
 */
final class InvoiceService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly DocumentNumberService $numbers,
        private readonly BookingLineService $bookingLines,
    ) {
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new InvoiceModel();
        foreach (['branch_id', 'customer_id', 'booking_id', 'status', 'source_type'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['outstanding'])) {
            $model->whereIn('status', InvoiceModel::RECEIVABLE_STATUSES);
        }
        if (! empty($filters['from'])) {
            $model->where('issue_date >=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $model->where('issue_date <=', $filters['to']);
        }
        $page = Paginator::paginate($model, $params, ['invoice_number'], ['invoice_number', 'status', 'total', 'balance_due', 'issue_date', 'due_date', 'created_at']);
        $page['items'] = $this->presentMany($page['items'], false);

        return $page;
    }

    public function find(string $id): array
    {
        return $this->presentMany([$this->load($id)], true)[0];
    }

    /** Manual draft invoice. */
    public function create(array $data): array
    {
        $settings = FinanceSettings::current();
        $customer = (new CustomerModel())->find((string) ($data['customer_id'] ?? '')) ?? throw new ValidationException('Unknown customer.', ['customer_id' => 'Unknown customer.']);
        $booking = ! empty($data['booking_id']) ? $this->bookingLines->booking((string) $data['booking_id']) : null;
        if ($booking !== null && $booking['customer_id'] !== $customer['id']) {
            throw new ValidationException('The booking belongs to a different customer.', ['customer_id' => 'Customer mismatch.']);
        }
        $lines = (new LineCalculator($settings))->lines($data['items'] ?? []);
        $id = Uuid::v7();
        $row = [
            'id' => $id,
            'branch_id' => $this->branch($data['branch_id'] ?? $booking['branch_id'] ?? null),
            'customer_id' => $customer['id'],
            'booking_id' => $booking['id'] ?? null,
            'source_type' => 'manual',
            'status' => 'draft',
            'currency' => $booking['currency'] ?? ($this->context->tenant()['currency'] ?? 'LSL'),
            'due_date' => $data['due_date'] ?? null,
            'notes' => $data['notes'] ?? null,
            'terms' => $data['terms'] ?? $settings->get('invoice_terms'),
            'created_by' => $this->context->userId(),
            ...LineCalculator::totals($lines),
        ];
        $row['balance_due'] = $row['total'];

        Transaction::run(function () use ($row, $lines): void {
            (new InvoiceModel())->insert($row);
            $this->replaceItems($row['id'], $lines);
        });
        $this->audit->log('invoice.created', 'invoice', $id, null, $this->auditValues($row));

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $invoice = $this->load($id);
        if ($invoice['status'] !== 'draft') {
            throw new ConflictException('Issued invoices cannot be edited. Use a credit note to correct them.', [], 'INVOICE_NOT_EDITABLE');
        }
        $update = array_intersect_key($data, array_flip(['notes', 'terms', 'due_date']));
        $lines = null;
        if (array_key_exists('items', $data)) {
            $lines = (new LineCalculator(FinanceSettings::current()))->lines($data['items']);
            $update = [...$update, ...LineCalculator::totals($lines)];
            $update['balance_due'] = $update['total'];
        }
        Transaction::run(function () use ($id, $update, $lines): void {
            if ($update !== []) {
                (new InvoiceModel())->update($id, $update);
            }
            if ($lines !== null) {
                $this->replaceItems($id, $lines);
            }
        });
        $this->audit->log('invoice.updated', 'invoice', $id, $this->auditValues($invoice), $this->auditValues($this->load($id)));

        return $this->find($id);
    }

    public function issue(string $id): array
    {
        Transaction::run(function () use ($id): void {
            $invoice = $this->load($id, true);
            if ($invoice['status'] !== 'draft') {
                throw new ConflictException('Only draft invoices can be issued.', [], 'INVALID_INVOICE_TRANSITION');
            }
            if (Money::cents($invoice['total']) <= 0) {
                throw new ValidationException('An invoice must have a positive total.', ['items' => 'Total must be positive.']);
            }
            (new InvoiceModel())->update($id, $this->issueFields($invoice));
            $this->audit->log('invoice.issued', 'invoice', $id, ['status' => 'draft'], ['status' => 'issued', 'total' => $invoice['total']]);
        });
        Events::trigger('invoice.issued', ['invoice_id' => $id]);

        return $this->find($id);
    }

    /**
     * Creates an issued invoice from frozen commercial lines (an accepted
     * quotation, a ticket order, ...). Idempotent on generation_key.
     */
    public function createFromSnapshot(array $header, array $items): array
    {
        if (! empty($header['generation_key']) && ($existing = (new InvoiceModel())->where('generation_key', $header['generation_key'])->first()) !== null) {
            return $this->find($existing['id']);
        }
        $lines = array_map(static fn (array $item, int $i) => [
            ...array_intersect_key($item, array_flip(['item_type', 'reference_type', 'reference_id', 'description', 'detail', 'quantity', 'unit', 'unit_price', 'discount', 'tax_rate', 'tax', 'subtotal', 'total', 'metadata'])),
            'sort_order' => $i,
        ], array_values($items), array_keys(array_values($items)));
        $settings = FinanceSettings::current();
        $id = Uuid::v7();
        $row = [
            'id' => $id,
            'status' => 'draft',
            'terms' => $settings->get('invoice_terms'),
            'created_by' => $this->context->userId(),
            ...$header,
            ...LineCalculator::totals($lines),
        ];

        Transaction::run(function () use ($row, $lines, $header): void {
            (new InvoiceModel())->insert($row);
            $this->replaceItems($row['id'], $lines);
            (new InvoiceModel())->update($row['id'], $this->issueFields($row, $header['deposit_amount'] ?? null));
        });
        $this->audit->log('invoice.issued', 'invoice', $id, null, [...$this->auditValues($row), 'status' => 'issued']);
        Events::trigger('invoice.issued', ['invoice_id' => $id]);

        return $this->find($id);
    }

    /**
     * Generates (once) the invoice for a booking. An accepted quotation is
     * the agreed commercial document, so its lines take precedence over the
     * booking's own pricing.
     */
    public function generateForBooking(string $bookingId): array
    {
        $booking = $this->bookingLines->booking($bookingId);
        if (in_array($booking['status'], ['draft', 'cancelled'], true)) {
            throw new ConflictException('Draft or cancelled bookings cannot be invoiced.', [], 'BOOKING_NOT_INVOICEABLE');
        }
        $existing = (new InvoiceModel())->where('booking_id', $bookingId)->whereNotIn('status', ['cancelled'])->orderBy('created_at')->first();
        if ($existing !== null) {
            return $this->find($existing['id']);
        }
        $quotation = (new QuotationModel())->where('booking_id', $bookingId)->whereIn('status', ['accepted', 'converted'])->orderBy('accepted_at', 'desc')->first();
        if ($quotation !== null) {
            return FinanceIntegration::quotations()->convertToInvoice($quotation['id']);
        }

        $settings = FinanceSettings::current();
        $lines = (new LineCalculator($settings))->lines($this->bookingLines->lines($booking));
        $totals = LineCalculator::totals($lines);

        return $this->createFromSnapshot([
            'branch_id' => $booking['branch_id'],
            'customer_id' => $booking['customer_id'],
            'booking_id' => $booking['id'],
            'source_type' => 'booking',
            'source_id' => $booking['id'],
            'generation_key' => 'booking:' . $booking['id'],
            'currency' => $booking['currency'],
            'deposit_amount' => Money::amount($settings->depositCents(Money::cents($totals['total']), $this->bookingLines->resourceDepositCents($booking))),
        ], $lines);
    }

    public function cancel(string $id, string $reason): array
    {
        Transaction::run(function () use ($id, $reason): void {
            $invoice = $this->load($id, true);
            if (in_array($invoice['status'], ['cancelled', 'refunded'], true)) {
                throw new ConflictException('This invoice is already closed.', [], 'INVALID_INVOICE_TRANSITION');
            }
            if (Money::cents($invoice['amount_paid']) - Money::cents($invoice['amount_refunded']) > 0) {
                throw new ConflictException('Refund or credit the payments on this invoice before cancelling it.', [], 'INVOICE_HAS_PAYMENTS');
            }
            (new InvoiceModel())->update($id, ['status' => 'cancelled', 'balance_due' => 0, 'cancelled_at' => date('Y-m-d H:i:s'), 'cancellation_reason' => mb_substr(trim($reason), 0, 500)]);
            $this->audit->log('invoice.cancelled', 'invoice', $id, ['status' => $invoice['status']], ['status' => 'cancelled', 'reason' => $reason]);
        });

        return $this->find($id);
    }

    /**
     * Records the settlement totals computed by the Payments module (inside
     * its transaction) and re-derives the invoice status.
     */
    public function applySettlement(string $id, int $paidCents, int $refundedCents): array
    {
        $invoice = $this->load($id, true);
        $update = ['amount_paid' => Money::amount($paidCents), 'amount_refunded' => Money::amount($refundedCents)];
        $after = $this->derive([...$invoice, ...$update]);
        (new InvoiceModel())->update($id, $after);
        if ($after['status'] !== $invoice['status']) {
            $this->audit->log('invoice.status_changed', 'invoice', $id, ['status' => $invoice['status']], ['status' => $after['status'], 'amount_paid' => $after['amount_paid'], 'balance_due' => $after['balance_due']]);
        }
        $fresh = $this->load($id);
        FinanceIntegration::afterSettlement($fresh, $invoice['status']);

        return $fresh;
    }

    /** Applies an issued credit note's amount (CreditNoteService, same transaction). */
    public function applyCredit(string $id, int $creditedCents): array
    {
        $invoice = $this->load($id, true);
        $after = $this->derive([...$invoice, 'amount_credited' => Money::amount($creditedCents)]);
        (new InvoiceModel())->update($id, $after);

        return $this->load($id);
    }

    /** Scheduled: issued invoices past their due date become overdue. */
    public function markOverdue(): int
    {
        $due = (new InvoiceModel())->whereIn('status', ['issued', 'partially_paid'])->where('due_date <', date('Y-m-d'))->where('balance_due >', 0)->findAll();
        foreach ($due as $invoice) {
            (new InvoiceModel())->update($invoice['id'], ['status' => 'overdue']);
            $this->audit->log('invoice.overdue', 'invoice', $invoice['id'], ['status' => $invoice['status']], ['status' => 'overdue']);
            Events::trigger('invoice.overdue', ['invoice_id' => $invoice['id']]);
        }

        return count($due);
    }

    public function pdf(string $id): array
    {
        $invoice = $this->find($id);

        return [FinancePdf::invoice($invoice), ($invoice['invoice_number'] ?? 'draft-invoice') . '.pdf'];
    }

    public function load(string $id, bool $lock = false): array
    {
        if ($lock && db_connect()->DBDriver === 'MySQLi') {
            db_connect()->query('SELECT id FROM invoices WHERE id = ? AND tenant_id = ? FOR UPDATE', [$id, $this->context->requireTenantId()]);
        }

        return (new InvoiceModel())->find($id) ?? throw new NotFoundException('Invoice not found.');
    }

    /** Settlement maths: the only place invoice balances and statuses are derived. */
    public function derive(array $invoice): array
    {
        $total = Money::cents($invoice['total']);
        $netPaid = Money::cents($invoice['amount_paid']) - Money::cents($invoice['amount_refunded']);
        $credited = Money::cents($invoice['amount_credited']);
        $balance = max(0, $total - $credited - $netPaid);
        $status = $invoice['status'];

        if (! in_array($status, ['draft', 'cancelled'], true)) {
            if ($credited >= $total && $netPaid <= 0) {
                $status = Money::cents($invoice['amount_refunded']) > 0 ? 'refunded' : 'cancelled';
            } elseif ($balance === 0) {
                $status = 'paid';
            } elseif ($invoice['due_date'] !== null && $invoice['due_date'] < date('Y-m-d')) {
                $status = 'overdue';
            } else {
                $status = $netPaid > 0 ? 'partially_paid' : 'issued';
            }
        }

        return [
            'amount_paid' => Money::amount(Money::cents($invoice['amount_paid'])),
            'amount_refunded' => Money::amount(Money::cents($invoice['amount_refunded'])),
            'amount_credited' => Money::amount($credited),
            'balance_due' => in_array($status, ['cancelled', 'refunded'], true) ? 0 : Money::amount($balance),
            'status' => $status,
            'paid_at' => $status === 'paid' ? ($invoice['paid_at'] ?? date('Y-m-d H:i:s')) : null,
        ];
    }

    private function issueFields(array $invoice, mixed $deposit = null): array
    {
        $settings = FinanceSettings::current();
        $totalCents = Money::cents($invoice['total']);
        if ($deposit === null) {
            $booking = ! empty($invoice['booking_id']) ? (new \App\Modules\Bookings\Models\BookingModel())->find($invoice['booking_id']) : null;
            $deposit = Money::amount($settings->depositCents($totalCents, $booking ? Money::cents($booking['deposit_required']) : 0));
        }
        $dueDate = $invoice['due_date'] ?? date('Y-m-d', strtotime('+' . (int) $settings->get('payment_terms_days') . ' days'));

        return [
            'invoice_number' => $invoice['invoice_number'] ?? $this->numbers->next('INV'),
            'status' => 'issued',
            'issue_date' => date('Y-m-d'),
            'due_date' => $dueDate,
            'issued_at' => date('Y-m-d H:i:s'),
            'deposit_amount' => Money::amount(min($totalCents, Money::cents($deposit))),
            'balance_due' => Money::amount($totalCents - Money::cents($invoice['amount_credited'] ?? 0)),
        ];
    }

    private function replaceItems(string $invoiceId, array $lines): void
    {
        (new InvoiceItemModel())->where('invoice_id', $invoiceId)->delete();
        foreach ($lines as $line) {
            unset($line['id'], $line['tenant_id'], $line['quotation_id'], $line['invoice_id'], $line['created_at'], $line['updated_at']);
            (new InvoiceItemModel())->insert(['invoice_id' => $invoiceId, ...$line]);
        }
    }

    private function branch(?string $id): string
    {
        if ($id === null || $id === '') {
            $branch = (new BranchModel())->where('is_main', 1)->first() ?? (new BranchModel())->first();

            return $branch['id'] ?? throw new ValidationException('Select a branch.', ['branch_id' => 'Branch is required.']);
        }
        if (! $this->context->canAccessBranch($id) || (new BranchModel())->find($id) === null) {
            throw new ForbiddenException('Unknown or inaccessible branch.');
        }

        return $id;
    }

    public function presentMany(array $rows, bool $detail): array
    {
        if ($rows === []) {
            return [];
        }
        $customers = array_column((new CustomerModel())->whereIn('id', array_unique(array_column($rows, 'customer_id')))->findAll(), null, 'id');
        $ids = array_column($rows, 'id');
        $items = $detail ? (new InvoiceItemModel())->whereIn('invoice_id', $ids)->orderBy('sort_order')->findAll() : [];
        $credits = $detail ? (new CreditNoteModel())->whereIn('invoice_id', $ids)->orderBy('created_at')->findAll() : [];

        return array_map(static function (array $invoice) use ($customers, $items, $credits, $detail): array {
            unset($invoice['deleted_at'], $invoice['created_by'], $invoice['generation_key']);
            $invoice['customer'] = isset($customers[$invoice['customer_id']]) ? CustomerService::present($customers[$invoice['customer_id']]) : null;
            $netPaid = Money::cents($invoice['amount_paid']) - Money::cents($invoice['amount_refunded']);
            $invoice['deposit_paid'] = Money::cents($invoice['deposit_amount']) > 0 && $netPaid >= Money::cents($invoice['deposit_amount']);
            $invoice['deposit_outstanding'] = Money::amount(max(0, Money::cents($invoice['deposit_amount']) - max(0, $netPaid)));
            if ($detail) {
                $invoice['items'] = array_values(array_filter($items, static fn ($i) => $i['invoice_id'] === $invoice['id']));
                $invoice['credit_notes'] = array_values(array_filter($credits, static fn ($c) => $c['invoice_id'] === $invoice['id']));
            }

            return $invoice;
        }, $rows);
    }

    private function auditValues(array $invoice): array
    {
        return array_intersect_key($invoice, array_flip(['invoice_number', 'status', 'customer_id', 'booking_id', 'total', 'balance_due', 'due_date']));
    }
}
