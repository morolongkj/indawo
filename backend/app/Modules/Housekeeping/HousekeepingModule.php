<?php

namespace App\Modules\Housekeeping;

use App\Core\Modules\ModuleDefinition;
use App\Modules\Housekeeping\Models\{RoomStatusModel,TaskModel};
use App\Modules\Housekeeping\Services\{ChecklistService,RoomReadinessProvider,RoomStatusService};
use CodeIgniter\Router\RouteCollection;

final class HousekeepingModule extends ModuleDefinition
{
    public function key(): string { return 'housekeeping'; }
    public function name(): string { return 'Housekeeping'; }
    public function description(): string { return 'Room cleanliness, turnaround tasks, inspections and readiness.'; }
    public function dependencies(): array { return ['accommodation']; }
    public function icon(): string { return 'bi-stars'; }
    public function sortOrder(): int { return 14; }
    public function permissions(): array { return [
        'housekeeping.view'=>'View housekeeping','housekeeping.manage'=>'Manage housekeeping settings',
        'housekeeping.tasks.view'=>'View housekeeping tasks','housekeeping.tasks.create'=>'Create housekeeping tasks',
        'housekeeping.tasks.assign'=>'Assign housekeeping tasks','housekeeping.tasks.start'=>'Start housekeeping tasks',
        'housekeeping.tasks.complete'=>'Complete housekeeping tasks','housekeeping.inspect'=>'Inspect completed cleaning',
        'housekeeping.room_status.update'=>'Update room housekeeping status','housekeeping.staff.view'=>'View housekeeping staff',
        'housekeeping.dashboard.view'=>'View housekeeping dashboard',
    ]; }
    public function navigation(): array { return [['key'=>'housekeeping','label'=>'Housekeeping','icon'=>'bi-stars','route'=>'/housekeeping','permission'=>'housekeeping.view','section'=>'Operations','order'=>62]]; }
    public function settingsSections(): array { return [['key'=>'housekeeping','label'=>'Housekeeping','icon'=>'bi-stars','route'=>'/settings/housekeeping','permission'=>'housekeeping.manage','order'=>45]]; }
    public function defaultConfiguration(): array { return ['require_housekeeping_inspection'=>true,'require_complete_checklist'=>true,'stayover_cleaning_policy'=>'on_request','default_checkout_clean_priority'=>'high','auto_create_checkout_tasks'=>true,'cleaning_target_minutes'=>45]; }
    public function extensions(): array { return ['accommodation.room_readiness'=>[RoomReadinessProvider::class]]; }
    public function dashboardCards(): array { return [
        ['key'=>'housekeeping_dirty','label'=>'Dirty rooms','icon'=>'bi-exclamation-circle','permission'=>'housekeeping.dashboard.view','route'=>'/housekeeping','resolve'=>static fn()=>(new RoomStatusModel())->where('status','dirty')->countAllResults()],
        ['key'=>'housekeeping_pending','label'=>'Housekeeping tasks','icon'=>'bi-stars','permission'=>'housekeeping.dashboard.view','route'=>'/housekeeping','resolve'=>static fn()=>(new TaskModel())->whereIn('status',['pending','assigned','in_progress','completed'])->countAllResults()],
    ]; }
    public function onInstall(string $tenantId): void
    {
        $rooms=new RoomStatusService(service('tenantContext'),service('audit'));$rooms->bootstrap();
        $checklists=new ChecklistService(service('tenantContext'),service('audit'));
        if($checklists->all()===[])$checklists->create(['name'=>'Standard checkout clean','task_type'=>'checkout_clean','description'=>'Default room turnaround checklist','items'=>array_map(static fn($label)=>['label'=>$label,'is_required'=>true],['Change bedding','Clean bathroom','Replace towels','Empty bins','Sweep or mop floor','Refill water and toiletries','Check TV, lights and windows'])]);
    }
    public function routes(RouteCollection $routes): void
    {
        $ns='App\\Modules\\Housekeeping\\Controllers';
        $routes->group('housekeeping',['namespace'=>$ns],static function(RouteCollection $routes):void{
            $routes->get('dashboard','HousekeepingController::dashboard',['filter'=>'permission:housekeeping.dashboard.view']);
            $routes->get('rooms','HousekeepingController::roomsIndex',['filter'=>'permission:housekeeping.view']);
            $routes->put('rooms/(:uuid)/status','HousekeepingController::updateRoom/$1',['filter'=>'permission:housekeeping.room_status.update']);
            $routes->get('staff','HousekeepingController::staff',['filter'=>'permission:housekeeping.staff.view']);
            $routes->get('settings','HousekeepingController::settings',['filter'=>'permission:housekeeping.manage']);$routes->put('settings','HousekeepingController::updateSettings',['filter'=>'permission:housekeeping.manage']);
            $routes->get('tasks','TasksController::index',['filter'=>'permission:housekeeping.tasks.view']);$routes->post('tasks','TasksController::create',['filter'=>'permission:housekeeping.tasks.create']);$routes->get('tasks/(:uuid)','TasksController::show/$1',['filter'=>'permission:housekeeping.tasks.view']);
            $routes->post('tasks/(:uuid)/assign','TasksController::assign/$1',['filter'=>'permission:housekeeping.tasks.assign']);$routes->post('tasks/(:uuid)/start','TasksController::start/$1',['filter'=>'permission:housekeeping.tasks.start']);$routes->post('tasks/(:uuid)/complete','TasksController::complete/$1',['filter'=>'permission:housekeeping.tasks.complete']);$routes->post('tasks/(:uuid)/inspect','TasksController::inspect/$1',['filter'=>'permission:housekeeping.inspect']);$routes->post('tasks/(:uuid)/reject','TasksController::reject/$1',['filter'=>'permission:housekeeping.inspect']);$routes->post('tasks/(:uuid)/cancel','TasksController::cancel/$1',['filter'=>'permission:housekeeping.tasks.assign']);$routes->put('tasks/(:uuid)/checklist/(:uuid)','TasksController::checklistItem/$1/$2',['filter'=>'permission:housekeeping.tasks.complete']);
            $routes->get('checklists','ChecklistsController::index',['filter'=>'permission:housekeeping.manage']);$routes->post('checklists','ChecklistsController::create',['filter'=>'permission:housekeeping.manage']);$routes->put('checklists/(:uuid)','ChecklistsController::update/$1',['filter'=>'permission:housekeeping.manage']);
            $routes->get('issues','RecordsController::issues',['filter'=>'permission:housekeeping.view']);$routes->post('issues','RecordsController::createIssue',['filter'=>'permission:housekeeping.tasks.complete']);$routes->put('issues/(:uuid)','RecordsController::updateIssue/$1',['filter'=>'permission:housekeeping.manage']);
            $routes->post('issues/(:uuid)/photo','RecordsController::uploadIssuePhoto/$1',['filter'=>'permission:housekeeping.tasks.complete']);
            $routes->get('issues/(:uuid)/photo','RecordsController::issuePhoto/$1',['filter'=>'permission:housekeeping.view']);
            $routes->get('lost-found','RecordsController::lostFound',['filter'=>'permission:housekeeping.view']);$routes->post('lost-found','RecordsController::createLostFound',['filter'=>'permission:housekeeping.tasks.complete']);$routes->put('lost-found/(:uuid)','RecordsController::updateLostFound/$1',['filter'=>'permission:housekeeping.manage']);
        });
    }
}
