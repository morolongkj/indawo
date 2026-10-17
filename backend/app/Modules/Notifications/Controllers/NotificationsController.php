<?php

namespace App\Modules\Notifications\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Notifications\Models\NotificationMessageModel;
use App\Modules\Notifications\Services\NotificationCatalog;
use App\Modules\Notifications\Services\NotificationService;
use CodeIgniter\HTTP\ResponseInterface;

final class NotificationsController extends ApiController
{
    /** Staff or portal customer inbox (resolved from the session). */
    public function inbox(): ResponseInterface
    {
        $page = NotificationService::make()->inbox($this->listParams(20), filter_var($this->request->getGet('unread') ?? false, FILTER_VALIDATE_BOOLEAN));
        $unread = $page['unread'];
        unset($page['unread']);

        return $this->paginated($page, '', ['unread' => $unread]);
    }

    public function markRead(?string $id = null): ResponseInterface
    {
        return $this->ok(['marked' => NotificationService::make()->markRead($id)]);
    }

    public function templates(): ResponseInterface
    {
        return $this->ok(NotificationService::make()->templates());
    }

    public function saveTemplate(): ResponseInterface
    {
        $data = $this->validated([
            'event_key' => 'required|string|max_length[60]', 'channel' => 'required|in_list[' . implode(',', NotificationCatalog::CHANNELS) . ']',
            'subject' => 'permit_empty|string|max_length[191]', 'body' => 'required|string|max_length[10000]', 'active' => 'permit_empty|bool_like',
        ]);

        return $this->ok(NotificationService::make()->saveTemplate($data['event_key'], $data['channel'], $data['subject'] ?? null, $data['body'], filter_var($data['active'] ?? true, FILTER_VALIDATE_BOOLEAN)), 'Template saved.');
    }

    public function history(): ResponseInterface
    {
        $filters = $this->validated([
            'channel' => 'permit_empty|alpha_dash', 'status' => 'permit_empty|in_list[' . implode(',', NotificationMessageModel::STATUSES) . ']',
            'event_key' => 'permit_empty|string|max_length[60]', 'recipient_id' => 'permit_empty|is_uuid', 'entity_id' => 'permit_empty|is_uuid',
        ], $this->request->getGet() ?? []);

        return $this->paginated(NotificationService::make()->history($this->listParams(), $filters));
    }

    public function settings(): ResponseInterface
    {
        $config = service('moduleService')->configuration($this->context()->requireTenantId(), 'notifications');
        $channels = array_map(static fn ($c) => ['key' => $c->key(), 'configured' => $c->isConfigured()], array_values(NotificationService::channels()));

        return $this->ok([...$config, 'channels' => [['key' => 'in_app', 'configured' => true], ...$channels]]);
    }

    public function updateSettings(): ResponseInterface
    {
        $input = $this->input();
        $update = [];
        if (array_key_exists('disabled_events', $input)) {
            $update['disabled_events'] = array_values(array_intersect((array) $input['disabled_events'], array_keys(NotificationCatalog::events())));
        }
        if (array_key_exists('customer_channels', $input)) {
            $update['customer_channels'] = array_values(array_intersect((array) $input['customer_channels'], NotificationCatalog::CHANNELS));
        }
        if (array_key_exists('staff_email', $input)) {
            $update['staff_email'] = filter_var($input['staff_email'], FILTER_VALIDATE_BOOLEAN);
        }

        return $this->ok(service('moduleService')->updateConfiguration($this->context()->requireTenantId(), 'notifications', $update), 'Notification settings updated.');
    }
}
