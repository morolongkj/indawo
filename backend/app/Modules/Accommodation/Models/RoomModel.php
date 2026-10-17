<?php
namespace App\Modules\Accommodation\Models;
use App\Core\Models\TenantScopedModel;
class RoomModel extends TenantScopedModel { public const STATUSES=['available','occupied','reserved','out_of_service','maintenance']; protected $table='accommodation_rooms'; protected $useSoftDeletes=true; protected ?string $branchColumn='branch_id'; protected $allowedFields=['branch_id','resource_id','room_type_id','room_number','floor','status','notes']; }
