<?php

namespace App\Modules\Housekeeping\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\{NotFoundException, ValidationException};
use App\Core\Tenancy\TenantContext;
use App\Modules\Accommodation\Models\RoomModel;
use App\Modules\Housekeeping\Models\{IssueModel, LostFoundModel};
use CodeIgniter\HTTP\Files\UploadedFile;

final class RecordsService
{
    public function __construct(private readonly TenantContext $context, private readonly AuditService $audit) {}

    public function issues(): array
    {
        return array_map([$this, 'presentIssue'], (new IssueModel())->orderBy('created_at', 'desc')->findAll());
    }

    public function createIssue(array $data): array
    {
        $room = (new RoomModel())->find($data['room_id']) ?? throw new ValidationException('Unknown room.');
        $id = (new IssueModel())->create([
            'branch_id' => $room['branch_id'], 'room_id' => $room['id'], 'task_id' => $data['task_id'] ?? null,
            'reported_by' => $this->context->userId(), 'category' => $data['category'],
            'description' => $data['description'], 'severity' => $data['severity'] ?? 'normal', 'status' => 'open',
        ]);
        $this->audit->log('housekeeping.issue_reported', 'housekeeping_issue', $id, null, ['room_id' => $room['id'], 'category' => $data['category']]);
        return $this->presentIssue((new IssueModel())->find($id));
    }

    public function updateIssue(string $id, array $data): array
    {
        $old = (new IssueModel())->find($id) ?? throw new NotFoundException('Issue not found.');
        if (($data['status'] ?? null) === 'resolved') $data['resolved_at'] = date('Y-m-d H:i:s');
        (new IssueModel())->update($id, array_intersect_key($data, array_flip(['status', 'severity', 'description', 'resolved_at'])));
        $this->audit->log('housekeeping.issue_updated', 'housekeeping_issue', $id, $old, $data);
        return $this->presentIssue((new IssueModel())->find($id));
    }

    public function uploadIssuePhoto(string $id, ?UploadedFile $file, int $maxKb): array
    {
        $issue = (new IssueModel())->find($id) ?? throw new NotFoundException('Issue not found.');
        if ($file === null || ! $file->isValid()) throw new ValidationException('Please upload a valid image.', ['photo' => 'Please upload a valid image.']);
        $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        $mime = $file->getMimeType();
        if (! isset($allowed[$mime]) || @getimagesize($file->getTempName()) === false) throw new ValidationException('Evidence must be a PNG, JPG or WEBP image.', ['photo' => 'Unsupported image.']);
        if ($file->getSizeByUnit('kb') > $maxKb) throw new ValidationException("Evidence must be smaller than {$maxKb} KB.", ['photo' => 'Image is too large.']);
        $dir = 'uploads/tenants/' . $this->context->requireTenantId() . '/housekeeping';
        $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        if (! is_dir(WRITEPATH . $dir)) mkdir(WRITEPATH . $dir, 0775, true);
        $file->move(WRITEPATH . $dir, $name);
        $path = $dir . '/' . $name;
        (new IssueModel())->update($id, ['photo_path' => $path]);
        $this->audit->log('housekeeping.issue_photo_added', 'housekeeping_issue', $id, ['photo_path' => $issue['photo_path']], ['photo_path' => $path]);
        return $this->presentIssue((new IssueModel())->find($id));
    }

    public function issuePhotoPath(string $id): string
    {
        $issue = (new IssueModel())->find($id) ?? throw new NotFoundException('Issue not found.');
        $path = $issue['photo_path'];
        $prefix = 'uploads/tenants/' . $this->context->requireTenantId() . '/housekeeping/';
        if (! $path || ! str_starts_with($path, $prefix) || str_contains($path, '..') || ! is_file(WRITEPATH . $path)) throw new NotFoundException('Issue evidence not found.');
        return WRITEPATH . $path;
    }

    public function lostFound(): array { return (new LostFoundModel())->orderBy('found_at', 'desc')->findAll(); }

    public function createLostFound(array $data): array
    {
        $room = (new RoomModel())->find($data['room_id']) ?? throw new ValidationException('Unknown room.');
        $id = (new LostFoundModel())->create([
            'branch_id' => $room['branch_id'], 'room_id' => $room['id'], 'stay_id' => $data['stay_id'] ?? null,
            'reported_by' => $this->context->userId(), 'item_description' => $data['item_description'],
            'found_at' => $data['found_at'] ?? date('Y-m-d H:i:s'), 'status' => 'found', 'notes' => $data['notes'] ?? null,
        ]);
        $this->audit->log('housekeeping.lost_found_recorded', 'housekeeping_lost_found', $id);
        return (new LostFoundModel())->find($id);
    }

    public function updateLostFound(string $id, array $data): array
    {
        $old = (new LostFoundModel())->find($id) ?? throw new NotFoundException('Lost-and-found record not found.');
        if (($data['status'] ?? null) === 'guest_contacted') $data['guest_contacted_at'] = date('Y-m-d H:i:s');
        if (($data['status'] ?? null) === 'returned') $data['returned_at'] = date('Y-m-d H:i:s');
        (new LostFoundModel())->update($id, array_intersect_key($data, array_flip(['status', 'notes', 'guest_contacted_at', 'returned_at'])));
        $this->audit->log('housekeeping.lost_found_updated', 'housekeeping_lost_found', $id, $old, $data);
        return (new LostFoundModel())->find($id);
    }

    private function presentIssue(array $issue): array
    {
        $issue['has_photo'] = (bool) $issue['photo_path'];
        unset($issue['photo_path']);
        return $issue;
    }
}
