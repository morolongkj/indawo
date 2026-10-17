<?php
namespace App\Modules\Accommodation\Models;
use App\Core\Models\TenantScopedModel;
class StayRoomModel extends TenantScopedModel { protected $table='accommodation_stay_rooms'; protected array $jsonFields=['pricing_snapshot']; protected $allowedFields=['stay_id','room_type_id','rate_plan_id','quantity','adults','children','unit_price','room_total','pricing_snapshot']; }
