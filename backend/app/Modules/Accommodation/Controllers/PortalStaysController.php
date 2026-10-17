<?php

namespace App\Modules\Accommodation\Controllers;

use App\Core\Exceptions\NotFoundException;
use App\Core\Http\ApiController;
use App\Core\Portal\PortalScope;
use App\Core\Support\Paginator;
use App\Modules\Accommodation\Models\ExtraModel;
use App\Modules\Accommodation\Models\RoomTypeModel;
use App\Modules\Accommodation\Models\StayExtraModel;
use App\Modules\Accommodation\Models\StayModel;
use App\Modules\Accommodation\Models\StayRoomModel;
use App\Modules\Bookings\Models\BookingModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Customer portal: stays (no internal room assignments or staff notes). */
final class PortalStaysController extends ApiController
{
    public function index(): ResponseInterface
    {
        $model = PortalScope::apply((new StayModel())->where('customer_id', PortalScope::customerId()), PortalScope::bookingIds(), 'booking_id');
        $page = Paginator::paginate($model, $this->listParams(), [], ['check_in_date', 'created_at'], 'check_in_date');
        $page['items'] = array_map(fn ($s) => $this->present($s, false), $page['items']);

        return $this->paginated($page);
    }

    public function show(string $id): ResponseInterface
    {
        $stay = (new StayModel())->where('customer_id', PortalScope::customerId())->find($id) ?? throw new NotFoundException('Stay not found.');
        PortalScope::assert(PortalScope::bookingIds(), $stay['booking_id']);

        return $this->ok($this->present($stay, true));
    }

    private function present(array $stay, bool $detail): array
    {
        $booking = (new BookingModel())->find($stay['booking_id']);
        $out = array_intersect_key($stay, array_flip(['id', 'booking_id', 'check_in_date', 'check_out_date', 'number_of_nights', 'adults', 'children', 'status', 'group_name', 'estimated_arrival_time', 'special_requests']));
        $out['booking'] = $booking ? array_intersect_key($booking, array_flip(['id', 'booking_number', 'status', 'currency', 'total'])) : null;
        if ($detail) {
            $types = array_column((new RoomTypeModel())->withDeleted()->findAll(), 'name', 'id');
            $out['rooms'] = array_map(static fn ($r) => ['room_type' => $types[$r['room_type_id']] ?? 'Room', 'quantity' => (int) $r['quantity'], 'adults' => (int) $r['adults'], 'children' => (int) $r['children'], 'room_total' => $r['room_total']], (new StayRoomModel())->where('stay_id', $stay['id'])->findAll());
            $extras = (new StayExtraModel())->where('stay_id', $stay['id'])->findAll();
            $names = $extras === [] ? [] : array_column((new ExtraModel())->whereIn('id', array_column($extras, 'extra_id'))->findAll(), 'name', 'id');
            $out['extras'] = array_map(static fn ($x) => ['name' => $names[$x['extra_id']] ?? 'Extra', 'quantity' => (int) $x['quantity'], 'total' => $x['total']], $extras);
        }

        return $out;
    }
}
