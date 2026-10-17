<?php
namespace App\Modules\Housekeeping\Controllers;
use App\Core\Http\ApiController;use App\Modules\Housekeeping\Models\TaskModel;use App\Modules\Housekeeping\Services\ChecklistService;use CodeIgniter\HTTP\ResponseInterface;
final class ChecklistsController extends ApiController
{
 private function s():ChecklistService{return new ChecklistService($this->context(),service('audit'));}
 private function rules(bool $create):array{$r=$create?'required':'permit_empty';return ['branch_id'=>'permit_empty|is_uuid','room_type_id'=>'permit_empty|is_uuid','task_type'=>'permit_empty|in_list['.implode(',',TaskModel::TYPES).']','name'=>"{$r}|string|max_length[120]",'description'=>'permit_empty|string|max_length[2000]','active'=>'permit_empty|bool_like','items'=>'permit_empty|is_array_value'];}
 public function index():ResponseInterface{return $this->ok($this->s()->all());} public function create():ResponseInterface{return $this->created($this->s()->create($this->validated($this->rules(true))),'Checklist created.');} public function update(string $id):ResponseInterface{return $this->ok($this->s()->update($id,$this->validated($this->rules(false))),'Checklist updated.');}
}
