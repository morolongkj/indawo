<?php
namespace App\Modules\Accommodation\Models;
use App\Core\Models\TenantScopedModel;
class ExtraModel extends TenantScopedModel { public const PRICING_TYPES=['per_stay','per_night','per_person','per_person_per_night','per_unit']; protected $table='accommodation_extras'; protected $allowedFields=['name','description','pricing_type','price','active']; }
