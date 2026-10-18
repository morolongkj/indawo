<?php

namespace App\Modules\Documents\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Portal\PortalScope;
use App\Core\Storage\StoragePath;
use App\Core\Support\Paginator;
use App\Core\Tenancy\TenantContext;
use App\Modules\Documents\Models\DocumentModel;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Private document storage. Files live under writable/uploads/tenants/<id>/
 * documents with random names (never in the public web root) and are only
 * streamed through permission- and tenant-checked endpoints.
 */
final class DocumentService
{
    /** mime => allowed extensions */
    private const TYPES = [
        'application/pdf' => ['pdf'], 'image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/webp' => ['webp'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
        'text/csv' => ['csv'], 'text/plain' => ['txt', 'csv'],
    ];

    /** owner type => [table, column holding the customer id (or "id" for customers)] */
    private const OWNERS = [
        'customer' => ['customers', 'id'], 'booking' => ['bookings', 'customer_id'], 'stay' => ['accommodation_stays', 'customer_id'],
        'event' => ['events', 'customer_id'], 'quotation' => ['quotations', 'customer_id'], 'invoice' => ['invoices', 'customer_id'],
        'payment' => ['payments', 'customer_id'],
    ];

    /** owner type => [model, owning module, searchable columns] for the record picker */
    private const LOOKUP = [
        'customer' => [\App\Modules\Customers\Models\CustomerModel::class, 'customers', ['customer_number', 'name', 'organisation_name', 'email']],
        'booking' => [\App\Modules\Bookings\Models\BookingModel::class, 'bookings', ['booking_number', 'title']],
        'stay' => [\App\Modules\Accommodation\Models\StayModel::class, 'accommodation', ['group_name']],
        'event' => [\App\Modules\Events\Models\EventModel::class, 'events', ['name', 'venue_name']],
        'quotation' => [\App\Modules\Finance\Models\QuotationModel::class, 'finance', ['quotation_number', 'title']],
        'invoice' => [\App\Modules\Finance\Models\InvoiceModel::class, 'finance', ['invoice_number']],
        'payment' => [\App\Modules\Payments\Models\PaymentModel::class, 'payments', ['payment_number', 'external_reference']],
    ];

    public function __construct(private readonly TenantContext $context, private readonly AuditService $audit)
    {
    }

    public static function make(): self
    {
        return new self(service('tenantContext'), service('audit'));
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new DocumentModel();
        foreach (['owner_type', 'owner_id', 'customer_id', 'category', 'visibility'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        $page = Paginator::paginate($model, $params, ['title', 'original_name'], ['title', 'created_at', 'size_bytes']);
        $page['items'] = array_map([self::class, 'present'], $page['items']);

        return $page;
    }

    public function upload(?UploadedFile $file, array $data, ?string $customerId = null): array
    {
        $ownerType = (string) ($data['owner_type'] ?? '');
        $ownerId = (string) ($data['owner_id'] ?? '');
        $owner = $this->owner($ownerType, $ownerId);
        $ownerCustomer = $ownerType === 'customer' ? $owner['id'] : ($owner['customer_id'] ?? null);
        if ($customerId !== null && $ownerCustomer !== $customerId) {
            throw new NotFoundException('Not found.');
        }
        $category = $data['category'] ?? 'other';
        if (! in_array($category, DocumentModel::CATEGORIES, true)) {
            throw new ValidationException('Unknown document category.', ['category' => 'Unknown category.']);
        }
        $stored = $this->store($file);
        $id = (new DocumentModel())->create([
            'owner_type' => $ownerType, 'owner_id' => $ownerId, 'customer_id' => $ownerCustomer, 'category' => $category,
            'title' => mb_substr(trim((string) ($data['title'] ?? '')) ?: $stored['original_name'], 0, 191),
            'visibility' => $customerId !== null ? 'customer' : (($data['visibility'] ?? 'internal') === 'customer' ? 'customer' : 'internal'),
            'uploaded_by_user' => $this->context->userId(), 'uploaded_by_customer' => $customerId,
            'notes' => isset($data['notes']) ? mb_substr((string) $data['notes'], 0, 500) : null,
            ...$stored,
        ]);
        $this->audit->log('document.uploaded', 'document', $id, null, ['owner_type' => $ownerType, 'owner_id' => $ownerId, 'category' => $category, 'size' => $stored['size_bytes']]);

        return self::present((new DocumentModel())->find($id));
    }

    public function update(string $id, array $data): array
    {
        $doc = $this->load($id);
        $update = array_intersect_key($data, array_flip(['title', 'category', 'visibility', 'notes']));
        if (isset($update['category']) && ! in_array($update['category'], DocumentModel::CATEGORIES, true)) {
            throw new ValidationException('Unknown category.', ['category' => 'Unknown category.']);
        }
        if (isset($update['visibility']) && ! in_array($update['visibility'], ['internal', 'customer'], true)) {
            throw new ValidationException('Unknown visibility.', ['visibility' => 'Unknown visibility.']);
        }
        (new DocumentModel())->update($id, $update);
        $this->audit->log('document.updated', 'document', $id, array_intersect_key($doc, $update), $update);

        return self::present($this->load($id));
    }

    /** Soft delete: the record leaves listings; the file is retained for audit. */
    public function delete(string $id): void
    {
        $doc = $this->load($id);
        (new DocumentModel())->delete($id);
        $this->audit->log('document.deleted', 'document', $id, ['title' => $doc['title'], 'owner_type' => $doc['owner_type'], 'owner_id' => $doc['owner_id']]);
    }

    /** @return array{0:string,1:string,2:string} storage key, name, mime — after tenant/customer checks */
    public function file(string $id, ?string $customerId = null): array
    {
        $doc = $this->load($id);
        if ($customerId !== null) {
            if ($doc['customer_id'] !== $customerId || $doc['visibility'] !== 'customer') {
                throw new NotFoundException('Document not found.');
            }
            $this->assertInPortalScope($doc);
        }
        $prefix = 'uploads/tenants/' . $this->context->requireTenantId() . '/documents/';
        $path = (string) $doc['storage_path'];
        if (! StoragePath::within($path, $prefix)) {
            throw new NotFoundException('Document file not found.');
        }
        $this->audit->log('document.downloaded', 'document', $id, null, ['by' => $customerId !== null ? 'customer' : 'user']);

        return [$path, $doc['original_name'], $doc['mime_type']];
    }

    /** Documents shared with the signed-in portal customer. */
    public function forCustomer(string $customerId, array $params): array
    {
        $model = (new DocumentModel())->where('customer_id', $customerId)->where('visibility', 'customer');
        if (! PortalScope::isFull()) {
            $model->groupStart()->groupStart()->where('owner_type', 'booking')->whereIn('owner_id', PortalScope::bookingIds() ?: [''])->groupEnd()
                ->orGroupStart()->where('owner_type', 'invoice')->whereIn('owner_id', PortalScope::invoiceIds() ?: [''])->groupEnd()->groupEnd();
        }
        $page = Paginator::paginate($model, $params, ['title'], ['created_at']);
        $page['items'] = array_map([self::class, 'present'], $page['items']);

        return $page;
    }

    /**
     * Records a document can be attached to, for the upload picker. Uses the
     * owning modules' tenant- and branch-scoped models, and only offers
     * types whose module is enabled.
     *
     * @return list<array{id:string, label:string, detail:string}>
     */
    public function owners(string $type, ?string $search, int $limit = 15): array
    {
        [$modelClass, $module, $columns] = self::LOOKUP[$type] ?? throw new ValidationException('Unknown document owner.', ['owner_type' => 'Unknown owner type.']);
        if (! service('moduleService')->isEnabled($module, $this->context->requireTenantId())) {
            return [];
        }
        $model = new $modelClass();
        $search = trim((string) $search);
        if ($search !== '') {
            $model->groupStart();
            foreach ($columns as $i => $column) {
                $i === 0 ? $model->like($column, $search) : $model->orLike($column, $search);
            }
            if ($type === 'stay') {
                $bookingIds = array_column((new \App\Modules\Bookings\Models\BookingModel())->select('id')
                    ->groupStart()->like('booking_number', $search)->orLike('title', $search)->groupEnd()->findAll(50), 'id');
                if ($bookingIds !== []) {
                    $model->orWhereIn('booking_id', $bookingIds);
                }
            }
            $model->groupEnd();
        }
        $rows = $model->orderBy('created_at', 'desc')->findAll($limit);
        $customerIds = array_values(array_unique(array_filter(array_column($rows, 'customer_id'))));
        $customers = $customerIds === [] ? [] : array_column((new \App\Modules\Customers\Models\CustomerModel())->whereIn('id', $customerIds)->findAll(), null, 'id');
        $name = static fn (?string $id): string => isset($customers[$id]) ? \App\Modules\Customers\Services\CustomerService::present($customers[$id])['display_name'] : '';

        return array_map(static function (array $row) use ($type, $name): array {
            [$label, $detail] = match ($type) {
                'customer' => [\App\Modules\Customers\Services\CustomerService::present($row)['display_name'], $row['customer_number'] . ($row['email'] ? ' · ' . $row['email'] : '')],
                'booking' => [$row['title'], $row['booking_number'] . ' · ' . substr((string) $row['starts_at'], 0, 10)],
                'stay' => [$row['group_name'] ?: ($name($row['customer_id']) ?: 'Stay'), $row['check_in_date'] . ' → ' . $row['check_out_date']],
                'event' => [$row['name'], substr((string) $row['starts_at'], 0, 10) . ($row['venue_name'] ? ' · ' . $row['venue_name'] : '')],
                'quotation' => [$row['title'], $row['quotation_number']],
                'invoice' => [$row['invoice_number'] ?: 'Draft invoice', $name($row['customer_id']) . ' · ' . $row['currency'] . ' ' . number_format((float) $row['total'], 2)],
                'payment' => [$row['payment_number'], $name($row['customer_id']) . ' · ' . $row['currency'] . ' ' . number_format((float) $row['amount'], 2)],
            };

            return ['id' => $row['id'], 'label' => (string) $label, 'detail' => trim((string) $detail, ' ·')];
        }, $rows);
    }

    public static function present(array $doc): array
    {
        return array_diff_key($doc, array_flip(['storage_path', 'checksum', 'deleted_at', 'tenant_id']));
    }

    private function assertInPortalScope(array $doc): void
    {
        if (PortalScope::isFull()) {
            return;
        }
        $allowed = match ($doc['owner_type']) {
            'booking' => PortalScope::bookingIds(),
            'invoice' => PortalScope::invoiceIds(),
            default => [],
        };
        PortalScope::assert($allowed, $doc['owner_id']);
    }

    private function owner(string $type, string $id): array
    {
        [$table, $customerColumn] = self::OWNERS[$type] ?? throw new ValidationException('Unknown document owner.', ['owner_type' => 'Unknown owner type.']);
        $columns = $customerColumn === 'id' ? 'id' : "id, {$customerColumn} AS customer_id";
        $builder = db_connect()->table($table)->select($columns)->where('id', $id)->where('tenant_id', $this->context->requireTenantId());
        if (db_connect()->fieldExists('deleted_at', $table)) {
            $builder->where('deleted_at', null);
        }
        $row = $builder->get()->getRowArray();
        if ($row === null) {
            throw new ValidationException('The record to attach to was not found.', ['owner_id' => 'Unknown record.']);
        }
        if (db_connect()->fieldExists('branch_id', $table)) {
            $branch = db_connect()->table($table)->select('branch_id')->where('id', $id)->get()->getRowArray()['branch_id'] ?? null;
            if (! $this->context->canAccessBranch($branch)) {
                throw new NotFoundException('Not found.');
            }
        }

        return $row;
    }

    private function store(?UploadedFile $file): array
    {
        if ($file === null || ! $file->isValid()) {
            throw new ValidationException('Please choose a file to upload.', ['file' => 'A file is required.']);
        }
        $maxKb = (int) (service('moduleService')->configuration($this->context->requireTenantId(), 'documents')['max_upload_kb'] ?? 10240);
        if ($file->getSize() > $maxKb * 1024) {
            throw new ValidationException("Files must be smaller than {$maxKb} KB.", ['file' => 'File too large.']);
        }
        $mime = $file->getMimeType();
        $extension = strtolower($file->getClientExtension());
        if (! isset(self::TYPES[$mime]) || ! in_array($extension, self::TYPES[$mime], true)) {
            throw new ValidationException('Unsupported file type. Upload PDF, image, Word, Excel or CSV files.', ['file' => 'Unsupported file type.']);
        }
        if (str_starts_with($mime, 'image/') && @getimagesize($file->getTempName()) === false) {
            throw new ValidationException('The image could not be read.', ['file' => 'Invalid image.']);
        }
        if ($mime === 'application/pdf' && ! str_starts_with((string) file_get_contents($file->getTempName(), false, null, 0, 5), '%PDF-')) {
            throw new ValidationException('The PDF could not be read.', ['file' => 'Invalid PDF.']);
        }
        $dir = 'uploads/tenants/' . $this->context->requireTenantId() . '/documents/' . date('Y/m');
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        $checksum = hash_file('sha256', $file->getTempName());
        $size = $file->getSize();
        $original = mb_substr(preg_replace('/[^A-Za-z0-9._ ()-]+/', '', $file->getClientName()) ?: 'document.' . $extension, 0, 191);
        service('storage')->private()->putFile($dir . '/' . $name, $file->getTempName(), $mime);

        return ['storage_path' => $dir . '/' . $name, 'original_name' => $original, 'mime_type' => $mime, 'size_bytes' => $size, 'checksum' => $checksum];
    }

    private function load(string $id): array
    {
        return (new DocumentModel())->find($id) ?? throw new NotFoundException('Document not found.');
    }
}
