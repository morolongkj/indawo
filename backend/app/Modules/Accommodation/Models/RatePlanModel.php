<?php
namespace App\Modules\Accommodation\Models;
use App\Core\Models\TenantScopedModel;
class RatePlanModel extends TenantScopedModel { protected $table='accommodation_rate_plans'; protected $allowedFields=['branch_id','name','code','description','meal_plan','cancellation_policy_text','refundable','minimum_stay_nights','maximum_stay_nights','active']; }
