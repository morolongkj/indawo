<?php

namespace App\Modules\Documents\Models;

use App\Core\Models\TenantScopedModel;

class DocumentModel extends TenantScopedModel
{
    public const OWNER_TYPES = ['customer', 'booking', 'stay', 'event', 'quotation', 'invoice', 'payment'];
    public const CATEGORIES = ['contract', 'proof_of_payment', 'id_document', 'guest_list', 'event_plan', 'permit', 'invoice', 'other'];

    protected $table = 'documents';
    protected $useSoftDeletes = true;
    protected $allowedFields = [
        'owner_type', 'owner_id', 'customer_id', 'category', 'title', 'storage_path', 'original_name', 'mime_type', 'size_bytes',
        'checksum', 'visibility', 'uploaded_by_user', 'uploaded_by_customer', 'notes',
    ];
}
