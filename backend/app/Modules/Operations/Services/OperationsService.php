<?php

namespace App\Modules\Operations\Services;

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
use App\Modules\Events\Models\EventModel;
use App\Modules\Operations\Models\OperationalTaskModel;
use App\Modules\Operations\Models\TaskChecklistItemModel;
use App\Modules\Operations\Models\TaskChecklistModel;
use App\Modules\Operations\Models\TaskChecklistTemplateModel;
use App\Modules\Operations\Models\TeamMemberModel;
use App\Modules\Operations\Models\TeamModel;
use App\Modules\Users\Models\UserModel;
use CodeIgniter\Events\Events;

/**
 * Operational tasks: pending → assigned → in_progress → completed, with
 * blocked (and back) and cancelled. Templates (task checklists) generate a
 * booking's or event's task list once — generation is idempotent per
 * template line and booking/event.
 */
final class OperationsService
{
    public function __construct(private readonly TenantContext $context, private readonly AuditService $audit)
    {
    }

    public static function make(): self
    {
        return new self(service('tenantContext'), service('audit'));
    }

    // ---- Tasks ----------------------------------------------------------

    public function paginate(array $params, array $filters = []): array
    {
        $model = new OperationalTaskModel();
        foreach (['branch_id', 'status', 'priority', 'team_id', 'assigned_to', 'booking_id', 'event_id'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['mine'])) {
            $teams = array_column((new TeamMemberModel())->where('user_id', $this->context->userId())->findAll(), 'team_id');
            $model->groupStart()->where('assigned_to', $this->context->userId());
            if ($teams !== []) {
                $model->orGroupStart()->whereIn('team_id', $teams)->where('assigned_to', null)->groupEnd();
            }
            $model->groupEnd();
        }
        if (! empty($filters['open'])) {
            $model->whereIn('status', OperationalTaskModel::OPEN);
        }
        if (! empty($filters['due_before'])) {
            $model->where('due_at <=', $filters['due_before'] . ' 23:59:59');
        }
        $page = Paginator::paginate($model, $params, ['title'], ['due_at', 'priority', 'status', 'created_at'], 'due_at');
        $page['items'] = $this->presentMany($page['items'], false);

        return $page;
    }

    public function find(string $id): array
    {
        return $this->presentMany([$this->load($id)], true)[0];
    }

    public function create(array $data, ?string $generationKey = null, ?string $templateId = null): array
    {
        [$bookingId, $eventId, $branchFromRef] = $this->references($data);
        $branchId = $this->branch($data['branch_id'] ?? $branchFromRef);
        $teamId = ! empty($data['team_id']) ? $this->team($data['team_id'])['id'] : null;
        $assignee = ! empty($data['assigned_to']) ? $this->assignee($data['assigned_to'], $branchId)['id'] : null;
        $id = Transaction::run(function () use ($data, $branchId, $teamId, $assignee, $bookingId, $eventId, $generationKey, $templateId): string {
            $id = (new OperationalTaskModel())->create([
                'branch_id' => $branchId, 'title' => trim((string) $data['title']), 'description' => $data['description'] ?? null,
                'team_id' => $teamId, 'assigned_to' => $assignee, 'booking_id' => $bookingId, 'event_id' => $eventId,
                'checklist_template_id' => $templateId, 'generation_key' => $generationKey,
                'priority' => $data['priority'] ?? 'normal', 'status' => $assignee ? 'assigned' : 'pending',
                'due_at' => $this->datetime($data['due_at'] ?? null), 'created_by' => $this->context->userId(),
            ]);
            foreach (array_values((array) ($data['checklist'] ?? [])) as $i => $step) {
                $label = trim((string) (is_array($step) ? ($step['label'] ?? '') : $step));
                if ($label !== '') {
                    (new TaskChecklistItemModel())->insert(['task_id' => $id, 'label' => mb_substr($label, 0, 191), 'is_required' => is_array($step) && isset($step['is_required']) ? (int) (bool) $step['is_required'] : 1, 'sort_order' => $i]);
                }
            }

            return $id;
        });
        $this->audit->log('operations.task_created', 'operational_task', $id, null, ['title' => $data['title'], 'booking_id' => $bookingId, 'event_id' => $eventId]);
        if ($assignee) {
            $this->announceAssignment($id);
        }

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $task = $this->load($id);
        if (in_array($task['status'], ['completed', 'cancelled'], true)) {
            throw new ConflictException('Closed tasks cannot be edited.', [], 'TASK_CLOSED');
        }
        $update = array_intersect_key($data, array_flip(['title', 'description', 'priority']));
        if (array_key_exists('due_at', $data)) {
            $update['due_at'] = $this->datetime($data['due_at']);
        }
        if (array_key_exists('team_id', $data)) {
            $update['team_id'] = empty($data['team_id']) ? null : $this->team($data['team_id'])['id'];
        }
        (new OperationalTaskModel())->update($id, $update);
        $this->audit->log('operations.task_updated', 'operational_task', $id, array_intersect_key($task, $update), $update);

        return $this->find($id);
    }

    public function assign(string $id, ?string $userId): array
    {
        $task = $this->load($id);
        if (in_array($task['status'], ['completed', 'cancelled'], true)) {
            throw new ConflictException('Closed tasks cannot be reassigned.', [], 'TASK_CLOSED');
        }
        $assignee = $userId ? $this->assignee($userId, $task['branch_id'])['id'] : null;
        $status = $task['status'] === 'pending' || $task['status'] === 'assigned' ? ($assignee ? 'assigned' : 'pending') : $task['status'];
        (new OperationalTaskModel())->update($id, ['assigned_to' => $assignee, 'status' => $status]);
        $this->audit->log('operations.task_assigned', 'operational_task', $id, ['assigned_to' => $task['assigned_to']], ['assigned_to' => $assignee]);
        if ($assignee) {
            $this->announceAssignment($id);
        }

        return $this->find($id);
    }

    public function transition(string $id, string $to, ?string $reason = null): array
    {
        $task = $this->load($id);
        $allowed = [
            'pending' => ['in_progress', 'blocked', 'cancelled'],
            'assigned' => ['in_progress', 'blocked', 'cancelled'],
            'in_progress' => ['completed', 'blocked', 'cancelled'],
            'blocked' => ['in_progress', 'cancelled', 'assigned'],
        ];
        if (! in_array($to, $allowed[$task['status']] ?? [], true)) {
            throw new ConflictException("A task cannot move from {$task['status']} to {$to}.", [], 'INVALID_TASK_TRANSITION');
        }
        $this->assertCanWork($task, $to === 'cancelled');
        $update = ['status' => $to];
        if ($to === 'in_progress') {
            $update['started_at'] = $task['started_at'] ?? date('Y-m-d H:i:s');
            $update['blocked_reason'] = null;
            if ($task['assigned_to'] === null && $this->context->userId() !== null) {
                $update['assigned_to'] = $this->context->userId();
            }
        }
        if ($to === 'blocked') {
            if ($reason === null || trim($reason) === '') {
                throw new ValidationException('Say what is blocking the task.', ['reason' => 'Reason is required.']);
            }
            $update['blocked_reason'] = mb_substr(trim($reason), 0, 500);
        }
        if ($to === 'completed') {
            if ((new TaskChecklistItemModel())->where('task_id', $id)->where('is_required', 1)->where('is_completed', 0)->countAllResults() > 0) {
                throw new ConflictException('Complete all required checklist items first.', [], 'CHECKLIST_INCOMPLETE');
            }
            $update['completed_at'] = date('Y-m-d H:i:s');
        }
        (new OperationalTaskModel())->update($id, $update);
        $this->audit->log('operations.task_' . $to, 'operational_task', $id, ['status' => $task['status']], ['status' => $to, 'reason' => $reason]);

        return $this->find($id);
    }

    public function checklistItem(string $taskId, string $itemId, bool $completed): array
    {
        $task = $this->load($taskId);
        if ($task['status'] !== 'in_progress') {
            throw new ConflictException('Start the task before ticking off steps.', [], 'INVALID_TASK_TRANSITION');
        }
        $this->assertCanWork($task);
        $item = (new TaskChecklistItemModel())->where('task_id', $taskId)->find($itemId) ?? throw new NotFoundException('Checklist item not found.');
        (new TaskChecklistItemModel())->update($item['id'], ['is_completed' => $completed ? 1 : 0, 'completed_by' => $completed ? $this->context->userId() : null, 'completed_at' => $completed ? date('Y-m-d H:i:s') : null]);

        return $this->find($taskId);
    }

    // ---- Templates (task checklists) ------------------------------------

    public function templates(): array
    {
        $templates = (new TaskChecklistModel())->orderBy('name')->findAll();
        $lines = $templates === [] ? [] : (new TaskChecklistTemplateModel())->whereIn('checklist_id', array_column($templates, 'id'))->orderBy('sort_order')->findAll();

        return array_map(static fn ($t) => [...$t, 'tasks' => array_values(array_filter($lines, static fn ($l) => $l['checklist_id'] === $t['id']))], $templates);
    }

    public function saveTemplate(array $data, ?string $id = null): array
    {
        $row = array_intersect_key($data, array_flip(['name', 'description', 'trigger', 'event_type']));
        if (array_key_exists('active', $data)) {
            $row['active'] = filter_var($data['active'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        $id = Transaction::run(function () use ($row, $data, $id): string {
            if ($id !== null) {
                (new TaskChecklistModel())->find($id) ?? throw new NotFoundException('Template not found.');
                (new TaskChecklistModel())->update($id, $row);
            } else {
                $id = (new TaskChecklistModel())->create($row);
            }
            if (isset($data['tasks']) && is_array($data['tasks'])) {
                $existing = array_column((new TaskChecklistTemplateModel())->where('checklist_id', $id)->findAll(), null, 'id');
                $keep = [];
                foreach (array_values($data['tasks']) as $i => $line) {
                    $title = trim((string) ($line['title'] ?? ''));
                    if ($title === '') {
                        throw new ValidationException('Each template task needs a title.', ["tasks.{$i}.title" => 'Title is required.']);
                    }
                    $values = [
                        'checklist_id' => $id, 'title' => mb_substr($title, 0, 191), 'description' => isset($line['description']) ? mb_substr((string) $line['description'], 0, 500) : null,
                        'team_id' => ! empty($line['team_id']) ? $this->team($line['team_id'])['id'] : null,
                        'priority' => in_array($line['priority'] ?? 'normal', OperationalTaskModel::PRIORITIES, true) ? ($line['priority'] ?? 'normal') : 'normal',
                        'offset_hours' => (int) ($line['offset_hours'] ?? 0), 'steps' => array_values(array_filter(array_map('strval', (array) ($line['steps'] ?? [])))), 'sort_order' => $i,
                    ];
                    // Update in place so generation keys of previously generated tasks stay stable.
                    if (! empty($line['id']) && isset($existing[$line['id']])) {
                        (new TaskChecklistTemplateModel())->update($line['id'], $values);
                        $keep[] = $line['id'];
                    } else {
                        $keep[] = (new TaskChecklistTemplateModel())->create($values);
                    }
                }
                foreach (array_diff(array_keys($existing), $keep) as $removed) {
                    (new TaskChecklistTemplateModel())->delete($removed);
                }
            }

            return $id;
        });
        $this->audit->log('operations.template_saved', 'task_checklist', $id, null, $row);

        return current(array_filter($this->templates(), static fn ($t) => $t['id'] === $id));
    }

    /**
     * Generates a template's tasks for a booking or event, timed relative to
     * its start. Idempotent: lines already generated are skipped.
     *
     * @return list<array> newly created tasks
     */
    public function generate(string $templateId, ?string $bookingId, ?string $eventId): array
    {
        $template = (new TaskChecklistModel())->find($templateId) ?? throw new NotFoundException('Template not found.');
        [$bookingId, $eventId, $branchId, $start] = [...$this->references(['booking_id' => $bookingId, 'event_id' => $eventId]), $this->referenceStart($bookingId, $eventId)];
        $refKey = $bookingId !== null ? 'booking:' . $bookingId : 'event:' . $eventId;
        $created = [];
        foreach ((new TaskChecklistTemplateModel())->where('checklist_id', $template['id'])->orderBy('sort_order')->findAll() as $line) {
            $key = 'tpl:' . $line['id'] . ':' . $refKey;
            if ((new OperationalTaskModel())->withDeleted()->where('generation_key', $key)->first() !== null) {
                continue;
            }
            $created[] = $this->create([
                'title' => $line['title'], 'description' => $line['description'], 'team_id' => $line['team_id'], 'priority' => $line['priority'],
                'branch_id' => $branchId, 'booking_id' => $bookingId, 'event_id' => $eventId,
                'due_at' => $start !== null ? date('Y-m-d H:i:s', strtotime($start) + (int) $line['offset_hours'] * 3600) : null,
                'checklist' => $line['steps'] ?? [],
            ], $key, $line['id']);
        }
        $this->audit->log('operations.tasks_generated', 'task_checklist', $templateId, null, ['reference' => $refKey, 'created' => count($created)]);

        return $created;
    }

    /** Listener: run auto-trigger templates when a booking is confirmed or an event published. */
    public static function onDomainEvent(string $trigger, array $payload): void
    {
        $context = service('tenantContext');
        if (! $context->hasTenant() || ! service('moduleService')->isEnabled('operations', $context->tenantId())) {
            return;
        }
        $service = self::make();
        $templates = (new TaskChecklistModel())->where('trigger', $trigger)->where('active', 1)->findAll();
        foreach ($templates as $template) {
            if ($trigger === 'event_published') {
                $event = (new EventModel())->find($payload['event_id']);
                if ($event === null || ($template['event_type'] !== null && $template['event_type'] !== $event['event_type'])) {
                    continue;
                }
                $service->generate($template['id'], null, $payload['event_id']);
            } else {
                $service->generate($template['id'], $payload['booking_id'], null);
            }
        }
    }

    // ---- Teams ---------------------------------------------------------

    public function teams(): array
    {
        $teams = (new TeamModel())->orderBy('name')->findAll();
        $members = $teams === [] ? [] : (new TeamMemberModel())->whereIn('team_id', array_column($teams, 'id'))->findAll();
        $users = $members === [] ? [] : array_column((new UserModel())->whereIn('id', array_unique(array_column($members, 'user_id')))->findAll(), null, 'id');

        return array_map(static fn ($t) => [...$t, 'members' => array_values(array_map(
            static fn ($m) => ['id' => $m['user_id'], 'name' => $users[$m['user_id']]['name'] ?? ''],
            array_filter($members, static fn ($m) => $m['team_id'] === $t['id']),
        ))], $teams);
    }

    public function saveTeam(array $data, ?string $id = null): array
    {
        $row = array_intersect_key($data, array_flip(['name', 'description', 'color', 'branch_id']));
        if (array_key_exists('active', $data)) {
            $row['active'] = filter_var($data['active'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        if (! empty($row['branch_id'])) {
            $this->branch($row['branch_id']);
        }
        $id = Transaction::run(function () use ($row, $data, $id): string {
            if ($id !== null) {
                $this->team($id);
                (new TeamModel())->update($id, $row);
            } else {
                $id = (new TeamModel())->create($row);
            }
            if (isset($data['member_ids']) && is_array($data['member_ids'])) {
                (new TeamMemberModel())->where('team_id', $id)->delete();
                foreach (array_unique($data['member_ids']) as $userId) {
                    (new UserModel())->find((string) $userId) ?? throw new ValidationException('Unknown user.', ['member_ids' => 'Unknown user.']);
                    (new TeamMemberModel())->insert(['team_id' => $id, 'user_id' => $userId, 'created_at' => date('Y-m-d H:i:s')]);
                }
            }

            return $id;
        });
        $this->audit->log('operations.team_saved', 'team', $id, null, $row);

        return current(array_filter($this->teams(), static fn ($t) => $t['id'] === $id));
    }

    // ---- Helpers -------------------------------------------------------

    public function load(string $id): array
    {
        return (new OperationalTaskModel())->find($id) ?? throw new NotFoundException('Task not found.');
    }

    /** Assignees and team members work their own tasks; managers work any. */
    private function assertCanWork(array $task, bool $managerOnly = false): void
    {
        $permissions = service('permissionService');
        if ($permissions->has('operations.task.manage')) {
            return;
        }
        $userId = $this->context->userId();
        $inTeam = $task['team_id'] !== null && (new TeamMemberModel())->where('team_id', $task['team_id'])->where('user_id', $userId)->countAllResults() > 0;
        if ($managerOnly || ! ($task['assigned_to'] === $userId || ($task['assigned_to'] === null && $inTeam))) {
            throw new ForbiddenException('This task is assigned to someone else.');
        }
    }

    private function announceAssignment(string $id): void
    {
        $task = $this->load($id);
        Events::trigger('operations.taskAssigned', ['task_id' => $id, 'assigned_to' => $task['assigned_to'], 'title' => $task['title'], 'due_at' => $task['due_at'], 'priority' => $task['priority']]);
    }

    /** @return array{0:?string,1:?string,2:?string} booking id, event id, their branch */
    private function references(array $data): array
    {
        $bookingId = $eventId = $branchId = null;
        if (! empty($data['booking_id'])) {
            $booking = (new BookingModel())->find($data['booking_id']) ?? throw new ValidationException('Unknown booking.', ['booking_id' => 'Unknown booking.']);
            [$bookingId, $branchId] = [$booking['id'], $booking['branch_id']];
        }
        if (! empty($data['event_id']) && service('moduleService')->isEnabled('events')) {
            $event = (new EventModel())->find($data['event_id']) ?? throw new ValidationException('Unknown event.', ['event_id' => 'Unknown event.']);
            [$eventId, $branchId] = [$event['id'], $branchId ?? $event['branch_id']];
        }

        return [$bookingId, $eventId, $branchId];
    }

    private function referenceStart(?string $bookingId, ?string $eventId): ?string
    {
        if ($bookingId !== null) {
            return (new BookingModel())->find($bookingId)['starts_at'] ?? null;
        }

        return $eventId !== null ? ((new EventModel())->find($eventId)['starts_at'] ?? null) : null;
    }

    private function team(string $id): array
    {
        return (new TeamModel())->find($id) ?? throw new ValidationException('Unknown team.', ['team_id' => 'Unknown team.']);
    }

    private function assignee(string $userId, string $branchId): array
    {
        $user = (new UserModel())->find($userId);
        if ($user === null || $user['status'] !== 'active') {
            throw new ValidationException('Unknown or inactive user.', ['assigned_to' => 'Unknown user.']);
        }
        if ((int) $user['all_branches'] !== 1 && ! in_array($branchId, (new \App\Modules\Users\Models\UserBranchModel())->branchIdsFor($user['id']), true)) {
            throw new ValidationException('This person does not work at the task\'s branch.', ['assigned_to' => 'Not assigned to this branch.']);
        }

        return $user;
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

    private function datetime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $time = strtotime((string) $value);
        if ($time === false) {
            throw new ValidationException('Invalid date/time.', ['due_at' => 'Invalid date/time.']);
        }

        return date('Y-m-d H:i:s', $time);
    }

    private function presentMany(array $rows, bool $detail): array
    {
        if ($rows === []) {
            return [];
        }
        $userIds = array_values(array_filter(array_unique(array_column($rows, 'assigned_to'))));
        $users = $userIds === [] ? [] : array_column((new UserModel())->whereIn('id', $userIds)->findAll(), 'name', 'id');
        $teamIds = array_values(array_filter(array_unique(array_column($rows, 'team_id'))));
        $teams = $teamIds === [] ? [] : array_column((new TeamModel())->whereIn('id', $teamIds)->findAll(), null, 'id');
        $ids = array_column($rows, 'id');
        $items = (new TaskChecklistItemModel())->whereIn('task_id', $ids)->orderBy('sort_order')->findAll();

        return array_map(static function (array $task) use ($users, $teams, $items, $detail): array {
            unset($task['deleted_at'], $task['generation_key']);
            $own = array_values(array_filter($items, static fn ($i) => $i['task_id'] === $task['id']));
            $task['assignee_name'] = $users[$task['assigned_to']] ?? null;
            $task['team'] = isset($teams[$task['team_id']]) ? array_intersect_key($teams[$task['team_id']], array_flip(['id', 'name', 'color'])) : null;
            $task['checklist_progress'] = ['done' => count(array_filter($own, static fn ($i) => (int) $i['is_completed'] === 1)), 'total' => count($own)];
            $task['is_overdue'] = $task['due_at'] !== null && $task['due_at'] < date('Y-m-d H:i:s') && in_array($task['status'], OperationalTaskModel::OPEN, true);
            if ($detail) {
                $task['checklist'] = $own;
            }

            return $task;
        }, $rows);
    }
}
