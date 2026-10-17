<?php

namespace App\Modules\Notifications\Services;

use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Paginator;
use App\Core\Tenancy\TenantContext;
use App\Modules\Notifications\Channels\EmailChannel;
use App\Modules\Notifications\Channels\NotificationChannel;
use App\Modules\Notifications\Channels\UnconfiguredChannel;
use App\Modules\Notifications\Models\NotificationMessageModel;
use App\Modules\Notifications\Models\NotificationModel;
use App\Modules\Notifications\Models\NotificationTemplateModel;
use App\Modules\Users\Models\UserModel;

/**
 * Central notification service. Business code never sends mail itself: it
 * raises domain events, listeners call notify(), and this service writes
 * in-app notifications and queues outbound messages (communication
 * history). The queue is flushed after the response and by the CLI job, so
 * a rolled-back transaction never sends anything.
 */
final class NotificationService
{
    public function __construct(private readonly TenantContext $context)
    {
    }

    public static function make(): self
    {
        return new self(service('tenantContext'));
    }

    /**
     * @param array{customer?:array, users?:list<string>, permission?:string} $recipients
     */
    public function notify(string $eventKey, array $variables, array $recipients, ?string $entityType = null, ?string $entityId = null, ?string $link = null): void
    {
        $tenantId = $this->context->tenantId();
        if ($tenantId === null || ! service('moduleService')->isEnabled('notifications', $tenantId)) {
            return;
        }
        $config = service('moduleService')->configuration($tenantId, 'notifications');
        if (in_array($eventKey, (array) ($config['disabled_events'] ?? []), true) || ! isset(NotificationCatalog::events()[$eventKey])) {
            return;
        }
        $variables += ['organisation_name' => $this->context->tenant()['name'] ?? ''];
        $now = date('Y-m-d H:i:s');

        $customer = $recipients['customer'] ?? null;
        if ($customer !== null) {
            foreach ((array) ($config['customer_channels'] ?? ['email']) as $channel) {
                if ($channel === 'in_app') {
                    [$subject, $body] = $this->template($eventKey, 'in_app', $variables);
                    (new NotificationModel())->insert(['customer_id' => $customer['id'], 'event_key' => $eventKey, 'title' => html_entity_decode($subject), 'body' => html_entity_decode($body), 'link' => $link, 'entity_type' => $entityType, 'entity_id' => $entityId, 'created_at' => $now]);
                    continue;
                }
                $address = $channel === 'email' ? ($customer['email'] ?? null) : ($customer['phone'] ?? null);
                if ($address) {
                    $this->queue($channel, $eventKey, $address, 'customer', $customer['id'], $variables, $entityType, $entityId);
                }
            }
        }

        $userIds = $recipients['users'] ?? [];
        if (! empty($recipients['permission'])) {
            $userIds = [...$userIds, ...$this->usersWith($recipients['permission'])];
        }
        foreach (array_unique(array_filter($userIds)) as $userId) {
            [$subject, $body] = $this->template($eventKey, 'in_app', $variables);
            (new NotificationModel())->insert(['user_id' => $userId, 'event_key' => $eventKey, 'title' => html_entity_decode($subject), 'body' => html_entity_decode($body), 'link' => $link, 'entity_type' => $entityType, 'entity_id' => $entityId, 'created_at' => $now]);
            if (filter_var($config['staff_email'] ?? false, FILTER_VALIDATE_BOOLEAN) && ($user = (new UserModel())->find($userId)) !== null) {
                $this->queue('email', $eventKey, $user['email'], 'user', $userId, $variables, $entityType, $entityId);
            }
        }
    }

    /** Sends queued messages (all tenants when run from CLI). Returns [sent, failed, skipped]. */
    public static function flushQueue(int $limit = 100): array
    {
        $db = db_connect();
        $rows = $db->table('notification_messages')->where('status', 'queued')->where('attempts <', 5)->orderBy('created_at')->limit($limit)->get()->getResultArray();
        $counts = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        $tenants = [];
        foreach ($rows as $row) {
            $tenants[$row['tenant_id']] ??= (new \App\Models\TenantModel())->find($row['tenant_id']) ?? [];
            $channel = self::channels()[$row['channel']] ?? new UnconfiguredChannel($row['channel']);
            try {
                $result = $channel->deliver($row, $tenants[$row['tenant_id']]);
            } catch (\Throwable $e) {
                log_message('error', 'Notification {id} failed: {message}', ['id' => $row['id'], 'message' => $e->getMessage()]);
                $result = ['status' => 'failed', 'error' => 'Delivery error.'];
            }
            $attempts = (int) $row['attempts'] + 1;
            $status = $result['status'] === 'failed' && $attempts < 5 ? 'queued' : $result['status'];
            $db->table('notification_messages')->where('id', $row['id'])->update([
                'status' => $status, 'attempts' => $attempts, 'failure_reason' => $result['error'] !== null ? mb_substr($result['error'], 0, 500) : null,
                'sent_at' => $result['status'] === 'sent' ? date('Y-m-d H:i:s') : null, 'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $counts[$result['status']]++;
        }

        return $counts;
    }

    /** @return array<string, NotificationChannel> */
    public static function channels(): array
    {
        $channels = ['email' => new EmailChannel(), 'sms' => new UnconfiguredChannel('sms'), 'push' => new UnconfiguredChannel('push'), 'whatsapp' => new UnconfiguredChannel('whatsapp')];
        if (service('tenantContext')->hasTenant()) {
            foreach (service('moduleService')->extensions('notifications.channels') as $channel) {
                if ($channel instanceof NotificationChannel) {
                    $channels[$channel->key()] = $channel;
                }
            }
        }

        return $channels;
    }

    // ---- Inbox --------------------------------------------------------

    public function inbox(array $params, bool $unreadOnly = false): array
    {
        $model = $this->ownInbox();
        if ($unreadOnly) {
            $model->where('read_at', null);
        }
        $page = Paginator::paginate($model, $params, ['title'], ['created_at'], 'created_at');
        $page['unread'] = $this->ownInbox()->where('read_at', null)->countAllResults();

        return $page;
    }

    public function markRead(?string $id = null): int
    {
        $model = $this->ownInbox()->where('read_at', null);
        if ($id !== null) {
            $model->where('id', $id);
        }
        $ids = array_column($model->findAll(), 'id');
        if ($id !== null && $ids === []) {
            throw new NotFoundException('Notification not found.');
        }
        foreach ($ids as $notificationId) {
            (new NotificationModel())->update($notificationId, ['read_at' => date('Y-m-d H:i:s')]);
        }

        return count($ids);
    }

    // ---- Templates & history -------------------------------------------

    public function templates(): array
    {
        $overrides = [];
        foreach ((new NotificationTemplateModel())->findAll() as $row) {
            $overrides[$row['event_key']][$row['channel']] = $row;
        }

        return array_map(static fn (string $key, array $event) => [
            'event_key' => $key, 'label' => $event['label'], 'audience' => $event['audience'], 'variables' => $event['variables'],
            'default' => ['subject' => $event['subject'], 'body' => $event['body']],
            'overrides' => array_values($overrides[$key] ?? []),
        ], array_keys(NotificationCatalog::events()), NotificationCatalog::events());
    }

    public function saveTemplate(string $eventKey, string $channel, ?string $subject, string $body, bool $active): array
    {
        $event = NotificationCatalog::events()[$eventKey] ?? throw new ValidationException('Unknown notification event.', ['event_key' => 'Unknown event.']);
        if (! in_array($channel, NotificationCatalog::CHANNELS, true)) {
            throw new ValidationException('Unknown channel.', ['channel' => 'Unknown channel.']);
        }
        preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/', ($subject ?? '') . $body, $m);
        $unknown = array_diff(array_unique($m[1]), $event['variables'], ['organisation_name']);
        if ($unknown !== []) {
            throw new ValidationException('Unknown template variable: ' . implode(', ', $unknown) . '.', ['body' => 'Unknown variable.']);
        }
        $existing = (new NotificationTemplateModel())->where('event_key', $eventKey)->where('channel', $channel)->first();
        $row = ['event_key' => $eventKey, 'channel' => $channel, 'subject' => $subject !== null ? mb_substr($subject, 0, 191) : null, 'body' => mb_substr($body, 0, 10000), 'active' => $active ? 1 : 0];
        if ($existing) {
            (new NotificationTemplateModel())->update($existing['id'], $row);
        } else {
            (new NotificationTemplateModel())->insert($row);
        }
        service('audit')->log('notification.template_saved', 'notification_template', $existing['id'] ?? null, $existing ? array_intersect_key($existing, $row) : null, $row);

        return (new NotificationTemplateModel())->where('event_key', $eventKey)->where('channel', $channel)->first();
    }

    public function history(array $params, array $filters = []): array
    {
        $model = new NotificationMessageModel();
        foreach (['channel', 'status', 'event_key', 'recipient_id', 'entity_id'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        $page = Paginator::paginate($model, $params, ['recipient', 'subject'], ['created_at', 'status'], 'created_at');
        $page['items'] = array_map(static fn ($m) => array_diff_key($m, ['body' => 1]), $page['items']);

        return $page;
    }

    private function queue(string $channel, string $eventKey, string $recipient, string $type, string $recipientId, array $variables, ?string $entityType, ?string $entityId): void
    {
        if ($channel === 'email' && ! service('featureService')->isEnabled('email_notifications')) {
            return;
        }
        [$subject, $body] = $this->template($eventKey, $channel, $variables);
        if ($subject === null) {
            return; // template disabled for this channel
        }
        (new NotificationMessageModel())->insert([
            'channel' => $channel, 'event_key' => $eventKey, 'recipient' => mb_substr($recipient, 0, 191), 'recipient_type' => $type,
            'recipient_id' => $recipientId, 'subject' => mb_substr(html_entity_decode($subject), 0, 191), 'body' => $body,
            'status' => 'queued', 'entity_type' => $entityType, 'entity_id' => $entityId,
        ]);
    }

    /** @return array{0:?string,1:string} escaped subject/body; null subject = disabled */
    private function template(string $eventKey, string $channel, array $variables): array
    {
        $event = NotificationCatalog::events()[$eventKey];
        $override = (new NotificationTemplateModel())->where('event_key', $eventKey)->where('channel', $channel)->first();
        if ($override !== null && ! (bool) $override['active']) {
            return [null, ''];
        }

        return [
            NotificationCatalog::render($override['subject'] ?? $event['subject'], $variables),
            NotificationCatalog::render($override['body'] ?? $event['body'], $variables),
        ];
    }

    private function usersWith(string $permission): array
    {
        $tenantId = $this->context->requireTenantId();
        $ids = [];
        foreach ((new UserModel())->where('status', 'active')->findAll(200) as $user) {
            if (service('permissionService')->has($permission, $user['id'], $tenantId)) {
                $ids[] = $user['id'];
            }
        }

        return $ids;
    }

    private function ownInbox(): NotificationModel
    {
        $model = new NotificationModel();
        $customer = $this->context->customer();

        return $customer !== null ? $model->where('customer_id', $customer['id']) : $model->where('user_id', $this->context->userId() ?? '');
    }
}
