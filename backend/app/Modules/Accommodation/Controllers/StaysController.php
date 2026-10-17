<?php
namespace App\Modules\Accommodation\Controllers;
use App\Core\Http\ApiController;
use App\Modules\Accommodation\Models\StayModel;
use App\Modules\Accommodation\Services\{AccommodationPricingService,StayService};
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Resources\Services\{AvailabilityService,PricingService};
use CodeIgniter\HTTP\ResponseInterface;
final class StaysController extends ApiController
{
    public function index():ResponseInterface{$q=$this->request->getGet()??[];$f=$this->validated(['branch_id'=>'permit_empty|is_uuid','status'=>'permit_empty|in_list['.implode(',',StayModel::STATUSES).']','from'=>'permit_empty|valid_date[Y-m-d]','to'=>'permit_empty|valid_date[Y-m-d]'],$q);return $this->paginated($this->s()->paginate($this->listParams(),$f));}
    public function show(string $id):ResponseInterface{return $this->ok($this->s()->find($id));}
    public function create():ResponseInterface{return $this->created($this->s()->create($this->validated($this->createRules())),'Stay created and confirmed.');}
    public function allocate(string $id):ResponseInterface{$d=$this->validated(['stay_room_id'=>'required|is_uuid','room_id'=>'required|is_uuid','replace_allocation_id'=>'permit_empty|is_uuid','notes'=>'permit_empty|string|max_length[1000]']);return $this->ok($this->s()->allocate($id,$d),'Room allocated.');}
    public function checkIn(string $id):ResponseInterface{return $this->ok($this->s()->checkIn($id),'Guest checked in.');} public function checkOut(string $id):ResponseInterface{return $this->ok($this->s()->checkOut($id),'Stay checked out.');}
    public function cancel(string $id):ResponseInterface{$d=$this->validated(['reason'=>'required|string|min_length[2]|max_length[500]']);return $this->ok($this->s()->cancel($id,$d['reason']),'Stay cancelled.');} public function noShow(string $id):ResponseInterface{return $this->ok($this->s()->noShow($id),'Stay marked no-show.');}
    public function assignGuest(string $id,string $guestId):ResponseInterface{$d=$this->validated(['stay_room_id'=>'permit_empty|is_uuid','room_allocation_id'=>'permit_empty|is_uuid']);return $this->ok($this->s()->assignGuest($id,$guestId,$d),'Guest room assignment updated.');}
    private function createRules():array{return ['branch_id'=>'required|is_uuid','customer_id'=>'required|is_uuid','booking_id'=>'permit_empty|is_uuid','title'=>'permit_empty|string|max_length[191]','group_name'=>'permit_empty|string|max_length[191]','check_in'=>'required|valid_date[Y-m-d]','check_out'=>'required|valid_date[Y-m-d]','adults'=>'required|is_natural_no_zero','children'=>'permit_empty|is_natural','estimated_arrival_time'=>'permit_empty|regex_match[/^([01]\d|2[0-3]):[0-5]\d$/]','special_requests'=>'permit_empty|string|max_length[5000]','rooms'=>'required|is_array_value','guests'=>'permit_empty|is_array_value','extras'=>'permit_empty|is_array_value'];}
    private function s():StayService{$a=new AvailabilityService($this->context(),service('moduleService'));return new StayService($this->context(),new BookingService($this->context(),$a,new PricingService($this->context()),service('audit')),new AccommodationPricingService(),service('audit'));}
}
