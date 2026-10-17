<?php
namespace App\Modules\Housekeeping\Models;
use App\Core\Models\TenantScopedModel;
class LostFoundModel extends TenantScopedModel { public const STATUSES=['found','stored','guest_contacted','returned','disposed']; protected $table='housekeeping_lost_found'; protected ?string $branchColumn='branch_id'; protected $allowedFields=['branch_id','room_id','stay_id','reported_by','item_description','found_at','status','guest_contacted_at','returned_at','notes']; }
