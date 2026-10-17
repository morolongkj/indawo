<?php

namespace App\Modules\Ticketing\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Money;
use App\Modules\Events\Models\EventModel;
use App\Modules\Ticketing\Models\TicketTypeModel;

final class TicketTypeService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public static function make(): self
    {
        return new self(service('audit'));
    }

    public function forEvent(string $eventId): array
    {
        $this->event($eventId);

        return array_map([$this, 'present'], (new TicketTypeModel())->where('event_id', $eventId)->orderBy('sort_order')->orderBy('price')->findAll());
    }

    public function save(string $eventId, array $data, ?string $id = null): array
    {
        $event = $this->event($eventId);
        if (in_array($event['status'], ['completed', 'cancelled'], true)) {
            throw new ConflictException('Ticket types cannot change on a closed event.', [], 'EVENT_NOT_EDITABLE');
        }
        $existing = $id !== null ? ((new TicketTypeModel())->where('event_id', $eventId)->find($id) ?? throw new NotFoundException('Ticket type not found.')) : null;
        $row = array_intersect_key($data, array_flip(['name', 'description', 'kind', 'max_per_order', 'max_per_customer', 'status', 'sort_order']));
        $row['event_id'] = $eventId;
        if (array_key_exists('price', $data) || $existing === null) {
            $row['price'] = Money::round($data['price'] ?? 0);
        }
        if (($row['kind'] ?? $existing['kind'] ?? 'general') === 'complimentary') {
            $row['price'] = 0;
        }
        if ($existing === null) {
            $row['currency'] = service('tenantContext')->tenant()['currency'] ?? 'LSL';
        }
        if (array_key_exists('capacity', $data)) {
            $row['capacity'] = $data['capacity'] === null || $data['capacity'] === '' ? null : (int) $data['capacity'];
            if ($row['capacity'] !== null && $existing !== null && $row['capacity'] < (int) $existing['sold_count']) {
                throw new ValidationException('Capacity cannot be lower than tickets already sold.', ['capacity' => 'Minimum ' . $existing['sold_count'] . '.']);
            }
        }
        foreach (['sale_starts_at', 'sale_ends_at'] as $field) {
            if (array_key_exists($field, $data)) {
                $row[$field] = empty($data[$field]) ? null : (($t = strtotime((string) $data[$field])) !== false ? date('Y-m-d H:i:s', $t) : throw new ValidationException('Invalid date.', [$field => 'Invalid date.']));
            }
        }
        $starts = $row['sale_starts_at'] ?? $existing['sale_starts_at'] ?? null;
        $ends = $row['sale_ends_at'] ?? $existing['sale_ends_at'] ?? null;
        if ($starts !== null && $ends !== null && $ends <= $starts) {
            throw new ValidationException('Sales must end after they start.', ['sale_ends_at' => 'End must be after start.']);
        }

        if ($existing !== null) {
            (new TicketTypeModel())->update($id, $row);
            $this->audit->log('ticket_type.updated', 'ticket_type', $id, array_intersect_key($existing, $row), $row);
        } else {
            $id = (new TicketTypeModel())->create($row);
            $this->audit->log('ticket_type.created', 'ticket_type', $id, null, $row);
        }

        return $this->present((new TicketTypeModel())->find($id));
    }

    /** Ticket types currently purchasable by the public. */
    public function publicForEvent(array $event): array
    {
        $now = date('Y-m-d H:i:s');
        $types = (new TicketTypeModel())->where('event_id', $event['id'])->where('status', 'active')->where('kind !=', 'complimentary')->orderBy('sort_order')->orderBy('price')->findAll();

        return array_values(array_map(function (array $type) use ($now, $event): array {
            $onSale = $event['status'] === 'registration_open'
                && ($type['sale_starts_at'] === null || $type['sale_starts_at'] <= $now)
                && ($type['sale_ends_at'] === null || $type['sale_ends_at'] >= $now);
            $p = $this->present($type);

            return [...array_intersect_key($p, array_flip(['id', 'name', 'description', 'kind', 'price', 'currency', 'max_per_order', 'sale_starts_at', 'sale_ends_at', 'remaining'])), 'on_sale' => $onSale && ($p['remaining'] === null || $p['remaining'] > 0)];
        }, $types));
    }

    private function present(array $type): array
    {
        $type['remaining'] = $type['capacity'] === null ? null : max(0, (int) $type['capacity'] - (int) $type['sold_count']);

        return $type;
    }

    private function event(string $eventId): array
    {
        return (new EventModel())->find($eventId) ?? throw new NotFoundException('Event not found.');
    }
}
