<?php
namespace App\Modules\Accommodation\Models;
use App\Core\Models\TenantScopedModel;
class RateModel extends TenantScopedModel { protected $table='accommodation_rates'; protected array $jsonFields=['days_of_week']; protected $allowedFields=['room_type_id','rate_plan_id','name','start_date','end_date','days_of_week','amount','extra_adult_amount','extra_child_amount','minimum_stay_nights','rate_kind','active','priority']; }
