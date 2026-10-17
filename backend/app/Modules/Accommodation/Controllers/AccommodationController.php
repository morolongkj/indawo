<?php
namespace App\Modules\Accommodation\Controllers;
use App\Core\Http\ApiController;
use App\Modules\Accommodation\Models\{RoomModel,StayModel};
use App\Modules\Accommodation\Services\{AccommodationPricingService,AccommodationSearchService};
use App\Modules\Resources\Services\AvailabilityService;
use CodeIgniter\HTTP\ResponseInterface;
final class AccommodationController extends ApiController
{
    public function dashboard():ResponseInterface{$today=date('Y-m-d');return $this->ok(['check_ins'=>(new StayModel())->where('check_in_date',$today)->whereIn('status',['reserved','confirmed'])->countAllResults(),'check_outs'=>(new StayModel())->where('check_out_date',$today)->where('status','checked_in')->countAllResults(),'occupied'=>(new RoomModel())->where('status','occupied')->countAllResults(),'available'=>(new RoomModel())->where('status','available')->countAllResults(),'reserved'=>(new RoomModel())->where('status','reserved')->countAllResults(),'out_of_service'=>(new RoomModel())->whereIn('status',['out_of_service','maintenance'])->countAllResults()]);}
    public function search():ResponseInterface{$q=$this->validated(['branch_id'=>'permit_empty|is_uuid','check_in'=>'required|valid_date[Y-m-d]','check_out'=>'required|valid_date[Y-m-d]','adults'=>'required|is_natural_no_zero','children'=>'permit_empty|is_natural','rooms'=>'required|is_natural_no_zero','room_type_id'=>'permit_empty|is_uuid','rate_plan_id'=>'permit_empty|is_uuid'],$this->request->getGet()??[]);return $this->ok($this->searcher()->search($q));}
    public function settings():ResponseInterface{return $this->ok(service('moduleService')->configuration($this->context()->requireTenantId(),'accommodation'));}
    public function updateSettings():ResponseInterface{$d=$this->validated(['default_check_in_time'=>'permit_empty|regex_match[/^([01]\d|2[0-3]):[0-5]\d$/]','default_check_out_time'=>'permit_empty|regex_match[/^([01]\d|2[0-3]):[0-5]\d$/]','minimum_age_to_book'=>'permit_empty|is_natural_no_zero','children_age_limit'=>'permit_empty|is_natural','public_booking_enabled'=>'permit_empty|bool_like','allocate_on_booking'=>'permit_empty|bool_like']);return $this->ok(service('moduleService')->updateConfiguration($this->context()->requireTenantId(),'accommodation',$d),'Accommodation settings saved.');}
    private function searcher():AccommodationSearchService{return new AccommodationSearchService(new AvailabilityService($this->context(),service('moduleService')),new AccommodationPricingService());}
}
