<?php
namespace App\Modules\Accommodation\Models;
use App\Core\Models\TenantScopedModel;
class StayModel extends TenantScopedModel { public const STATUSES=['reserved','confirmed','checked_in','checked_out','cancelled','no_show']; protected $table='accommodation_stays'; protected ?string $branchColumn='branch_id'; protected $allowedFields=['booking_id','customer_id','branch_id','check_in_date','check_out_date','number_of_nights','adults','children','status','group_name','estimated_arrival_time','actual_check_in_at','actual_check_out_at','special_requests']; }
