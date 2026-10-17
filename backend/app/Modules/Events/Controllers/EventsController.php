<?php

namespace App\Modules\Events\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Events\Models\EventAttendeeModel;
use App\Modules\Events\Models\EventModel;
use App\Modules\Events\Models\EventSessionModel;
use App\Modules\Events\Services\EventService;
use CodeIgniter\HTTP\ResponseInterface;

final class EventsController extends ApiController
{
    private function rules(bool $create): array
    {
        $required = $create ? 'required' : 'permit_empty';

        return [
            'name' => $required . '|string|min_length[2]|max_length[191]',
            'slug' => 'permit_empty|alpha_dash|max_length[100]',
            'summary' => 'permit_empty|string|max_length[500]',
            'description' => 'permit_empty|string|max_length[20000]',
            'event_type' => 'permit_empty|in_list[' . implode(',', EventModel::TYPES) . ']',
            'visibility' => 'permit_empty|in_list[' . implode(',', EventModel::VISIBILITIES) . ']',
            'branch_id' => 'permit_empty|is_uuid',
            'customer_id' => 'permit_empty|is_uuid',
            'booking_id' => 'permit_empty|is_uuid',
            'venue_resource_id' => 'permit_empty|is_uuid',
            'starts_at' => $required . '|string|max_length[25]',
            'ends_at' => $required . '|string|max_length[25]',
            'registration_opens_at' => 'permit_empty|string|max_length[25]',
            'registration_closes_at' => 'permit_empty|string|max_length[25]',
            'venue_name' => 'permit_empty|string|max_length[191]',
            'city' => 'permit_empty|string|max_length[120]',
            'capacity' => 'permit_empty|is_natural_no_zero',
        ];
    }

    public function index(): ResponseInterface
    {
        $filters = $this->validated([
            'branch_id' => 'permit_empty|is_uuid', 'status' => 'permit_empty|in_list[' . implode(',', EventModel::STATUSES) . ']',
            'event_type' => 'permit_empty|alpha_dash', 'customer_id' => 'permit_empty|is_uuid', 'booking_id' => 'permit_empty|is_uuid',
            'upcoming' => 'permit_empty|bool_like', 'from' => 'permit_empty|valid_date[Y-m-d]', 'to' => 'permit_empty|valid_date[Y-m-d]',
        ], $this->request->getGet() ?? []);
        $filters['upcoming'] = filter_var($filters['upcoming'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return $this->paginated(EventService::make()->paginate($this->listParams(), $filters));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok(EventService::make()->find($id));
    }

    public function create(): ResponseInterface
    {
        return $this->created(EventService::make()->create($this->validated($this->rules(true))), 'Event created.');
    }

    public function update(string $id): ResponseInterface
    {
        return $this->ok(EventService::make()->update($id, $this->validated($this->rules(false))), 'Event updated.');
    }

    public function transition(string $id, string $action): ResponseInterface
    {
        $to = match ($action) {
            'publish' => 'published', 'open-registration' => 'registration_open', 'close-registration' => 'published',
            'start' => 'in_progress', 'complete' => 'completed', 'cancel' => 'cancelled', 'unpublish' => 'draft',
            default => throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound(),
        };
        $data = $this->validated(['reason' => ($to === 'cancelled' ? 'required' : 'permit_empty') . '|string|max_length[500]']);

        return $this->ok(EventService::make()->transition($id, $to, $data['reason'] ?? null), 'Event status updated.');
    }

    public function saveTrack(string $eventId, ?string $id = null): ResponseInterface
    {
        $data = $this->validated(['name' => 'required|string|max_length[120]', 'color' => 'permit_empty|regex_match[/^#[0-9a-fA-F]{6}$/]', 'sort_order' => 'permit_empty|integer']);

        return $this->ok(EventService::make()->saveTrack($eventId, $data, $id), 'Track saved.');
    }

    public function saveSpeaker(string $eventId, ?string $id = null): ResponseInterface
    {
        $data = $this->validated([
            'name' => 'required|string|max_length[150]', 'title' => 'permit_empty|string|max_length[150]',
            'organisation' => 'permit_empty|string|max_length[150]', 'bio' => 'permit_empty|string|max_length[5000]', 'sort_order' => 'permit_empty|integer',
        ]);

        return $this->ok(EventService::make()->saveSpeaker($eventId, $data, $id), 'Speaker saved.');
    }

    public function saveSession(string $eventId, ?string $id = null): ResponseInterface
    {
        $data = $this->validated([
            'title' => 'required|string|max_length[191]', 'description' => 'permit_empty|string|max_length[5000]',
            'session_type' => 'permit_empty|in_list[' . implode(',', EventSessionModel::TYPES) . ']',
            'starts_at' => 'required|string|max_length[25]', 'ends_at' => 'required|string|max_length[25]',
            'track_id' => 'permit_empty|is_uuid', 'resource_id' => 'permit_empty|is_uuid', 'room' => 'permit_empty|string|max_length[120]',
            'speaker_ids' => 'permit_empty|uuid_list', 'sort_order' => 'permit_empty|integer',
        ]);

        return $this->ok(EventService::make()->saveSession($eventId, $data, $id), 'Session saved.');
    }

    public function deleteChild(string $eventId, string $kind, string $id): ResponseInterface
    {
        EventService::make()->deleteChild($eventId, $kind, $id);

        return $this->ok(null, 'Removed.');
    }

    public function attendees(string $eventId): ResponseInterface
    {
        $filters = $this->validated(['status' => 'permit_empty|in_list[' . implode(',', EventAttendeeModel::STATUSES) . ']'], $this->request->getGet() ?? []);

        return $this->paginated(EventService::make()->attendees($eventId, $this->listParams(50), $filters));
    }

    public function addAttendee(string $eventId): ResponseInterface
    {
        $data = $this->validated($this->attendeeRules(true));

        return $this->created(EventService::make()->registerAttendee($eventId, $data), 'Attendee registered.');
    }

    public function updateAttendee(string $eventId, string $id): ResponseInterface
    {
        $data = $this->validated([...$this->attendeeRules(false), 'status' => 'permit_empty|in_list[' . implode(',', EventAttendeeModel::STATUSES) . ']']);

        return $this->ok(EventService::make()->updateAttendee($eventId, $id, $data), 'Attendee updated.');
    }

    private function attendeeRules(bool $create): array
    {
        return [
            'name' => ($create ? 'required' : 'permit_empty') . '|string|max_length[150]', 'email' => 'permit_empty|valid_email|max_length[191]',
            'phone' => 'permit_empty|string|max_length[50]', 'organisation' => 'permit_empty|string|max_length[150]',
            'customer_id' => 'permit_empty|is_uuid', 'dietary_requirements' => 'permit_empty|string|max_length[255]', 'notes' => 'permit_empty|string|max_length[2000]',
        ];
    }
}
