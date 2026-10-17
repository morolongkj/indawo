<?php

namespace App\Modules\Events\Controllers;

use App\Core\Http\ApiController;
use App\Core\Portal\PortalScope;
use App\Modules\Events\Models\EventAttendeeModel;
use App\Modules\Events\Models\EventModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Customer portal: events the customer organises (linked bookings) or attends. */
final class PortalEventsController extends ApiController
{
    public function index(): ResponseInterface
    {
        if (! PortalScope::isFull()) {
            return $this->ok([]);
        }
        $customerId = PortalScope::customerId();
        $attending = array_column((new EventAttendeeModel())->select('event_id')->where('customer_id', $customerId)->where('status !=', 'cancelled')->findAll(), 'event_id');
        $model = (new EventModel())->whereNotIn('status', ['draft'])->groupStart()->where('customer_id', $customerId);
        if ($attending !== []) {
            $model->orWhereIn('id', array_values(array_unique($attending)));
        }
        $rows = $model->groupEnd()->orderBy('starts_at', 'desc')->findAll(100);

        return $this->ok(array_map(static fn ($e) => [
            ...array_intersect_key($e, array_flip(['id', 'slug', 'name', 'summary', 'event_type', 'status', 'starts_at', 'ends_at', 'venue_name', 'city'])),
            'role' => $e['customer_id'] === $customerId ? 'organiser' : 'attendee',
        ], $rows));
    }
}
