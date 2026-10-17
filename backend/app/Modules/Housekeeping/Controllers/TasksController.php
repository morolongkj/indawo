<?php
namespace App\Modules\Housekeeping\Controllers;
use App\Core\Http\ApiController;use App\Modules\Housekeeping\Models\TaskModel;use App\Modules\Housekeeping\Services\{ChecklistService,RoomStatusService,TaskService};use CodeIgniter\HTTP\ResponseInterface;
final class TasksController extends ApiController
{
 private function s():TaskService{$rooms=new RoomStatusService($this->context(),service('audit'));return new TaskService($this->context(),service('audit'),$rooms,new ChecklistService($this->context(),service('audit')));}
 public function index():ResponseInterface{$f=$this->validated(['branch_id'=>'permit_empty|is_uuid','room_id'=>'permit_empty|is_uuid','status'=>'permit_empty|in_list['.implode(',',TaskModel::STATUSES).']','priority'=>'permit_empty|in_list['.implode(',',TaskModel::PRIORITIES).']','task_type'=>'permit_empty|in_list['.implode(',',TaskModel::TYPES).']','assigned_to'=>'permit_empty|is_uuid','mine'=>'permit_empty|bool_like'],$this->request->getGet()??[]);return $this->paginated($this->s()->paginate($this->listParams(50),$f));}
 public function show(string $id):ResponseInterface{return $this->ok($this->s()->find($id));}
 public function create():ResponseInterface{$d=$this->validated(['room_id'=>'required|is_uuid','stay_id'=>'permit_empty|is_uuid','task_type'=>'required|in_list['.implode(',',TaskModel::TYPES).']','priority'=>'permit_empty|in_list['.implode(',',TaskModel::PRIORITIES).']','assigned_to'=>'permit_empty|is_uuid','scheduled_for'=>'permit_empty|valid_date[Y-m-d H:i:s]','notes'=>'permit_empty|string|max_length[5000]']);return $this->created($this->s()->create($d),'Housekeeping task created.');}
 public function assign(string $id):ResponseInterface{$d=$this->validated(['assigned_to'=>'required|is_uuid']);return $this->ok($this->s()->assign($id,$d['assigned_to']),'Task assigned.');}
 public function start(string $id):ResponseInterface{return $this->ok($this->s()->start($id),'Cleaning started.');}
 public function complete(string $id):ResponseInterface{$d=$this->validated(['notes'=>'permit_empty|string|max_length[5000]']);return $this->ok($this->s()->complete($id,$d['notes']??null),'Cleaning completed.');}
 public function inspect(string $id):ResponseInterface{$d=$this->validated(['notes'=>'permit_empty|string|max_length[5000]']);return $this->ok($this->s()->inspect($id,$d['notes']??null),'Inspection approved.');}
 public function reject(string $id):ResponseInterface{$d=$this->validated(['reason'=>'required|string|min_length[2]|max_length[2000]']);return $this->ok($this->s()->reject($id,$d['reason']),'Cleaning rejected.');}
 public function cancel(string $id):ResponseInterface{$d=$this->validated(['reason'=>'required|string|min_length[2]|max_length[2000]']);return $this->ok($this->s()->cancel($id,$d['reason']),'Task cancelled.');}
 public function checklistItem(string $id,string $itemId):ResponseInterface{$d=$this->validated(['completed'=>'required|bool_like']);$items=(new ChecklistService($this->context(),service('audit')))->setItem($id,$itemId,filter_var($d['completed'],FILTER_VALIDATE_BOOLEAN));return $this->ok($items,'Checklist updated.');}
}
