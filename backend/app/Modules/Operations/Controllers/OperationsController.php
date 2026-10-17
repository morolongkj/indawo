<?php

namespace App\Modules\Operations\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Operations\Models\OperationalTaskModel;
use App\Modules\Operations\Models\TaskChecklistModel;
use App\Modules\Operations\Services\OperationsService;
use CodeIgniter\HTTP\ResponseInterface;

final class OperationsController extends ApiController
{
    public function index(): ResponseInterface
    {
        $filters = $this->validated([
            'branch_id' => 'permit_empty|is_uuid', 'status' => 'permit_empty|in_list[' . implode(',', OperationalTaskModel::STATUSES) . ']',
            'priority' => 'permit_empty|in_list[' . implode(',', OperationalTaskModel::PRIORITIES) . ']', 'team_id' => 'permit_empty|is_uuid',
            'assigned_to' => 'permit_empty|is_uuid', 'booking_id' => 'permit_empty|is_uuid', 'event_id' => 'permit_empty|is_uuid',
            'mine' => 'permit_empty|bool_like', 'open' => 'permit_empty|bool_like', 'due_before' => 'permit_empty|valid_date[Y-m-d]',
        ], $this->request->getGet() ?? []);
        foreach (['mine', 'open'] as $flag) {
            $filters[$flag] = filter_var($filters[$flag] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
        if (! service('permissionService')->has('operations.task.manage')) {
            $filters['mine'] = true; // workers only see their own and their teams' tasks
        }

        return $this->paginated(OperationsService::make()->paginate($this->listParams(50), $filters));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok(OperationsService::make()->find($id));
    }

    public function create(): ResponseInterface
    {
        return $this->created(OperationsService::make()->create($this->validated($this->rules(true))), 'Task created.');
    }

    public function update(string $id): ResponseInterface
    {
        return $this->ok(OperationsService::make()->update($id, $this->validated($this->rules(false))), 'Task updated.');
    }

    public function assign(string $id): ResponseInterface
    {
        $data = $this->validated(['assigned_to' => 'permit_empty|is_uuid']);

        return $this->ok(OperationsService::make()->assign($id, $data['assigned_to'] ?? null), 'Task assigned.');
    }

    public function transition(string $id, string $action): ResponseInterface
    {
        $to = ['start' => 'in_progress', 'complete' => 'completed', 'block' => 'blocked', 'cancel' => 'cancelled', 'resume' => 'in_progress'][$action]
            ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        $data = $this->validated(['reason' => 'permit_empty|string|max_length[500]']);

        return $this->ok(OperationsService::make()->transition($id, $to, $data['reason'] ?? null), 'Task updated.');
    }

    public function checklistItem(string $id, string $itemId): ResponseInterface
    {
        $data = $this->validated(['completed' => 'required|bool_like']);

        return $this->ok(OperationsService::make()->checklistItem($id, $itemId, filter_var($data['completed'], FILTER_VALIDATE_BOOLEAN)));
    }

    public function templates(): ResponseInterface
    {
        return $this->ok(OperationsService::make()->templates());
    }

    public function saveTemplate(?string $id = null): ResponseInterface
    {
        $data = $this->validated([
            'name' => ($id === null ? 'required' : 'permit_empty') . '|string|max_length[150]', 'description' => 'permit_empty|string|max_length[500]',
            'trigger' => 'permit_empty|in_list[' . implode(',', TaskChecklistModel::TRIGGERS) . ']', 'event_type' => 'permit_empty|alpha_dash',
            'active' => 'permit_empty|bool_like', 'tasks' => 'permit_empty|is_array_value',
        ]);

        return $this->ok(OperationsService::make()->saveTemplate($data, $id), 'Template saved.');
    }

    public function generate(string $templateId): ResponseInterface
    {
        $data = $this->validated(['booking_id' => 'permit_empty|is_uuid', 'event_id' => 'permit_empty|is_uuid']);
        if (empty($data['booking_id']) && empty($data['event_id'])) {
            throw new \App\Core\Exceptions\ValidationException('Choose a booking or an event.', ['booking_id' => 'Booking or event required.']);
        }

        return $this->ok(OperationsService::make()->generate($templateId, $data['booking_id'] ?? null, $data['event_id'] ?? null), 'Tasks generated.');
    }

    public function teams(): ResponseInterface
    {
        return $this->ok(OperationsService::make()->teams());
    }

    public function saveTeam(?string $id = null): ResponseInterface
    {
        $data = $this->validated([
            'name' => ($id === null ? 'required' : 'permit_empty') . '|string|max_length[120]', 'description' => 'permit_empty|string|max_length[500]',
            'color' => 'permit_empty|regex_match[/^#[0-9a-fA-F]{6}$/]', 'branch_id' => 'permit_empty|is_uuid', 'active' => 'permit_empty|bool_like',
            'member_ids' => 'permit_empty|uuid_list',
        ]);

        return $this->ok(OperationsService::make()->saveTeam($data, $id), 'Team saved.');
    }

    private function rules(bool $create): array
    {
        return [
            'title' => ($create ? 'required' : 'permit_empty') . '|string|max_length[191]', 'description' => 'permit_empty|string|max_length[5000]',
            'branch_id' => 'permit_empty|is_uuid', 'team_id' => 'permit_empty|is_uuid', 'assigned_to' => 'permit_empty|is_uuid',
            'booking_id' => 'permit_empty|is_uuid', 'event_id' => 'permit_empty|is_uuid',
            'priority' => 'permit_empty|in_list[' . implode(',', OperationalTaskModel::PRIORITIES) . ']', 'due_at' => 'permit_empty|string|max_length[25]',
            'checklist' => 'permit_empty|is_array_value',
        ];
    }
}
