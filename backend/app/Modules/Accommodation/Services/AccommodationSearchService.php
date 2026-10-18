<?php
namespace App\Modules\Accommodation\Services;
use App\Core\Exceptions\ValidationException;
use App\Modules\Accommodation\Models\RatePlanModel;
use App\Modules\Accommodation\Models\RoomModel;
use App\Modules\Accommodation\Models\RoomTypeModel;
use App\Modules\Resources\Services\AvailabilityService;
use App\Modules\Resources\Services\ResourceService;

final class AccommodationSearchService
{
    public function __construct(private readonly AvailabilityService $availability, private readonly AccommodationPricingService $pricing){}
    public function search(array $q,bool $public=false): array
    {
        $checkIn=(string)($q['check_in']??''); $checkOut=(string)($q['check_out']??''); $nights=$this->pricing->nights($checkIn,$checkOut); $rooms=max(1,(int)($q['rooms']??1)); $adults=max(1,(int)($q['adults']??1)); $children=max(0,(int)($q['children']??0));
        $types=(new RoomTypeModel())->where('status','active'); if(!empty($q['branch_id']))$types->where('branch_id',$q['branch_id']); if(!empty($q['room_type_id']))$types->where('id',$q['room_type_id']); $types=$types->orderBy('base_rate')->findAll(100);
        $plans=(new RatePlanModel())->where('active',1); if(!empty($q['rate_plan_id']))$plans->where('id',$q['rate_plan_id']); $plans=$plans->orderBy('name')->findAll(100); $out=[];
        foreach($types as $type){ $physical=(new RoomModel())->where('room_type_id',$type['id'])->whereIn('status',['available','reserved','occupied'])->countAllResults(); if($physical<$rooms)continue; $resource=(new \App\Modules\Resources\Models\ResourceModel())->find($type['inventory_resource_id']); if(!$resource||($public&&!(int)$resource['publicly_bookable']))continue; $available=$this->availability->check($resource,$checkIn,$checkOut,$rooms); if(!$available->isAvailable())continue;
            foreach($plans as $plan){ if($plan['branch_id']&&$plan['branch_id']!==$type['branch_id'])continue; try{$quote=$this->pricing->quote($type['id'],$plan['id'],$checkIn,$checkOut,$rooms,$adults,$children);}catch(ValidationException){continue;} $out[]=['room_type'=>$this->presentType($type,$resource),'rate_plan'=>$plan,'available_quantity'=>max(0,$physical-$available->peakLoad),'nights'=>$nights,'quote'=>$quote]; }
        }
        return ['check_in'=>$checkIn,'check_out'=>$checkOut,'nights'=>$nights,'adults'=>$adults,'children'=>$children,'rooms'=>$rooms,'items'=>$out];
    }
    public function roomType(string $id): array { $type=(new RoomTypeModel())->find($id)??throw new \App\Core\Exceptions\NotFoundException('Room type not found.'); $resource=(new \App\Modules\Resources\Models\ResourceModel())->find($type['inventory_resource_id']); return $this->presentType($type,$resource??[]); }
    private function presentType(array $type,array $resource): array { return ['id'=>$type['id'],'branch_id'=>$type['branch_id'],'inventory_resource_id'=>$type['inventory_resource_id'],'name'=>$type['name'],'code'=>$type['code'],'description'=>$type['description'],'maximum_adults'=>(int)$type['maximum_adults'],'maximum_children'=>(int)$type['maximum_children'],'maximum_occupancy'=>(int)$type['maximum_occupancy'],'base_rate'=>(float)$type['base_rate'],'currency'=>$type['currency'],'bed_configuration'=>$type['bed_configuration']?:[],'minimum_stay_nights'=>(int)$type['minimum_stay_nights'],'maximum_stay_nights'=>$type['maximum_stay_nights']===null?null:(int)$type['maximum_stay_nights'],'image_urls'=>array_values(array_filter(array_map(static fn($p)=>service('storage')->publicUrl($p),$resource['images']??[]))),'publicly_bookable'=>(bool)($resource['publicly_bookable']??false)]; }
}
