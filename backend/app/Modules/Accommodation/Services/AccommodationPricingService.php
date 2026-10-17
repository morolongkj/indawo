<?php

namespace App\Modules\Accommodation\Services;

use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Modules\Accommodation\Models\ExtraModel;
use App\Modules\Accommodation\Models\RateModel;
use App\Modules\Accommodation\Models\RatePlanModel;
use App\Modules\Accommodation\Models\RoomTypeModel;
use DateTimeImmutable;

/** Date-based hotel pricing. Checkout is exclusive; browser/server timezone offsets never enter night arithmetic. */
final class AccommodationPricingService
{
    public function nights(string $checkIn, string $checkOut): int
    {
        $in = $this->date($checkIn, 'check_in'); $out = $this->date($checkOut, 'check_out');
        $nights = (int) $in->diff($out)->format('%r%a');
        if ($nights < 1) throw new ValidationException('Check-out must be after check-in.', ['check_out' => 'Choose a date after check-in.']);
        return $nights;
    }

    public function quote(string $roomTypeId, string $ratePlanId, string $checkIn, string $checkOut, int $quantity, int $adults, int $children, array $extras = []): array
    {
        $type = (new RoomTypeModel())->find($roomTypeId) ?? throw new NotFoundException('Room type not found.');
        $plan = (new RatePlanModel())->find($ratePlanId) ?? throw new NotFoundException('Rate plan not found.');
        if (! (int) $plan['active'] || $type['status'] !== 'active') throw new ValidationException('The selected room type or rate plan is unavailable.');
        $quantity = max(1, $quantity); $adults = max(0, $adults); $children = max(0, $children); $nights = $this->nights($checkIn, $checkOut);
        $min = max((int) $type['minimum_stay_nights'], (int) ($plan['minimum_stay_nights'] ?? 0));
        $maxValues = array_filter([(int) ($type['maximum_stay_nights'] ?? 0), (int) ($plan['maximum_stay_nights'] ?? 0)]);
        $max = $maxValues === [] ? 0 : min($maxValues);
        if ($nights < $min) throw new ValidationException("Minimum stay is {$min} night(s).", ['check_out'=>'Stay is too short.']);
        if ($max && $nights > $max) throw new ValidationException("Maximum stay is {$max} night(s).", ['check_out'=>'Stay is too long.']);
        if ($adults + $children > (int) $type['maximum_occupancy'] * $quantity || $adults > (int) $type['maximum_adults'] * $quantity || $children > (int) $type['maximum_children'] * $quantity) throw new ValidationException('Guest counts exceed room occupancy.', ['guests'=>'Choose more rooms or another room type.']);

        $rates = (new RateModel())->where('room_type_id',$roomTypeId)->where('rate_plan_id',$ratePlanId)->where('active',1)->findAll();
        $lines=[]; $date=$this->date($checkIn,'check_in');
        for($i=0;$i<$nights;$i++,$date=$date->modify('+1 day')) {
            $match=$this->resolve($rates,$date); $amount=(float)($match['amount']??$type['base_rate']);
            $extraAdults=max(0,$adults-(int)$type['maximum_adults']*$quantity); $extraChildren=max(0,$children-(int)$type['maximum_children']*$quantity);
            $nightTotal=$amount*$quantity+$extraAdults*(float)($match['extra_adult_amount']??0)+$extraChildren*(float)($match['extra_child_amount']??0);
            $lines[]=['date'=>$date->format('Y-m-d'),'rooms'=>$quantity,'unit_price'=>round($amount,2),'amount'=>round($nightTotal,2),'rate'=>$match['name']??'Base rate'];
        }
        $roomTotal=round(array_sum(array_column($lines,'amount')),2); $extraLines=[];
        foreach($extras as $input){ $extra=(new ExtraModel())->find((string)($input['extra_id']??'')); if(!$extra || !(int)$extra['active']) throw new ValidationException('Unknown accommodation extra.',['extras'=>'Invalid extra.']); $qty=max(1,(int)($input['quantity']??1)); $persons=max(1,(int)($input['persons']??($adults+$children))); $mult=match($extra['pricing_type']){'per_night'=>$nights,'per_person'=>$persons,'per_person_per_night'=>$persons*$nights,default=>$qty}; $total=round((float)$extra['price']*$mult,2); $extraLines[]=['extra_id'=>$extra['id'],'name'=>$extra['name'],'pricing_type'=>$extra['pricing_type'],'quantity'=>$qty,'persons'=>$persons,'nights'=>$nights,'unit_price'=>(float)$extra['price'],'total'=>$total]; }
        return ['room_type_id'=>$type['id'],'rate_plan_id'=>$plan['id'],'room_type'=>$type['name'],'rate_plan'=>$plan['name'],'currency'=>$type['currency'],'check_in'=>$checkIn,'check_out'=>$checkOut,'nights'=>$nights,'quantity'=>$quantity,'adults'=>$adults,'children'=>$children,'nightly_breakdown'=>$lines,'room_total'=>$roomTotal,'extras'=>$extraLines,'extras_total'=>round(array_sum(array_column($extraLines,'total')),2),'total'=>round($roomTotal+array_sum(array_column($extraLines,'total')),2)];
    }

    private function resolve(array $rates, DateTimeImmutable $date): ?array
    {
        $ymd=$date->format('Y-m-d'); $day=(int)$date->format('N'); $weight=['promotional'=>4,'seasonal'=>3,'day_of_week'=>2,'base'=>1];
        $matches=array_values(array_filter($rates,static fn($r)=>($r['start_date']===null||$r['start_date']<=$ymd)&&($r['end_date']===null||$r['end_date']>=$ymd)&&(($r['days_of_week']??[])===[]||in_array($day,array_map('intval',$r['days_of_week']),true))));
        usort($matches,static fn($a,$b)=>[($weight[$b['rate_kind']]??0),(int)$b['priority'],$b['created_at']]<=>[($weight[$a['rate_kind']]??0),(int)$a['priority'],$a['created_at']]);
        return $matches[0]??null;
    }
    private function date(string $value,string $field): DateTimeImmutable { if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)) throw new ValidationException('Use ISO property dates.',[''.$field=>'Use YYYY-MM-DD.']); $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value); if(!$date||$date->format('Y-m-d')!==$value) throw new ValidationException('Invalid property date.',[$field=>'Invalid date.']); return $date; }
}
