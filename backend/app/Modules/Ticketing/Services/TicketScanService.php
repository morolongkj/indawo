<?php

namespace App\Modules\Ticketing\Services;

use App\Core\Audit\AuditService;
use App\Core\Tenancy\TenantContext;
use App\Modules\Events\Models\EventAttendeeModel;
use App\Modules\Ticketing\Models\TicketCheckinModel;
use App\Modules\Ticketing\Models\TicketModel;
use App\Modules\Ticketing\Models\TicketTypeModel;

/**
 * Door scanning. The check-in itself is a single conditional UPDATE
 * (status = 'issued' → 'checked_in'), so when two scanners read the same
 * ticket at the same moment exactly one wins and the other sees ALREADY_USED.
 */
final class TicketScanService
{
    public const VALID = 'valid';
    public const ALREADY_USED = 'already_used';
    public const INVALID = 'invalid';
    public const CANCELLED = 'cancelled';
    public const WRONG_EVENT = 'wrong_event';
    public const NOT_PAID = 'not_paid';

    public function __construct(private readonly TenantContext $context, private readonly AuditService $audit)
    {
    }

    public static function make(): self
    {
        return new self(service('tenantContext'), service('audit'));
    }

    /** @return array{result:string, message:string, ticket:?array} */
    public function scan(string $eventId, string $payload, ?string $gate = null): array
    {
        $tenantId = $this->context->requireTenantId();
        $code = TicketCodec::verify($tenantId, $payload);
        // Staff may also type the printed ticket number when a code will not scan.
        $ticket = $code !== null
            ? (new TicketModel())->where('code', $code)->first()
            : (preg_match('/^TKO-\d{4}-\d{4,}-\d{2}$/', strtoupper(trim($payload))) ? (new TicketModel())->where('ticket_number', strtoupper(trim($payload)))->first() : null);

        if ($ticket === null) {
            return $this->result($eventId, null, self::INVALID, 'This code is not a valid ticket.', $gate);
        }
        if ($ticket['event_id'] !== $eventId) {
            return $this->result($eventId, $ticket, self::WRONG_EVENT, 'This ticket is for a different event.', $gate);
        }
        if (in_array($ticket['status'], ['cancelled', 'refunded'], true)) {
            return $this->result($eventId, $ticket, self::CANCELLED, 'This ticket has been cancelled.', $gate);
        }
        if (in_array($ticket['status'], ['reserved', 'paid'], true)) {
            return $this->result($eventId, $ticket, self::NOT_PAID, 'This ticket has not been issued (payment outstanding).', $gate);
        }

        $now = date('Y-m-d H:i:s');
        $db = db_connect();
        $db->table('tickets')
            ->where('id', $ticket['id'])->where('tenant_id', $tenantId)->where('status', 'issued')
            ->update(['status' => 'checked_in', 'checked_in_at' => $now, 'checked_in_by' => $this->context->userId(), 'updated_at' => $now]);
        if ($db->affectedRows() !== 1) {
            $fresh = (new TicketModel())->find($ticket['id']);

            return $this->result($eventId, $fresh, self::ALREADY_USED, 'Already checked in at ' . substr((string) $fresh['checked_in_at'], 11, 5) . '.', $gate);
        }
        (new EventAttendeeModel())->where('ticket_id', $ticket['id'])->set(['status' => 'checked_in', 'checked_in_at' => $now])->update();

        return $this->result($eventId, (new TicketModel())->find($ticket['id']), self::VALID, 'Welcome!', $gate);
    }

    public function stats(string $eventId): array
    {
        $issued = (new TicketModel())->where('event_id', $eventId)->whereIn('status', ['issued', 'checked_in'])->countAllResults();
        $checkedIn = (new TicketModel())->where('event_id', $eventId)->where('status', 'checked_in')->countAllResults();

        return ['issued' => $issued, 'checked_in' => $checkedIn, 'remaining' => max(0, $issued - $checkedIn)];
    }

    private function result(string $eventId, ?array $ticket, string $result, string $message, ?string $gate): array
    {
        (new TicketCheckinModel())->insert([
            'event_id' => $eventId, 'ticket_id' => $ticket['id'] ?? null, 'result' => $result, 'gate' => $gate !== null ? mb_substr($gate, 0, 60) : null,
            'scanned_by' => $this->context->userId(), 'scanned_at' => date('Y-m-d H:i:s'),
        ]);
        $this->audit->log('ticket.scanned', 'ticket', $ticket['id'] ?? null, null, ['event_id' => $eventId, 'result' => $result, 'gate' => $gate]);
        $type = $ticket ? (new TicketTypeModel())->find($ticket['ticket_type_id']) : null;

        return [
            'result' => $result,
            'message' => $message,
            'ticket' => $ticket === null ? null : [
                'ticket_number' => $ticket['ticket_number'], 'attendee_name' => $ticket['attendee_name'], 'status' => $ticket['status'],
                'ticket_type' => $type['name'] ?? null, 'checked_in_at' => $ticket['checked_in_at'],
            ],
            'stats' => $this->stats($eventId),
        ];
    }
}
