<?php

namespace App\Modules\Housekeeping\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\{ConflictException,NotFoundException};
use App\Core\Tenancy\TenantContext;
use App\Modules\Accommodation\Models\{RoomModel,RoomTypeModel};
use App\Modules\Housekeeping\Models\{RoomStatusHistoryModel,RoomStatusModel};

final class RoomStatusService
{
    private const TRANSITIONS = [
        'clean'=>['inspected','dirty','cleaning','out_of_service'], 'dirty'=>['cleaning','out_of_service'],
        'cleaning'=>['clean','needs_inspection','out_of_service'], 'needs_inspection'=>['inspected','cleaning','out_of_service'],
        'inspected'=>['dirty','cleaning','out_of_service'], 'out_of_service'=>['dirty','inspected'],
    ];

    public function __construct(private readonly TenantContext $context,private readonly AuditService $audit) {}

    public function bootstrap(): void { foreach((new RoomModel())->findAll() as $room)$this->ensure($room); }

    public function rooms(array $filters=[]): array
    {
        $rooms=(new RoomModel())->orderBy('room_number')->findAll(); $types=array_column((new RoomTypeModel())->findAll(),null,'id');
        $statuses=array_column((new RoomStatusModel())->findAll(),null,'room_id'); $out=[];
        foreach($rooms as $room){$status=$statuses[$room['id']]??$this->ensure($room);if(!empty($filters['branch_id'])&&$room['branch_id']!==$filters['branch_id'])continue;if(!empty($filters['room_type_id'])&&$room['room_type_id']!==$filters['room_type_id'])continue;if(!empty($filters['floor'])&&$room['floor']!==$filters['floor'])continue;if(!empty($filters['status'])&&$status['status']!==$filters['status'])continue;if(!empty($filters['accommodation_status'])&&$room['status']!==$filters['accommodation_status'])continue;$out[]=[...$room,'housekeeping'=>$status,'room_type'=>$types[$room['room_type_id']]??null,'ready'=>$this->isReadyStatus($status['status'])];}
        return $out;
    }

    public function current(string $roomId): array { $room=(new RoomModel())->find($roomId)??throw new NotFoundException('Room not found.'); return $this->ensure($room); }

    public function transition(string $roomId,string $to,?string $notes=null,?string $taskId=null,bool $force=false): array
    {
        $room=(new RoomModel())->find($roomId)??throw new NotFoundException('Room not found.'); $current=$this->ensure($room); $from=$current['status'];
        if(!in_array($to,RoomStatusModel::STATUSES,true))throw new ConflictException('Unknown housekeeping room status.');
        if(!$force&&$from!==$to&&!in_array($to,self::TRANSITIONS[$from]??[],true))throw new ConflictException("Room cannot move from {$from} to {$to}.",[],'INVALID_HOUSEKEEPING_TRANSITION');
        if($from===$to)return $current; $now=date('Y-m-d H:i:s'); $data=['status'=>$to,'notes'=>$notes];
        if(in_array($to,['clean','needs_inspection'],true)){$data['last_cleaned_at']=$now;$data['last_cleaned_by']=$this->context->userId();}
        if($to==='inspected'){$data['last_inspected_at']=$now;$data['last_inspected_by']=$this->context->userId();}
        (new RoomStatusModel())->update($current['id'],$data);
        (new RoomStatusHistoryModel())->insert(['branch_id'=>$room['branch_id'],'room_id'=>$roomId,'from_status'=>$from,'to_status'=>$to,'changed_by'=>$this->context->userId(),'task_id'=>$taskId,'notes'=>$notes,'created_at'=>$now]);
        if($to==='out_of_service'&&!in_array($room['status'],['out_of_service','maintenance'],true))(new RoomModel())->update($roomId,['status'=>'out_of_service']);
        if($from==='out_of_service'&&$to!=='out_of_service'&&$room['status']==='out_of_service')(new RoomModel())->update($roomId,['status'=>'available']);
        $this->audit->log('housekeeping.room_status_changed','housekeeping_room_status',$current['id'],['status'=>$from],['status'=>$to,'notes'=>$notes]);
        return (new RoomStatusModel())->find($current['id']);
    }

    public function isReady(string $roomId): bool { return $this->isReadyStatus($this->current($roomId)['status']); }
    public function assertReady(string $roomId): void { $status=$this->current($roomId)['status']; if(!$this->isReadyStatus($status))throw new ConflictException("Room is not ready for a guest (housekeeping: {$status}).",['room_id'=>$roomId,'housekeeping_status'=>$status],'ROOM_NOT_READY'); }

    private function isReadyStatus(string $status): bool
    {
        $requires=service('moduleService')->configuration($this->context->requireTenantId(),'housekeeping')['require_housekeeping_inspection']??true;
        return $status==='inspected'||(!$requires&&$status==='clean');
    }

    private function ensure(array $room): array
    {
        $model=new RoomStatusModel(); $existing=$model->where('room_id',$room['id'])->first(); if($existing)return $existing;
        $status=in_array($room['status'],['maintenance','out_of_service'],true)?'out_of_service':'inspected'; $id=$model->create(['branch_id'=>$room['branch_id'],'room_id'=>$room['id'],'status'=>$status]);
        (new RoomStatusHistoryModel())->insert(['branch_id'=>$room['branch_id'],'room_id'=>$room['id'],'from_status'=>null,'to_status'=>$status,'changed_by'=>$this->context->userId(),'notes'=>'Initial housekeeping state','created_at'=>date('Y-m-d H:i:s')]);
        return $model->find($id);
    }
}
