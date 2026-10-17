<?php

namespace App\Modules\Ticketing\Controllers;

use App\Core\Exceptions\NotFoundException;
use App\Core\Http\ApiController;
use App\Core\Portal\PortalScope;
use App\Core\Support\Paginator;
use App\Modules\Events\Models\EventModel;
use App\Modules\Ticketing\Models\TicketModel;
use App\Modules\Ticketing\Models\TicketOrderModel;
use App\Modules\Ticketing\Models\TicketTypeModel;
use App\Modules\Ticketing\Services\TicketOrderService;
use CodeIgniter\HTTP\ResponseInterface;

/** Customer portal: ticket orders and downloadable QR tickets. */
final class PortalTicketsController extends ApiController
{
    public function tickets(): ResponseInterface
    {
        $model = PortalScope::apply((new TicketModel())->where('customer_id', PortalScope::customerId())->whereIn('status', ['reserved', 'issued', 'checked_in', 'cancelled', 'refunded']), PortalScope::ticketOrderIds(), 'order_id');
        $page = Paginator::paginate($model, $this->listParams(50), [], ['created_at'], 'created_at');
        $events = array_column((new EventModel())->whereIn('id', array_unique(array_column($page['items'], 'event_id')) ?: [''])->findAll(), null, 'id');
        $types = array_column((new TicketTypeModel())->findAll(), 'name', 'id');
        $page['items'] = array_map(static fn ($t) => [
            ...array_intersect_key($t, array_flip(['id', 'order_id', 'ticket_number', 'status', 'attendee_name', 'issued_at', 'checked_in_at'])),
            'ticket_type' => $types[$t['ticket_type_id']] ?? null,
            'event' => isset($events[$t['event_id']]) ? array_intersect_key($events[$t['event_id']], array_flip(['id', 'name', 'starts_at', 'ends_at', 'venue_name', 'city'])) : null,
        ], $page['items']);

        return $this->paginated($page);
    }

    public function ticket(string $id): ResponseInterface
    {
        $this->own($id);

        return $this->ok(TicketOrderService::make()->ticketWithQr($id, PortalScope::customerId()));
    }

    public function pdf(string $id): ResponseInterface
    {
        $this->own($id);
        [$bytes, $name] = TicketOrderService::make()->ticketPdf($id, PortalScope::customerId());

        return $this->download($bytes, $name);
    }

    public function orders(): ResponseInterface
    {
        $model = PortalScope::apply((new TicketOrderModel())->where('customer_id', PortalScope::customerId()), PortalScope::ticketOrderIds());
        $page = Paginator::paginate($model, $this->listParams(), ['order_number'], ['created_at']);
        $page['items'] = array_map(static fn ($o) => array_intersect_key($o, array_flip(['id', 'order_number', 'event_id', 'status', 'quantity', 'total', 'currency', 'invoice_id', 'reserved_until', 'paid_at', 'created_at'])), $page['items']);

        return $this->paginated($page);
    }

    private function own(string $id): array
    {
        $ticket = (new TicketModel())->where('customer_id', PortalScope::customerId())->find($id) ?? throw new NotFoundException('Ticket not found.');
        PortalScope::assert(PortalScope::ticketOrderIds(), $ticket['order_id']);

        return $ticket;
    }
}
