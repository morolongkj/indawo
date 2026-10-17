<?php

namespace App\Modules\Ticketing\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Ticketing\Models\TicketModel;
use App\Modules\Ticketing\Models\TicketOrderModel;
use App\Modules\Ticketing\Models\TicketTypeModel;
use App\Modules\Ticketing\Services\TicketOrderService;
use App\Modules\Ticketing\Services\TicketScanService;
use App\Modules\Ticketing\Services\TicketTypeService;
use CodeIgniter\HTTP\ResponseInterface;

final class TicketingController extends ApiController
{
    public function types(string $eventId): ResponseInterface
    {
        return $this->ok(TicketTypeService::make()->forEvent($eventId));
    }

    public function saveType(string $eventId, ?string $id = null): ResponseInterface
    {
        $required = $id === null ? 'required' : 'permit_empty';
        $data = $this->validated([
            'name' => $required . '|string|max_length[120]', 'description' => 'permit_empty|string|max_length[500]',
            'kind' => 'permit_empty|in_list[' . implode(',', TicketTypeModel::KINDS) . ']', 'price' => $required . '|decimal|greater_than_equal_to[0]',
            'capacity' => 'permit_empty|is_natural_no_zero', 'sale_starts_at' => 'permit_empty|string|max_length[25]', 'sale_ends_at' => 'permit_empty|string|max_length[25]',
            'max_per_order' => 'permit_empty|is_natural_no_zero|less_than_equal_to[100]', 'max_per_customer' => 'permit_empty|is_natural_no_zero',
            'status' => 'permit_empty|in_list[' . implode(',', TicketTypeModel::STATUSES) . ']', 'sort_order' => 'permit_empty|integer',
        ]);
        $type = TicketTypeService::make()->save($eventId, $data, $id);

        return $id === null ? $this->created($type, 'Ticket type created.') : $this->ok($type, 'Ticket type updated.');
    }

    public function orders(): ResponseInterface
    {
        $filters = $this->validated([
            'event_id' => 'permit_empty|is_uuid', 'customer_id' => 'permit_empty|is_uuid',
            'status' => 'permit_empty|in_list[' . implode(',', TicketOrderModel::STATUSES) . ']', 'source' => 'permit_empty|alpha_dash',
        ], $this->request->getGet() ?? []);

        return $this->paginated(TicketOrderService::make()->paginate($this->listParams(), $filters));
    }

    public function order(string $id): ResponseInterface
    {
        return $this->ok(TicketOrderService::make()->find($id));
    }

    public function sell(): ResponseInterface
    {
        $data = $this->validated([
            'event_id' => 'required|is_uuid', 'items' => 'required|is_array_value', 'customer_id' => 'permit_empty|is_uuid',
            'buyer' => 'permit_empty|is_array_value', 'attendees' => 'permit_empty|is_array_value', 'payment' => 'permit_empty|is_array_value',
            'idempotency_key' => 'permit_empty|regex_match[/^[A-Za-z0-9_.:-]{8,100}$/]',
        ]);
        $data['idempotency_key'] ??= $this->request->getHeaderLine('Idempotency-Key') ?: null;

        return $this->created(TicketOrderService::make()->create($data), 'Tickets reserved.');
    }

    public function cancelOrder(string $id): ResponseInterface
    {
        $data = $this->validated(['reason' => 'required|string|min_length[2]|max_length[500]']);

        return $this->ok(TicketOrderService::make()->cancel($id, $data['reason']), 'Order cancelled.');
    }

    public function tickets(): ResponseInterface
    {
        $filters = $this->validated([
            'event_id' => 'permit_empty|is_uuid', 'customer_id' => 'permit_empty|is_uuid', 'order_id' => 'permit_empty|is_uuid',
            'ticket_type_id' => 'permit_empty|is_uuid', 'status' => 'permit_empty|in_list[' . implode(',', TicketModel::STATUSES) . ']',
        ], $this->request->getGet() ?? []);

        return $this->paginated(TicketOrderService::make()->tickets($this->listParams(50), $filters));
    }

    public function ticket(string $id): ResponseInterface
    {
        return $this->ok(TicketOrderService::make()->ticketWithQr($id));
    }

    public function ticketPdf(string $id): ResponseInterface
    {
        [$bytes, $name] = TicketOrderService::make()->ticketPdf($id);

        return $this->download($bytes, $name);
    }

    public function scan(string $eventId): ResponseInterface
    {
        $data = $this->validated(['code' => 'required|string|max_length[120]', 'gate' => 'permit_empty|string|max_length[60]']);
        (new \App\Modules\Events\Services\EventService($this->context(), service('audit')))->load($eventId);

        return $this->ok(TicketScanService::make()->scan($eventId, $data['code'], $data['gate'] ?? null));
    }

    /** Events a door scanner may check tickets for (needs only ticket.scan). */
    public function scannableEvents(): ResponseInterface
    {
        $rows = (new \App\Modules\Events\Models\EventModel())->whereIn('status', ['published', 'registration_open', 'sold_out', 'in_progress'])
            ->where('ends_at >=', date('Y-m-d H:i:s', strtotime('-1 day')))->orderBy('starts_at')->findAll(50);

        return $this->ok(array_map(static fn ($e) => array_intersect_key($e, array_flip(['id', 'name', 'starts_at', 'ends_at', 'status', 'venue_name'])), $rows));
    }

    public function scanStats(string $eventId): ResponseInterface
    {
        return $this->ok(TicketScanService::make()->stats($eventId));
    }
}
