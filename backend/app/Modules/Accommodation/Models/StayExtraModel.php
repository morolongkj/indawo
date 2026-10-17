<?php
namespace App\Modules\Accommodation\Models;
use App\Core\Models\TenantScopedModel;
class StayExtraModel extends TenantScopedModel { protected $table='accommodation_stay_extras'; protected $allowedFields=['stay_id','extra_id','quantity','unit_price','nights','persons','total']; }
