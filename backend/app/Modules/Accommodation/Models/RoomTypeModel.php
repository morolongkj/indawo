<?php
namespace App\Modules\Accommodation\Models;
use App\Core\Models\TenantScopedModel;
class RoomTypeModel extends TenantScopedModel { protected $table='accommodation_room_types'; protected $useSoftDeletes=true; protected ?string $branchColumn='branch_id'; protected array $jsonFields=['bed_configuration']; protected $allowedFields=['branch_id','inventory_resource_id','name','code','description','maximum_adults','maximum_children','maximum_occupancy','base_rate','currency','bed_configuration','default_check_in_time','default_check_out_time','minimum_stay_nights','maximum_stay_nights','status']; }
