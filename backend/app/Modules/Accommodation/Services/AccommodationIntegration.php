<?php

namespace App\Modules\Accommodation\Services;

use App\Modules\Accommodation\Models\RoomAllocationModel;
use App\Modules\Accommodation\Models\RoomModel;
use App\Modules\Accommodation\Models\StayModel;

/**
 * Keeps stays in step with their booking when the booking changes outside
 * the stay workflow — e.g. Finance confirming it once the deposit is paid,
 * or staff cancelling the whole booking.
 */
final class AccommodationIntegration
{
    public static function onBookingStatusChanged(array $event): void
    {
        $context = service('tenantContext');
        if (! $context->hasTenant() || ! service('moduleService')->isEnabled('accommodation', $context->tenantId())) {
            return;
        }
        $to = $event['to'] ?? null;
        if ($to === 'confirmed') {
            foreach ((new StayModel())->where('booking_id', $event['booking_id'])->where('status', 'reserved')->findAll() as $stay) {
                (new StayModel())->update($stay['id'], ['status' => 'confirmed']);
                service('audit')->log('accommodation.stay_confirmed', 'accommodation_stay', $stay['id'], ['status' => 'reserved'], ['status' => 'confirmed'], ['reason' => 'Booking confirmed']);
            }
        } elseif ($to === 'cancelled') {
            foreach ((new StayModel())->where('booking_id', $event['booking_id'])->whereIn('status', ['reserved', 'confirmed'])->findAll() as $stay) {
                foreach ((new RoomAllocationModel())->where('stay_id', $stay['id'])->where('released_at', null)->findAll() as $allocation) {
                    (new RoomAllocationModel())->update($allocation['id'], ['released_at' => date('Y-m-d H:i:s')]);
                    (new RoomModel())->update($allocation['room_id'], ['status' => 'available']);
                }
                (new StayModel())->update($stay['id'], ['status' => 'cancelled']);
                service('audit')->log('accommodation.stay_cancelled', 'accommodation_stay', $stay['id'], ['status' => $stay['status']], ['status' => 'cancelled'], ['reason' => 'Booking cancelled']);
            }
        }
    }
}
