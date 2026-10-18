<?php

namespace App\Modules\Customers\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\NotFoundException;
use App\Core\Support\Paginator;
use App\Core\Support\Uuid;
use App\Core\Tenancy\TenantContext;
use App\Modules\Customers\Models\CustomerModel;

final class CustomerService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new CustomerModel();
        foreach (['type', 'status', 'source'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }

        return Paginator::paginate(
            $model,
            $params,
            ['customer_number', 'name', 'organisation_name', 'email', 'phone'],
            ['customer_number', 'name', 'organisation_name', 'type', 'status', 'created_at'],
            'name',
            self::present(...),
        );
    }

    public function find(string $id): array
    {
        return self::present($this->load($id));
    }

    public function create(array $data): array
    {
        $id = Uuid::v7();
        $row = $this->columns($data);
        $row['id'] = $id;
        $row['customer_number'] = 'CUS-' . strtoupper(substr(str_replace('-', '', $id), -8));
        $row['created_by'] = $this->context->userId();
        $row['status'] ??= 'active';
        $row['source'] ??= 'internal';
        (new CustomerModel())->insert($row);

        $this->audit->log('customer.created', 'customer', $id, null, $this->auditValues($row));

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $before = $this->load($id);
        $row = $this->columns($data);
        if ($row !== []) {
            (new CustomerModel())->update($id, $row);
        }
        $after = $this->load($id);
        $this->audit->log('customer.updated', 'customer', $id, $this->auditValues($before), $this->auditValues($after));

        return self::present($after);
    }

    public function delete(string $id): void
    {
        $customer = $this->load($id);
        (new CustomerModel())->delete($id);
        $this->audit->log('customer.deleted', 'customer', $id, $this->auditValues($customer));
    }

    /**
     * Public/self-service flows: reuse the tenant's customer with this email
     * (so one person's bookings, tickets and invoices stay together in the
     * customer portal) or create one.
     */
    public function resolvePublic(string $name, string $email, ?string $phone, string $source, array $organisation = []): array
    {
        $email = strtolower(trim($email));
        $existing = (new CustomerModel())->where('email', $email)->orderBy('created_at')->first();
        if ($existing !== null) {
            if ($existing['status'] === 'blocked') {
                throw new \App\Core\Exceptions\ConflictException('We cannot accept this request. Please contact the organisation.', [], 'CUSTOMER_BLOCKED');
            }
            // Fill in what the record is missing; never overwrite details staff already hold.
            $fill = [];
            if (($existing['phone'] ?? '') === '' && $phone !== null && $phone !== '') {
                $fill['phone'] = $phone;
            }
            if (($organisation['organisation_name'] ?? null) !== null && ($existing['organisation_name'] ?? '') === '') {
                $fill['organisation_name'] = $organisation['organisation_name'];
                if ($existing['type'] === 'individual') {
                    $fill['type'] = $organisation['type'];
                }
            }
            foreach (['registration_number', 'tax_number'] as $field) {
                if (($organisation[$field] ?? null) !== null && ($existing[$field] ?? '') === '') {
                    $fill[$field] = $organisation[$field];
                }
            }
            if ($fill !== []) {
                (new CustomerModel())->update($existing['id'], $fill);
            }

            return $this->find($existing['id']);
        }

        return $this->create([
            'type' => $organisation['type'] ?? 'individual', 'name' => trim($name), 'email' => $email, 'phone' => $phone,
            'organisation_name' => $organisation['organisation_name'] ?? null,
            'registration_number' => $organisation['registration_number'] ?? null, 'tax_number' => $organisation['tax_number'] ?? null,
            'source' => $source, 'status' => 'active',
        ]);
    }

    /**
     * Who is booking, from a public form's `customer` block: an individual, or
     * an organisation (company, government, NGO, institution) with a contact
     * person. Returns the organisation profile for resolvePublic() — empty
     * for individuals.
     *
     * @return array{type?: string, organisation_name?: string, registration_number?: ?string, tax_number?: ?string}
     */
    public static function publicProfile(array $customer): array
    {
        $type = (string) ($customer['type'] ?? 'individual');
        if ($type === '' || $type === 'individual') {
            return [];
        }
        if (! in_array($type, CustomerModel::TYPES, true)) {
            throw new \App\Core\Exceptions\ValidationException('Choose who the booking is for.', ['customer.type' => 'Unknown customer type.']);
        }
        $organisation = trim((string) ($customer['organisation_name'] ?? ''));
        if (mb_strlen($organisation) < 2 || mb_strlen($organisation) > 191) {
            throw new \App\Core\Exceptions\ValidationException('Enter the organisation name.', ['customer.organisation_name' => 'Organisation name is required.']);
        }
        $optional = static function (mixed $value, string $field): ?string {
            $value = trim((string) ($value ?? ''));
            if (mb_strlen($value) > 100) {
                throw new \App\Core\Exceptions\ValidationException('That number is too long.', ["customer.{$field}" => 'At most 100 characters.']);
            }

            return $value === '' ? null : $value;
        };

        return [
            'type' => $type, 'organisation_name' => $organisation,
            'registration_number' => $optional($customer['registration_number'] ?? null, 'registration_number'),
            'tax_number' => $optional($customer['tax_number'] ?? null, 'tax_number'),
        ];
    }

    public static function present(array $row): array
    {
        unset($row['deleted_at'], $row['created_by']);
        $row['display_name'] = $row['type'] === 'individual' || empty($row['organisation_name'])
            ? $row['name']
            : $row['organisation_name'];

        return $row;
    }

    private function load(string $id): array
    {
        return (new CustomerModel())->find($id) ?? throw new NotFoundException('Customer not found.');
    }

    private function columns(array $data): array
    {
        $row = array_intersect_key($data, array_flip([
            'type', 'name', 'organisation_name', 'email', 'phone', 'alternate_phone', 'id_number',
            'registration_number', 'tax_number', 'address', 'billing_address', 'notes', 'status', 'source',
        ]));
        foreach (['name', 'organisation_name', 'email', 'phone', 'alternate_phone', 'id_number', 'registration_number', 'tax_number'] as $field) {
            if (array_key_exists($field, $row) && is_string($row[$field])) {
                $row[$field] = trim($row[$field]);
                if ($field !== 'name' && $row[$field] === '') {
                    $row[$field] = null;
                }
            }
        }
        if (isset($row['email'])) {
            $row['email'] = strtolower($row['email']);
        }

        return $row;
    }

    private function auditValues(array $row): array
    {
        return array_intersect_key($row, array_flip(['customer_number', 'type', 'name', 'organisation_name', 'email', 'phone', 'status', 'source']));
    }
}
