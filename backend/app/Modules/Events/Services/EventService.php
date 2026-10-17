<?php

namespace App\Modules\Events\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Paginator;
use App\Core\Support\Transaction;
use App\Core\Tenancy\TenantContext;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Events\Models\EventAttendeeModel;
use App\Modules\Events\Models\EventModel;
use App\Modules\Events\Models\EventSessionModel;
use App\Modules\Events\Models\EventSpeakerModel;
use App\Modules\Events\Models\EventTrackModel;
use App\Modules\Resources\Models\ResourceModel;
use CodeIgniter\Events\Events;

/**
 * Events are the programme/attendance side of an occasion. The commercial
 * side (venue, resources, pricing) stays on the optional linked Booking.
 *
 *   draft → published → registration_open ⇄ sold_out → in_progress → completed
 *   any state before completed → cancelled
 */
final class EventService
{
    private const TRANSITIONS = [
        'draft' => ['published', 'registration_open', 'cancelled'],
        'published' => ['registration_open', 'in_progress', 'draft', 'cancelled'],
        'registration_open' => ['sold_out', 'published', 'in_progress', 'cancelled'],
        'sold_out' => ['registration_open', 'in_progress', 'cancelled'],
        'in_progress' => ['completed', 'cancelled'],
    ];

    public function __construct(private readonly TenantContext $context, private readonly AuditService $audit)
    {
    }

    public static function make(): self
    {
        return new self(service('tenantContext'), service('audit'));
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new EventModel();
        foreach (['branch_id', 'status', 'event_type', 'customer_id', 'booking_id', 'visibility'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['upcoming'])) {
            $model->where('ends_at >=', date('Y-m-d H:i:s'))->whereNotIn('status', ['cancelled', 'completed']);
        }
        if (! empty($filters['from'])) {
            $model->where('ends_at >=', $filters['from'] . ' 00:00:00');
        }
        if (! empty($filters['to'])) {
            $model->where('starts_at <=', $filters['to'] . ' 23:59:59');
        }
        $page = Paginator::paginate($model, $params, ['name', 'slug', 'venue_name', 'city'], ['name', 'starts_at', 'status', 'created_at'], 'starts_at');
        $page['items'] = $this->presentMany($page['items']);

        return $page;
    }

    public function find(string $id): array
    {
        $event = $this->presentMany([$this->load($id)])[0];

        return [...$event, ...$this->programme($id)];
    }

    public function create(array $data): array
    {
        $row = $this->columns($data, null);
        $row['status'] = 'draft';
        $row['created_by'] = $this->context->userId();
        $row['slug'] = $this->uniqueSlug($data['slug'] ?? $row['name']);
        $id = (new EventModel())->create($row);
        $this->audit->log('event.created', 'event', $id, null, $this->auditValues($row));

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $event = $this->load($id);
        if (in_array($event['status'], ['completed', 'cancelled'], true)) {
            throw new ConflictException('Completed or cancelled events cannot be edited.', [], 'EVENT_NOT_EDITABLE');
        }
        $row = $this->columns($data, $event);
        if (isset($data['slug']) && $data['slug'] !== $event['slug']) {
            $row['slug'] = $this->uniqueSlug($data['slug'], $id);
        }
        (new EventModel())->update($id, $row);
        $this->audit->log('event.updated', 'event', $id, $this->auditValues($event), $this->auditValues($this->load($id)));

        return $this->find($id);
    }

    public function transition(string $id, string $to, ?string $reason = null): array
    {
        $event = $this->load($id);
        if (! in_array($to, self::TRANSITIONS[$event['status']] ?? [], true)) {
            throw new ConflictException("An event cannot move from {$event['status']} to {$to}.", [], 'INVALID_EVENT_TRANSITION');
        }
        $update = ['status' => $to];
        if (in_array($to, ['published', 'registration_open'], true) && $event['published_at'] === null) {
            $update['published_at'] = date('Y-m-d H:i:s');
        }
        if ($to === 'cancelled') {
            $update['cancelled_at'] = date('Y-m-d H:i:s');
            $update['cancellation_reason'] = $reason !== null ? mb_substr(trim($reason), 0, 500) : null;
        }
        (new EventModel())->update($id, $update);
        $this->audit->log($to === 'published' ? 'event.published' : 'event.status_changed', 'event', $id, ['status' => $event['status']], ['status' => $to, 'reason' => $reason]);
        Events::trigger('event.statusChanged', ['event_id' => $id, 'from' => $event['status'], 'to' => $to]);

        return $this->find($id);
    }

    /** Used by Ticketing when inventory runs out or frees up again. */
    public function syncSoldOut(string $id, bool $soldOut): void
    {
        $event = $this->load($id);
        if ($soldOut && $event['status'] === 'registration_open') {
            (new EventModel())->update($id, ['status' => 'sold_out']);
            $this->audit->log('event.sold_out', 'event', $id, ['status' => 'registration_open'], ['status' => 'sold_out']);
        } elseif (! $soldOut && $event['status'] === 'sold_out') {
            (new EventModel())->update($id, ['status' => 'registration_open']);
            $this->audit->log('event.status_changed', 'event', $id, ['status' => 'sold_out'], ['status' => 'registration_open']);
        }
    }

    // ---- Programme ------------------------------------------------------

    public function programme(string $eventId): array
    {
        return [
            'tracks' => (new EventTrackModel())->where('event_id', $eventId)->orderBy('sort_order')->findAll(),
            'speakers' => (new EventSpeakerModel())->where('event_id', $eventId)->orderBy('sort_order')->orderBy('name')->findAll(),
            'sessions' => (new EventSessionModel())->where('event_id', $eventId)->orderBy('starts_at')->orderBy('sort_order')->findAll(),
        ];
    }

    public function saveTrack(string $eventId, array $data, ?string $trackId = null): array
    {
        $this->editable($eventId);
        $row = ['event_id' => $eventId, 'name' => trim((string) $data['name']), 'color' => $data['color'] ?? null, 'sort_order' => (int) ($data['sort_order'] ?? 0)];

        return $this->saveChild(new EventTrackModel(), 'event_track', $eventId, $row, $trackId);
    }

    public function saveSpeaker(string $eventId, array $data, ?string $speakerId = null): array
    {
        $this->editable($eventId);
        $row = ['event_id' => $eventId, ...array_intersect_key($data, array_flip(['name', 'title', 'organisation', 'bio', 'sort_order']))];

        return $this->saveChild(new EventSpeakerModel(), 'event_speaker', $eventId, $row, $speakerId);
    }

    public function saveSession(string $eventId, array $data, ?string $sessionId = null): array
    {
        $event = $this->editable($eventId);
        $start = $this->datetime($data['starts_at'] ?? null, 'starts_at');
        $end = $this->datetime($data['ends_at'] ?? null, 'ends_at');
        if ($end <= $start) {
            throw new ValidationException('A session must end after it starts.', ['ends_at' => 'End must be after start.']);
        }
        if ($start < substr($event['starts_at'], 0, 10) . ' 00:00:00' || $end > substr($event['ends_at'], 0, 10) . ' 23:59:59') {
            throw new ValidationException('Sessions must fall within the event dates.', ['starts_at' => 'Outside the event dates.']);
        }
        if (! empty($data['track_id']) && (new EventTrackModel())->where('event_id', $eventId)->find($data['track_id']) === null) {
            throw new ValidationException('Unknown track.', ['track_id' => 'Unknown track.']);
        }
        $speakerIds = array_values(array_filter((array) ($data['speaker_ids'] ?? []), 'is_string'));
        if ($speakerIds !== [] && (new EventSpeakerModel())->where('event_id', $eventId)->whereIn('id', $speakerIds)->countAllResults() !== count($speakerIds)) {
            throw new ValidationException('Unknown speaker.', ['speaker_ids' => 'Unknown speaker.']);
        }
        if (! empty($data['resource_id']) && (new ResourceModel())->find($data['resource_id']) === null) {
            throw new ValidationException('Unknown room or resource.', ['resource_id' => 'Unknown resource.']);
        }
        $row = [
            'event_id' => $eventId, 'track_id' => $data['track_id'] ?? null, 'resource_id' => $data['resource_id'] ?? null,
            'title' => trim((string) $data['title']), 'description' => $data['description'] ?? null,
            'session_type' => $data['session_type'] ?? 'session', 'starts_at' => $start, 'ends_at' => $end,
            'room' => $data['room'] ?? null, 'speaker_ids' => $speakerIds, 'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];

        return $this->saveChild(new EventSessionModel(), 'event_session', $eventId, $row, $sessionId);
    }

    public function deleteChild(string $eventId, string $kind, string $childId): void
    {
        $this->editable($eventId);
        $model = match ($kind) {
            'tracks' => new EventTrackModel(),
            'speakers' => new EventSpeakerModel(),
            'sessions' => new EventSessionModel(),
            default => throw new NotFoundException('Not found.'),
        };
        $row = $model->where('event_id', $eventId)->find($childId) ?? throw new NotFoundException('Not found.');
        $model->delete($row['id']);
        $this->audit->log('event.programme_deleted', 'event', $eventId, [$kind => $childId]);
    }

    // ---- Attendees ------------------------------------------------------

    public function attendees(string $eventId, array $params, array $filters = []): array
    {
        $this->load($eventId);
        $model = (new EventAttendeeModel())->where('event_id', $eventId);
        if (! empty($filters['status'])) {
            $model->where('status', $filters['status']);
        }

        return Paginator::paginate($model, $params, ['name', 'email', 'organisation'], ['name', 'status', 'created_at', 'checked_in_at'], 'name');
    }

    public function registerAttendee(string $eventId, array $data, string $source = 'manual', ?string $ticketId = null): array
    {
        $event = $this->load($eventId);
        if (in_array($event['status'], ['completed', 'cancelled'], true)) {
            throw new ConflictException('Attendees cannot be added to a closed event.', [], 'EVENT_CLOSED');
        }
        if ($ticketId === null && $event['capacity'] !== null && (new EventAttendeeModel())->where('event_id', $eventId)->where('status !=', 'cancelled')->countAllResults() >= (int) $event['capacity']) {
            throw new ConflictException('This event is at capacity.', [], 'EVENT_FULL');
        }
        $customerId = null;
        if (! empty($data['customer_id'])) {
            $customerId = ((new CustomerModel())->find($data['customer_id']) ?? throw new ValidationException('Unknown customer.', ['customer_id' => 'Unknown customer.']))['id'];
        }
        $id = (new EventAttendeeModel())->create([
            'event_id' => $eventId, 'customer_id' => $customerId, 'ticket_id' => $ticketId,
            'name' => trim((string) $data['name']), 'email' => isset($data['email']) ? strtolower(trim((string) $data['email'])) : null,
            'phone' => $data['phone'] ?? null, 'organisation' => $data['organisation'] ?? null, 'status' => 'registered',
            'source' => $source, 'dietary_requirements' => $data['dietary_requirements'] ?? null, 'notes' => $data['notes'] ?? null,
        ]);
        $this->audit->log('event.attendee_registered', 'event_attendee', $id, null, ['event_id' => $eventId, 'source' => $source]);

        return (new EventAttendeeModel())->find($id);
    }

    public function updateAttendee(string $eventId, string $attendeeId, array $data): array
    {
        $attendee = (new EventAttendeeModel())->where('event_id', $eventId)->find($attendeeId) ?? throw new NotFoundException('Attendee not found.');
        $update = array_intersect_key($data, array_flip(['name', 'email', 'phone', 'organisation', 'dietary_requirements', 'notes']));
        if (isset($data['status'])) {
            if (! in_array($data['status'], EventAttendeeModel::STATUSES, true)) {
                throw new ValidationException('Unknown attendee status.', ['status' => 'Unknown status.']);
            }
            $update['status'] = $data['status'];
            $update['checked_in_at'] = $data['status'] === 'checked_in' ? ($attendee['checked_in_at'] ?? date('Y-m-d H:i:s')) : null;
        }
        (new EventAttendeeModel())->update($attendeeId, $update);
        $this->audit->log('event.attendee_updated', 'event_attendee', $attendeeId, array_intersect_key($attendee, $update), $update);

        return (new EventAttendeeModel())->find($attendeeId);
    }

    // ---- Public ---------------------------------------------------------

    /** Published events with public visibility, for the organisation page and marketplace. */
    public function publicList(int $limit = 50): array
    {
        $rows = (new EventModel())->whereIn('status', EventModel::PUBLIC_STATUSES)->where('visibility', 'public')
            ->where('ends_at >=', date('Y-m-d H:i:s'))->orderBy('starts_at')->findAll(min(100, $limit));

        return array_map(fn ($e) => $this->presentPublic($e), $rows);
    }

    public function publicDetail(string $slug): array
    {
        $event = (new EventModel())->where('slug', $slug)->whereIn('status', EventModel::PUBLIC_STATUSES)->whereIn('visibility', ['public', 'unlisted'])->first()
            ?? throw new NotFoundException('Event not found.');
        $programme = $this->programme($event['id']);

        return [
            ...$this->presentPublic($event),
            'description' => $event['description'],
            'tracks' => array_map(static fn ($t) => array_intersect_key($t, array_flip(['id', 'name', 'color'])), $programme['tracks']),
            'speakers' => array_map(static fn ($s) => array_intersect_key($s, array_flip(['id', 'name', 'title', 'organisation', 'bio'])), $programme['speakers']),
            'sessions' => array_map(static fn ($s) => array_intersect_key($s, array_flip(['id', 'track_id', 'title', 'description', 'session_type', 'starts_at', 'ends_at', 'room', 'speaker_ids'])), $programme['sessions']),
            'ticketing_enabled' => service('moduleService')->isEnabled('ticketing'),
        ];
    }

    public function presentPublic(array $event): array
    {
        return array_intersect_key($event, array_flip(['id', 'slug', 'name', 'summary', 'event_type', 'status', 'starts_at', 'ends_at', 'venue_name', 'city', 'capacity']));
    }

    public function load(string $id): array
    {
        return (new EventModel())->find($id) ?? throw new NotFoundException('Event not found.');
    }

    private function editable(string $eventId): array
    {
        $event = $this->load($eventId);
        if (in_array($event['status'], ['completed', 'cancelled'], true)) {
            throw new ConflictException('Completed or cancelled events cannot be edited.', [], 'EVENT_NOT_EDITABLE');
        }

        return $event;
    }

    private function saveChild(\App\Core\Models\TenantScopedModel $model, string $entity, string $eventId, array $row, ?string $childId): array
    {
        if ($childId !== null) {
            $existing = (clone $model)->where('event_id', $eventId)->find($childId) ?? throw new NotFoundException('Not found.');
            (clone $model)->update($existing['id'], $row);
            $this->audit->log("{$entity}.updated", $entity, $childId, null, ['event_id' => $eventId]);

            return (clone $model)->find($childId);
        }
        $id = (clone $model)->create($row);
        $this->audit->log("{$entity}.created", $entity, $id, null, ['event_id' => $eventId]);

        return (clone $model)->find($id);
    }

    private function columns(array $data, ?array $existing): array
    {
        $row = array_intersect_key($data, array_flip(['name', 'summary', 'description', 'event_type', 'visibility', 'venue_name', 'city', 'capacity', 'cover_image_path']));
        if (isset($row['name'])) {
            $row['name'] = trim($row['name']);
        }
        if ($existing === null || array_key_exists('branch_id', $data)) {
            $row['branch_id'] = $this->branch($data['branch_id'] ?? null);
        }
        foreach (['starts_at', 'ends_at', 'registration_opens_at', 'registration_closes_at'] as $field) {
            if (array_key_exists($field, $data)) {
                $row[$field] = $data[$field] === null || $data[$field] === '' ? null : $this->datetime($data[$field], $field);
            }
        }
        $starts = $row['starts_at'] ?? $existing['starts_at'] ?? null;
        $ends = $row['ends_at'] ?? $existing['ends_at'] ?? null;
        if ($starts === null || $ends === null || $ends <= $starts) {
            throw new ValidationException('An event needs a start and an end after it.', ['ends_at' => 'End must be after start.']);
        }
        if (array_key_exists('customer_id', $data)) {
            $row['customer_id'] = empty($data['customer_id']) ? null : ((new CustomerModel())->find($data['customer_id']) ?? throw new ValidationException('Unknown customer.', ['customer_id' => 'Unknown customer.']))['id'];
        }
        if (array_key_exists('booking_id', $data)) {
            $row['booking_id'] = null;
            if (! empty($data['booking_id'])) {
                $booking = (new BookingModel())->find($data['booking_id']) ?? throw new ValidationException('Unknown booking.', ['booking_id' => 'Unknown booking.']);
                $customerId = $row['customer_id'] ?? $existing['customer_id'] ?? null;
                if ($customerId !== null && $booking['customer_id'] !== $customerId) {
                    throw new ValidationException('The booking belongs to a different customer.', ['booking_id' => 'Customer mismatch.']);
                }
                $row['booking_id'] = $booking['id'];
                $row['customer_id'] ??= $booking['customer_id'];
            }
        }
        if (array_key_exists('venue_resource_id', $data)) {
            $row['venue_resource_id'] = empty($data['venue_resource_id']) ? null : ((new ResourceModel())->find($data['venue_resource_id']) ?? throw new ValidationException('Unknown venue.', ['venue_resource_id' => 'Unknown venue.']))['id'];
            if ($row['venue_resource_id'] !== null && empty($row['venue_name'] ?? $existing['venue_name'] ?? null)) {
                $row['venue_name'] = (new ResourceModel())->find($row['venue_resource_id'])['name'];
            }
        }

        return $row;
    }

    private function branch(?string $id): string
    {
        if ($id === null || $id === '') {
            $branch = (new BranchModel())->where('is_main', 1)->first() ?? (new BranchModel())->first();

            return $branch['id'] ?? throw new ValidationException('Select a branch.', ['branch_id' => 'Branch is required.']);
        }
        if (! $this->context->canAccessBranch($id) || (new BranchModel())->find($id) === null) {
            throw new ForbiddenException('Unknown or inaccessible branch.');
        }

        return $id;
    }

    private function uniqueSlug(string $value, ?string $ignoreId = null): string
    {
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-') ?: 'event';
        $base = substr($base, 0, 100);
        $slug = $base;
        for ($i = 2; ; $i++) {
            $model = (new EventModel())->withDeleted()->where('slug', $slug);
            if ($ignoreId !== null) {
                $model->where('id !=', $ignoreId);
            }
            if ($model->countAllResults() === 0) {
                return $slug;
            }
            $slug = $base . '-' . $i;
        }
    }

    private function datetime(mixed $value, string $field): string
    {
        $time = is_string($value) ? strtotime($value) : false;
        if ($time === false) {
            throw new ValidationException('Invalid date/time.', [$field => 'Invalid date/time.']);
        }

        return date('Y-m-d H:i:s', $time);
    }

    private function presentMany(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $customerIds = array_values(array_filter(array_unique(array_column($rows, 'customer_id'))));
        $customers = $customerIds === [] ? [] : array_column((new CustomerModel())->whereIn('id', $customerIds)->findAll(), null, 'id');
        $counts = [];
        foreach (db_connect()->table('event_attendees')->select('event_id, status, COUNT(*) AS n')->where('tenant_id', $this->context->requireTenantId())
            ->whereIn('event_id', array_column($rows, 'id'))->groupBy(['event_id', 'status'])->get()->getResultArray() as $row) {
            $counts[$row['event_id']][$row['status']] = (int) $row['n'];
        }

        return array_map(static function (array $event) use ($customers, $counts): array {
            unset($event['deleted_at'], $event['created_by']);
            $event['customer'] = isset($customers[$event['customer_id']]) ? CustomerService::present($customers[$event['customer_id']]) : null;
            $c = $counts[$event['id']] ?? [];
            $event['attendee_count'] = ($c['registered'] ?? 0) + ($c['checked_in'] ?? 0);
            $event['checked_in_count'] = $c['checked_in'] ?? 0;

            return $event;
        }, $rows);
    }

    private function auditValues(array $event): array
    {
        return array_intersect_key($event, array_flip(['name', 'slug', 'status', 'visibility', 'starts_at', 'ends_at', 'booking_id', 'capacity']));
    }
}
