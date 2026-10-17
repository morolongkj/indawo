<?php

namespace App\Modules\Payments\Controllers;

use App\Core\Exceptions\ValidationException;
use App\Core\Http\ApiController;
use App\Modules\Payments\Models\PaymentModel;
use App\Modules\Payments\Services\Payments;
use CodeIgniter\HTTP\ResponseInterface;

final class PaymentsController extends ApiController
{
    public function index(): ResponseInterface
    {
        $filters = $this->validated([
            'branch_id' => 'permit_empty|is_uuid', 'customer_id' => 'permit_empty|is_uuid', 'invoice_id' => 'permit_empty|is_uuid',
            'status' => 'permit_empty|in_list[' . implode(',', PaymentModel::STATUSES) . ']', 'provider' => 'permit_empty|alpha_dash',
            'channel' => 'permit_empty|in_list[staff,customer,provider]', 'from' => 'permit_empty|valid_date[Y-m-d]', 'to' => 'permit_empty|valid_date[Y-m-d]',
        ], $this->request->getGet() ?? []);

        return $this->paginated(Payments::service()->paginate($this->listParams(), $filters));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok(Payments::service()->find($id));
    }

    public function methods(): ResponseInterface
    {
        return $this->ok(Payments::service()->methods());
    }

    public function record(): ResponseInterface
    {
        $data = $this->validated([
            'provider' => 'required|alpha_dash|max_length[30]',
            'invoice_id' => 'permit_empty|is_uuid',
            'customer_id' => 'permit_empty|is_uuid',
            'amount' => 'required|decimal|greater_than[0]',
            'external_reference' => 'permit_empty|string|max_length[191]',
            'received_at' => 'permit_empty|string|max_length[25]',
            'notes' => 'permit_empty|string|max_length[2000]',
            'idempotency_key' => 'permit_empty|string|max_length[100]',
        ]);
        $data['idempotency_key'] ??= $this->request->getHeaderLine('Idempotency-Key') ?: null;

        return $this->created(Payments::service()->record($data), 'Payment recorded.');
    }

    public function uploadProof(string $id): ResponseInterface
    {
        return $this->ok(Payments::service()->uploadProof($id, $this->request->getFile('proof')), 'Proof of payment uploaded.');
    }

    public function proof(string $id): ResponseInterface
    {
        [$path, $name, $mime] = Payments::service()->proofFile($id);

        return $this->sendFile($path, $name, $mime);
    }

    public function approve(string $id): ResponseInterface
    {
        $data = $this->validated(['received_at' => 'permit_empty|string|max_length[25]']);

        return $this->ok(Payments::service()->approve($id, $data['received_at'] ?? null), 'Payment approved.');
    }

    public function reject(string $id): ResponseInterface
    {
        $data = $this->validated(['reason' => 'required|string|min_length[2]|max_length[500]']);

        return $this->ok(Payments::service()->reject($id, $data['reason']), 'Payment rejected.');
    }

    public function refund(string $id): ResponseInterface
    {
        $data = $this->validated([
            'amount' => 'required|decimal|greater_than[0]',
            'reason' => 'required|string|min_length[2]|max_length[500]',
            'idempotency_key' => 'permit_empty|string|max_length[100]',
        ]);
        $key = $data['idempotency_key'] ?? ($this->request->getHeaderLine('Idempotency-Key') ?: null);

        return $this->created(Payments::service()->refund($id, $data['amount'], $data['reason'], $key), 'Refund recorded.');
    }

    public function receipts(): ResponseInterface
    {
        $filters = $this->validated(['customer_id' => 'permit_empty|is_uuid', 'invoice_id' => 'permit_empty|is_uuid', 'payment_id' => 'permit_empty|is_uuid'], $this->request->getGet() ?? []);

        return $this->paginated(Payments::service()->receipts($this->listParams(), $filters));
    }

    public function receiptPdf(string $id): ResponseInterface
    {
        [$bytes, $name] = Payments::service()->receiptPdf($id);

        return $this->download($bytes, $name);
    }

    public function refunds(): ResponseInterface
    {
        $filters = $this->validated(['customer_id' => 'permit_empty|is_uuid', 'invoice_id' => 'permit_empty|is_uuid', 'payment_id' => 'permit_empty|is_uuid', 'status' => 'permit_empty|in_list[pending,completed,failed]'], $this->request->getGet() ?? []);

        return $this->paginated(Payments::service()->refunds($this->listParams(), $filters));
    }

    public function settings(): ResponseInterface
    {
        return $this->ok(service('moduleService')->configuration($this->context()->requireTenantId(), 'payments'));
    }

    public function updateSettings(): ResponseInterface
    {
        $input = $this->input();
        $known = ['cash', 'bank_transfer', 'manual', ...array_map(static fn ($p) => $p->key(), service('moduleService')->extensions('payments.providers'))];
        $update = [];
        foreach (['enabled_providers', 'customer_providers'] as $key) {
            if (array_key_exists($key, $input)) {
                if (! is_array($input[$key]) || array_diff($input[$key], $known) !== []) {
                    throw new ValidationException('Unknown payment method.', [$key => 'Unknown payment method.']);
                }
                $update[$key] = array_values(array_unique($input[$key]));
            }
        }
        if (isset($update['customer_providers'], $update['enabled_providers'])) {
            $update['customer_providers'] = array_values(array_intersect($update['customer_providers'], $update['enabled_providers']));
        }
        if (array_key_exists('bank_details', $input)) {
            $details = is_array($input['bank_details']) ? $input['bank_details'] : [];
            $update['bank_details'] = array_map(static fn ($v) => mb_substr(trim((string) $v), 0, 120), array_intersect_key($details, array_flip(['bank_name', 'account_name', 'account_number', 'branch_code', 'swift_code'])));
        }
        if (array_key_exists('max_proof_kb', $input)) {
            $update['max_proof_kb'] = max(256, min(20480, (int) $input['max_proof_kb']));
        }

        return $this->ok(service('moduleService')->updateConfiguration($this->context()->requireTenantId(), 'payments', $update), 'Payment settings updated.');
    }
}
