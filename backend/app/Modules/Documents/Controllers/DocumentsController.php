<?php

namespace App\Modules\Documents\Controllers;

use App\Core\Http\ApiController;
use App\Core\Portal\PortalScope;
use App\Modules\Documents\Models\DocumentModel;
use App\Modules\Documents\Services\DocumentService;
use CodeIgniter\HTTP\ResponseInterface;

final class DocumentsController extends ApiController
{
    public function index(): ResponseInterface
    {
        $filters = $this->validated([
            'owner_type' => 'permit_empty|in_list[' . implode(',', DocumentModel::OWNER_TYPES) . ']', 'owner_id' => 'permit_empty|is_uuid',
            'customer_id' => 'permit_empty|is_uuid', 'category' => 'permit_empty|in_list[' . implode(',', DocumentModel::CATEGORIES) . ']',
            'visibility' => 'permit_empty|in_list[internal,customer]',
        ], $this->request->getGet() ?? []);

        return $this->paginated(DocumentService::make()->paginate($this->listParams(), $filters));
    }

    public function upload(): ResponseInterface
    {
        $data = $this->validated($this->uploadRules(), $this->request->getPost() ?? []);

        return $this->created(DocumentService::make()->upload($this->request->getFile('file'), $data), 'Document uploaded.');
    }

    public function update(string $id): ResponseInterface
    {
        $data = $this->validated([
            'title' => 'permit_empty|string|max_length[191]', 'category' => 'permit_empty|in_list[' . implode(',', DocumentModel::CATEGORIES) . ']',
            'visibility' => 'permit_empty|in_list[internal,customer]', 'notes' => 'permit_empty|string|max_length[500]',
        ]);

        return $this->ok(DocumentService::make()->update($id, $data), 'Document updated.');
    }

    public function file(string $id): ResponseInterface
    {
        [$path, $name, $mime] = DocumentService::make()->file($id);

        return $this->sendFile($path, $name, $mime);
    }

    public function delete(string $id): ResponseInterface
    {
        DocumentService::make()->delete($id);

        return $this->ok(null, 'Document removed.');
    }

    // ---- Portal --------------------------------------------------------

    public function portalIndex(): ResponseInterface
    {
        return $this->paginated(DocumentService::make()->forCustomer(PortalScope::customerId(), $this->listParams()));
    }

    public function portalDownload(string $id): ResponseInterface
    {
        [$path, $name, $mime] = DocumentService::make()->file($id, PortalScope::customerId());

        return $this->sendFile($path, $name, $mime);
    }

    public function portalUpload(): ResponseInterface
    {
        $data = $this->validated([...$this->uploadRules(), 'owner_type' => 'required|in_list[booking,invoice]'], $this->request->getPost() ?? []);
        PortalScope::assert($data['owner_type'] === 'booking' ? PortalScope::bookingIds() : PortalScope::invoiceIds(), $data['owner_id']);

        return $this->created(DocumentService::make()->upload($this->request->getFile('file'), $data, PortalScope::customerId()), 'Document uploaded.');
    }

    private function uploadRules(): array
    {
        return [
            'owner_type' => 'required|in_list[' . implode(',', DocumentModel::OWNER_TYPES) . ']', 'owner_id' => 'required|is_uuid',
            'category' => 'permit_empty|in_list[' . implode(',', DocumentModel::CATEGORIES) . ']', 'title' => 'permit_empty|string|max_length[191]',
            'visibility' => 'permit_empty|in_list[internal,customer]', 'notes' => 'permit_empty|string|max_length[500]',
        ];
    }

    public function owners(): ResponseInterface
    {
        $data = $this->validated([
            'owner_type' => 'required|in_list[' . implode(',', DocumentModel::OWNER_TYPES) . ']',
            'search' => 'permit_empty|string|max_length[100]',
        ], $this->request->getGet() ?? []);

        return $this->ok(DocumentService::make()->owners($data['owner_type'], $data['search'] ?? null));
    }
}
