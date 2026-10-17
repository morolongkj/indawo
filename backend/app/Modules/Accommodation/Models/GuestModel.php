<?php
namespace App\Modules\Accommodation\Models;
use App\Core\Models\TenantScopedModel;
class GuestModel extends TenantScopedModel { protected $table='accommodation_guests'; protected $allowedFields=['stay_id','stay_room_id','room_allocation_id','first_name','last_name','email','phone','guest_type','date_of_birth','nationality','id_type','id_number','is_primary_guest','notes']; }
