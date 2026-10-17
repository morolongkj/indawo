<?php

namespace App\Modules\Finance\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\DocumentNumberService;
use App\Core\Support\Money;
use App\Core\Support\Paginator;
use App\Core\Support\Transaction;
use App\Core\Tenancy\TenantContext;
use App\Modules\Finance\Models\CreditNoteModel;

/** Credit notes reduce what a customer owes on an issued invoice. They are immutable once issued. */
final class CreditNoteService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly DocumentNumberService $numbers,
        private readonly InvoiceService $invoices,
    ) {
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new CreditNoteModel();
        foreach (['invoice_id', 'customer_id', 'branch_id'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }

        return Paginator::paginate($model, $params, ['credit_note_number', 'reason'], ['credit_note_number', 'amount', 'created_at']);
    }

    public function find(string $id): array
    {
        return (new CreditNoteModel())->find($id) ?? throw new NotFoundException('Credit note not found.');
    }

    public function issue(string $invoiceId, float $amount, string $reason): array
    {
        $id = Transaction::run(function () use ($invoiceId, $amount, $reason): string {
            $invoice = $this->invoices->load($invoiceId, true);
            if (in_array($invoice['status'], ['draft', 'cancelled', 'refunded'], true)) {
                throw new ConflictException('Credit notes can only be issued against open or paid invoices.', [], 'INVALID_INVOICE_TRANSITION');
            }
            $amountCents = Money::cents($amount);
            $creditable = Money::cents($invoice['total']) - Money::cents($invoice['amount_credited']);
            if ($amountCents <= 0 || $amountCents > $creditable) {
                throw new ValidationException('The credit amount exceeds what remains creditable on this invoice.', ['amount' => 'Maximum ' . Money::amount($creditable) . '.']);
            }
            $id = (new CreditNoteModel())->create([
                'branch_id' => $invoice['branch_id'],
                'invoice_id' => $invoice['id'],
                'customer_id' => $invoice['customer_id'],
                'credit_note_number' => $this->numbers->next('CRN'),
                'amount' => Money::amount($amountCents),
                'currency' => $invoice['currency'],
                'reason' => mb_substr(trim($reason), 0, 500),
                'status' => 'issued',
                'issued_at' => date('Y-m-d H:i:s'),
                'created_by' => $this->context->userId(),
            ]);
            $this->invoices->applyCredit($invoice['id'], Money::cents($invoice['amount_credited']) + $amountCents);
            $this->audit->log('credit_note.issued', 'credit_note', $id, null, ['invoice_id' => $invoice['id'], 'amount' => Money::amount($amountCents), 'reason' => $reason]);

            return $id;
        });

        return $this->find($id);
    }

    public function pdf(string $id): array
    {
        $note = $this->find($id);
        $invoice = $this->invoices->find($note['invoice_id']);

        return [FinancePdf::creditNote($note, $invoice), $note['credit_note_number'] . '.pdf'];
    }
}
