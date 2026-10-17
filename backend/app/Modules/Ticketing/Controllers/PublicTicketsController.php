<?php

namespace App\Modules\Ticketing\Controllers;

use App\Core\Exceptions\NotFoundException;
use App\Core\Http\ApiController;
use App\Modules\Events\Models\EventModel;
use App\Modules\Ticketing\Services\TicketOrderService;
use App\Modules\Ticketing\Services\TicketTypeService;
use CodeIgniter\HTTP\ResponseInterface;

final class PublicTicketsController extends ApiController
{
    public function types(string $slug, string $eventSlug): ResponseInterface
    {
        return $this->ok(TicketTypeService::make()->publicForEvent($this->event($eventSlug)));
    }

    public function order(string $slug, string $eventSlug): ResponseInterface
    {
        $event = $this->event($eventSlug);
        $data = $this->validated([
            'items' => 'required|is_array_value', 'buyer' => 'required|is_array_value', 'attendees' => 'permit_empty|is_array_value',
            'marketplace_ref' => 'permit_empty|string|max_length[60]', 'idempotency_key' => 'permit_empty|regex_match[/^[A-Za-z0-9_.:-]{8,100}$/]',
        ]);
        $order = TicketOrderService::make()->create([...$data, 'event_id' => $event['id']], true);
        $portal = \App\Modules\Portal\Services\PortalAccessService::make()->linkFor($order['customer_id'], 'ticket_order:' . $order['id']);

        return $this->created([
            'order_number' => $order['order_number'], 'status' => $order['status'], 'total' => (float) $order['total'], 'currency' => $order['currency'],
            'reserved_until' => $order['reserved_until'], 'quantity' => (int) $order['quantity'], 'portal_url' => $portal,
        ], 'Tickets reserved.');
    }

    private function event(string $eventSlug): array
    {
        return (new EventModel())->where('slug', $eventSlug)->whereIn('status', EventModel::PUBLIC_STATUSES)->whereIn('visibility', ['public', 'unlisted'])->first()
            ?? throw new NotFoundException('Event not found.');
    }
}
