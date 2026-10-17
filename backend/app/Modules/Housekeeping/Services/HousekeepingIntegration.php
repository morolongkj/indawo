<?php
namespace App\Modules\Housekeeping\Services;
use App\Modules\Accommodation\Models\RoomAllocationModel;
final class HousekeepingIntegration
{
 public static function checkout(array $event):void{$context=service('tenantContext');if(!$context->hasTenant()||!service('moduleService')->isEnabled('housekeeping',$context->tenantId()))return;$stayId=$event['stay_id']??null;if(!$stayId)return;$rooms=new RoomStatusService($context,service('audit'));$tasks=new TaskService($context,service('audit'),$rooms,new ChecklistService($context,service('audit')));foreach((new RoomAllocationModel())->where('stay_id',$stayId)->findAll() as $allocation){$rooms->transition($allocation['room_id'],'dirty','Guest checked out',null,true);$config=service('moduleService')->configuration($context->requireTenantId(),'housekeeping');if($config['auto_create_checkout_tasks']??true)$tasks->createCheckout($stayId,$allocation['room_id']);}}
}
