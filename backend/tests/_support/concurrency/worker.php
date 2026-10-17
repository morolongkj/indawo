<?php

/**
 * Concurrency worker for the MySQL integration suite. Boots CodeIgniter in
 * the testing environment (database.tests.* from the environment), waits
 * for a shared start instant, performs ONE action inside a tenant context
 * and prints a JSON result. Usage: php worker.php <action> <json-args>
 */

declare(strict_types=1);

chdir(dirname(__DIR__, 3));
// The parent passes its secrets/DB settings in the process environment; CodeIgniter
// reads $_ENV first (and .env would otherwise fill it), so promote them.
foreach (['indawo.jwtSecret', 'indawo.signingSecret', 'database.tests.DBDriver', 'database.tests.hostname', 'database.tests.database', 'database.tests.username', 'database.tests.password', 'database.tests.port', 'database.tests.charset', 'database.tests.DBCollat'] as $key) {
    if (($value = getenv($key)) !== false && $value !== '') {
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
}
define('HOMEPATH', getcwd() . DIRECTORY_SEPARATOR);
define('CONFIGPATH', HOMEPATH . 'app/Config/');
define('PUBLICPATH', HOMEPATH . 'public/');
require HOMEPATH . 'vendor/codeigniter4/framework/system/Test/bootstrap.php';

[$action, $json] = [$argv[1] ?? '', $argv[2] ?? '{}'];
$args = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
$tenant = (new App\Models\TenantModel())->find($args['tenant_id']) ?? throw new RuntimeException('tenant');
$user = isset($args['user_id']) ? (new App\Modules\Users\Models\UserModel())->forTenant($tenant['id'])->find($args['user_id']) : null;

// Barrier: every worker starts at the same instant.
while (microtime(true) < (float) $args['start_at']) {
    usleep(500);
}

$context = service('tenantContext');
if ($user !== null) {
    $context->setTenantUser($tenant, $user, null);
}

try {
    $result = $context->runAs($tenant, static function () use ($action, $args, $context): array {
        switch ($action) {
            case 'book':
                $bookings = App\Modules\Finance\Services\FinanceIntegration::bookings();
                $booking = $bookings->create(['customer_id' => $args['customer_id'], 'title' => 'Race', 'items' => [['resource_id' => $args['resource_id'], 'start' => $args['start'], 'end' => $args['end']]]]);
                $bookings->submit($booking['id']);

                return ['ok' => true, 'booking_id' => $booking['id']];
            case 'scan':
                return ['ok' => true, 'result' => App\Modules\Ticketing\Services\TicketScanService::make()->scan($args['event_id'], $args['payload'])['result']];
            case 'pay':
                $payment = App\Modules\Payments\Services\Payments::service()->record(['invoice_id' => $args['invoice_id'], 'provider' => 'cash', 'amount' => $args['amount']]);

                return ['ok' => true, 'allocated' => (float) $payment['amount_allocated']];
            case 'number':
                $numbers = new App\Core\Support\DocumentNumberService($context);
                $out = [];
                for ($i = 0; $i < (int) $args['count']; $i++) {
                    $out[] = $numbers->next('RACE');
                }

                return ['ok' => true, 'numbers' => $out];
            case 'commission':
                App\Core\Support\Transaction::run(static fn () => App\Modules\Marketplace\Services\CommissionService::record('booking', $args['booking_id'], $args['booking_id'], 'BKG-RACE', 'marketplace', 100000, 'LSL', 'pending'));

                return ['ok' => true];
        }
        throw new InvalidArgumentException("Unknown action {$action}");
    });
} catch (App\Core\Exceptions\ApiException $e) {
    $result = ['ok' => false, 'code' => $e->getErrorCode()];
} catch (Throwable $e) {
    $result = ['ok' => false, 'code' => 'ERROR', 'message' => $e->getMessage()];
}

echo json_encode($result), PHP_EOL;
