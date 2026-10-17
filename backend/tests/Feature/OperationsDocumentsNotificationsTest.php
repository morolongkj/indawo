<?php

namespace Tests\Feature;

use App\Core\Mail\Mailer;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Notifications\Services\NotificationCatalog;
use App\Modules\Notifications\Services\NotificationService;
use Tests\Support\Fixtures;
use Tests\Support\TestCase;
use Tests\Support\TestUpload;

final class OperationsDocumentsNotificationsTest extends TestCase
{
    use Fixtures;

    private array $tenant;
    private array $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Mailer::reset();
        $this->tenant = $this->createTenant('Ops Centre');
        $this->customer = $this->makeCustomer($this->tenant, 'Wedding Couple', 'couple@example.test');
    }

    // ---- Operations ----------------------------------------------------

    public function testConfirmedBookingGeneratesTemplateTasksOnce(): void
    {
        $facilities = $this->expect($this->api('post', 'operations/teams', $this->tenant['token'], ['name' => 'Facilities']), 200)['data'];
        $this->expect($this->api('post', 'operations/templates', $this->tenant['token'], [
            'name' => 'Wedding setup', 'trigger' => 'booking_confirmed',
            'tasks' => [
                ['title' => 'Arrange 300 chairs', 'team_id' => $facilities['id'], 'offset_hours' => -24, 'steps' => ['Count chairs', 'Set rows']],
                ['title' => 'Clean hall', 'team_id' => $facilities['id'], 'offset_hours' => -4, 'priority' => 'high'],
            ],
        ]), 200);
        $resource = $this->makeResource($this->tenant, 'daily', 1000);
        $booking = $this->makeBooking($this->tenant, $this->customer['id'], $resource['id'], 1);
        $this->expect($this->api('post', "bookings/{$booking['id']}/confirm", $this->tenant['token']), 200);

        $tasks = $this->expect($this->api('get', "operations/tasks?booking_id={$booking['id']}", $this->tenant['token']), 200)['data'];
        $this->assertCount(2, $tasks);
        $chairs = current(array_filter($tasks, static fn ($t) => $t['title'] === 'Arrange 300 chairs'));
        $this->assertSame(date('Y-m-d H:i:s', strtotime($booking['starts_at']) - 86400), $chairs['due_at']);
        $this->assertSame(['done' => 0, 'total' => 2], $chairs['checklist_progress']);

        $template = $this->expect($this->api('get', 'operations/templates', $this->tenant['token']), 200)['data'][0];
        $this->expect($this->api('post', "operations/templates/{$template['id']}/generate", $this->tenant['token'], ['booking_id' => $booking['id']]), 200);
        $this->assertCount(2, $this->expect($this->api('get', "operations/tasks?booking_id={$booking['id']}", $this->tenant['token']), 200)['data']);
    }

    public function testTaskWorkflowChecklistAndAssigneeRules(): void
    {
        $worker = $this->createUser($this->tenant['tenant'], 'staff', 'worker@ops.test');
        $other = $this->createUser($this->tenant['tenant'], 'staff', 'other@ops.test');
        $task = $this->expect($this->api('post', 'operations/tasks', $this->tenant['token'], [
            'title' => 'Set up PA system', 'assigned_to' => $worker['id'], 'priority' => 'high', 'checklist' => ['Test microphones', 'Sound check'],
        ]), 201)['data'];
        $this->assertSame('assigned', $task['status']);

        $this->assertSame([], $this->expect($this->api('get', 'operations/tasks', $other['token']), 200)['data']);
        $this->assertCount(1, $this->expect($this->api('get', 'operations/tasks', $worker['token']), 200)['data']);
        $this->assertApiError($this->api('post', "operations/tasks/{$task['id']}/start", $other['token']), 403);
        $this->assertApiError($this->api('post', 'operations/tasks', $worker['token'], ['title' => 'x']), 403);

        $started = $this->expect($this->api('post', "operations/tasks/{$task['id']}/start", $worker['token']), 200)['data'];
        $this->assertApiError($this->api('post', "operations/tasks/{$task['id']}/complete", $worker['token']), 409, 'CHECKLIST_INCOMPLETE');
        $this->assertApiError($this->api('post', "operations/tasks/{$task['id']}/block", $worker['token']), 422);
        $this->expect($this->api('post', "operations/tasks/{$task['id']}/block", $worker['token'], ['reason' => 'Speaker cable missing']), 200);
        $this->expect($this->api('post', "operations/tasks/{$task['id']}/resume", $worker['token']), 200);
        foreach ($started['checklist'] as $item) {
            $this->expect($this->api('put', "operations/tasks/{$task['id']}/checklist/{$item['id']}", $worker['token'], ['completed' => true]), 200);
        }
        $this->assertSame('completed', $this->expect($this->api('post', "operations/tasks/{$task['id']}/complete", $worker['token']), 200)['data']['status']);
    }

    // ---- Notifications -------------------------------------------------

    public function testAssignmentCreatesInAppNotificationAndQuotationEmailIsQueued(): void
    {
        $worker = $this->createUser($this->tenant['tenant'], 'staff', 'notify@ops.test');
        $this->expect($this->api('post', 'operations/tasks', $this->tenant['token'], ['title' => 'Prepare 20 rooms', 'assigned_to' => $worker['id']]), 201);
        $inbox = $this->json($this->api('get', 'notifications', $worker['token']));
        $this->assertSame(1, $inbox['meta']['unread']);
        $this->assertSame('New task: Prepare 20 rooms', $inbox['data'][0]['title']);
        $this->expect($this->api('post', 'notifications/read', $worker['token']), 200);
        $this->assertSame(0, $this->json($this->api('get', 'notifications', $worker['token']))['meta']['unread']);

        $quote = $this->expect($this->api('post', 'finance/quotations', $this->tenant['token'], ['customer_id' => $this->customer['id'], 'items' => [['description' => 'Hall', 'quantity' => 1, 'unit_price' => 100]]]), 201)['data'];
        $this->expect($this->api('post', "finance/quotations/{$quote['id']}/send", $this->tenant['token']), 200);
        $history = $this->expect($this->api('get', 'notifications/history', $this->tenant['token']), 200)['data'];
        $this->assertSame('quotation.sent', $history[0]['event_key']);
        $this->assertSame('queued', $history[0]['status']);
        $this->assertSame('couple@example.test', $history[0]['recipient']);

        $counts = NotificationService::flushQueue();
        $this->assertSame(1, $counts['sent']);
        $this->assertStringContainsString($quote['quotation_number'], Mailer::captured()[0]['subject']);
        $this->assertSame('sent', $this->expect($this->api('get', 'notifications/history', $this->tenant['token']), 200)['data'][0]['status']);
    }

    public function testTemplateVariablesAreEscapedAndValidated(): void
    {
        $this->assertSame('Hello &lt;script&gt;x&lt;/script&gt; &lt;b&gt;', NotificationCatalog::render('Hello {{customer_name}} <b>', ['customer_name' => '<script>x</script>']));
        $this->assertApiError($this->api('put', 'notifications/templates', $this->tenant['token'], [
            'event_key' => 'quotation.sent', 'channel' => 'email', 'subject' => 'Hi', 'body' => 'Leak {{jwt_secret}}',
        ]), 422);
        $this->expect($this->api('put', 'notifications/templates', $this->tenant['token'], [
            'event_key' => 'quotation.sent', 'channel' => 'email', 'subject' => 'Your quote {{quotation_number}}', 'body' => 'Dear {{customer_name}}, total {{amount}}.',
        ]), 200);
        $quote = $this->expect($this->api('post', 'finance/quotations', $this->tenant['token'], ['customer_id' => $this->customer['id'], 'items' => [['description' => 'Hall', 'quantity' => 1, 'unit_price' => 100]]]), 201)['data'];
        $this->expect($this->api('post', "finance/quotations/{$quote['id']}/send", $this->tenant['token']), 200);
        NotificationService::flushQueue();
        $this->assertSame('Your quote ' . $quote['quotation_number'], Mailer::captured()[0]['subject']);

        // Disabling the module stops new notifications without deleting history.
        $this->expect($this->api('post', 'modules/notifications/disable', $this->tenant['token']), 200);
        $this->assertApiError($this->api('get', 'notifications/history', $this->tenant['token']), 403, 'MODULE_DISABLED');
        $this->assertSame(1, db_connect()->table('notification_messages')->countAllResults());
    }

    // ---- Documents -----------------------------------------------------

    public function testDocumentsArePrivateTenantScopedAndPermissionChecked(): void
    {
        $resource = $this->makeResource($this->tenant, 'daily', 500);
        $booking = $this->makeBooking($this->tenant, $this->customer['id'], $resource['id'], 1);
        $tenant = $this->tenant['tenant'];
        $doc = service('tenantContext')->runAs($tenant, static fn () => DocumentService::make()->upload(TestUpload::pdf('contract.pdf'), [
            'owner_type' => 'booking', 'owner_id' => $booking['id'], 'category' => 'contract', 'title' => 'Signed contract', 'visibility' => 'customer',
        ]));
        $this->assertSame($this->customer['id'], $doc['customer_id']);
        $this->assertArrayNotHasKey('storage_path', $doc);

        $row = db_connect()->table('documents')->where('id', $doc['id'])->get()->getRowArray();
        $this->assertStringStartsWith('uploads/tenants/' . $tenant['id'] . '/documents/', $row['storage_path']);
        $this->assertStringNotContainsString('contract', basename($row['storage_path']));
        $this->assertFileDoesNotExist(FCPATH . $row['storage_path']);

        $download = $this->api('get', "documents/{$doc['id']}/download", $this->tenant['token']);
        $download->assertStatus(200);
        $this->assertStringStartsWith('%PDF', (string) $download->response()->getBody());

        $other = $this->createTenant('Doc Intruder');
        $this->assertApiError($this->api('get', "documents/{$doc['id']}/download", $other['token']), 404);
        $housekeeper = $this->createUser($tenant, 'housekeeper', 'hk@ops.test');
        $this->assertApiError($this->api('get', "documents/{$doc['id']}/download", $housekeeper['token']), 403);

        $this->assertThrows(static fn () => service('tenantContext')->runAs($tenant, static fn () => DocumentService::make()->upload(
            TestUpload::fromContents('<?php echo 1;', 'shell.php', 'text/x-php'), ['owner_type' => 'booking', 'owner_id' => $booking['id']],
        )), \App\Core\Exceptions\ValidationException::class);
        $this->assertThrows(static fn () => service('tenantContext')->runAs($tenant, static fn () => DocumentService::make()->upload(
            TestUpload::fromContents('not really a pdf', 'fake.pdf', 'application/pdf'), ['owner_type' => 'booking', 'owner_id' => $booking['id']],
        )), \App\Core\Exceptions\ValidationException::class);
        $this->assertThrows(static fn () => service('tenantContext')->runAs($other['tenant'], static fn () => DocumentService::make()->upload(
            TestUpload::pdf(), ['owner_type' => 'booking', 'owner_id' => $booking['id']],
        )), \App\Core\Exceptions\ValidationException::class);

        // Customer sees shared documents in the portal; internal ones stay hidden.
        service('tenantContext')->runAs($tenant, static fn () => DocumentService::make()->upload(TestUpload::pdf('internal.pdf'), ['owner_type' => 'booking', 'owner_id' => $booking['id'], 'visibility' => 'internal']));
        $session = $this->portalSession('couple@example.test');
        $portalDocs = $this->expect($this->api('get', 'portal/documents', $session), 200)['data'];
        $this->assertSame(['Signed contract'], array_column($portalDocs, 'title'));
        $this->api('get', "portal/documents/{$doc['id']}/download", $session)->assertStatus(200);
    }

    private function portalSession(string $email): string
    {
        Mailer::reset();
        $this->expect($this->api('post', "public/{$this->tenant['tenant']['slug']}/portal/request-link", null, ['email' => $email]), 200);
        preg_match('/token=([A-Za-z0-9_-]+)/', html_entity_decode(Mailer::captured()[0]['html']), $m);

        return $this->expect($this->api('post', "public/{$this->tenant['tenant']['slug']}/portal/session", null, ['token' => $m[1]]), 200)['data']['access_token'];
    }

    private function assertThrows(callable $callback, string $class): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e);

            return;
        }
        $this->fail("Expected {$class}.");
    }
}
