<?php

namespace Tests\Feature;

use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Customers\Models\CustomerModel;
use Tests\Support\TestCase;

final class CustomerMergeTest extends TestCase
{
    public function testDuplicatesAreGroupedByEmailPhoneOrName(): void
    {
        $tenant = $this->createTenant('Merge Detect');
        $a = $this->customer($tenant, ['name' => 'Thabo Mokoena', 'email' => 'thabo@example.test']);
        $b = $this->customer($tenant, ['name' => 'T. Mokoena', 'email' => 'THABO@example.test']);
        $c = $this->customer($tenant, ['name' => 'Thabo M', 'phone' => '+266 5800 1234']);
        $d = $this->customer($tenant, ['name' => 'Someone Else', 'phone' => '58001234']);
        $this->customer($tenant, ['name' => 'Unrelated Person', 'email' => 'other@example.test']);

        $groups = $this->expect($this->api('get', 'customers/duplicates', $tenant['token']), 200)['data'];
        $this->assertCount(2, $groups);
        $sets = array_map(static fn ($g) => array_column($g['customers'], 'id'), $groups);
        $this->assertContains([$a['id'], $b['id']], $sets);
        $this->assertContains([$c['id'], $d['id']], $sets);
    }

    public function testMergeMovesRecordsFillsBlanksAndRetiresTheDuplicate(): void
    {
        $tenant = $this->createTenant('Merge Records');
        $target = $this->customer($tenant, ['name' => 'ABC Institute', 'email' => 'info@abc.test', 'notes' => 'Key account']);
        $source = $this->customer($tenant, ['name' => 'ABC Inst.', 'email' => 'bookings@abc.test', 'phone' => '+266 2231 0000', 'tax_number' => 'TIN-1', 'notes' => 'Pays by EFT']);
        $resource = $this->resource($tenant);
        $bookingA = $this->booking($tenant, $source['id'], $resource, 9);
        $bookingB = $this->booking($tenant, $source['id'], $resource, 13);

        $preview = $this->expect($this->api('get', "customers/{$target['id']}/merge/{$source['id']}", $tenant['token']), 200)['data'];
        $this->assertSame(2, $preview['records']['bookings']);

        $result = $this->expect($this->api('post', "customers/{$target['id']}/merge", $tenant['token'], [
            'source_id' => $source['id'], 'fields' => ['email'],
        ]), 200)['data'];
        $merged = $result['customer'];
        $this->assertSame('ABC Institute', $merged['name']);
        $this->assertSame('bookings@abc.test', $merged['email']);
        $this->assertSame('+266 2231 0000', $merged['phone']);
        $this->assertSame('TIN-1', $merged['tax_number']);
        $this->assertStringContainsString('Key account', $merged['notes']);
        $this->assertStringContainsString('Pays by EFT', $merged['notes']);
        $this->assertSame(2, $result['moved']['bookings']);

        foreach ([$bookingA, $bookingB] as $booking) {
            $this->assertSame($target['id'], (new BookingModel())->forTenant($tenant['tenant']['id'])->find($booking['id'])['customer_id']);
        }
        $this->assertApiError($this->api('get', "customers/{$source['id']}", $tenant['token']), 404);
        $tombstone = (new CustomerModel())->forTenant($tenant['tenant']['id'])->withDeleted()->find($source['id']);
        $this->assertSame($target['id'], $tombstone['merged_into_id']);
    }

    public function testBlockedDuplicateBlocksTheMergedCustomer(): void
    {
        $tenant = $this->createTenant('Merge Blocked');
        $target = $this->customer($tenant, ['name' => 'Clean Record']);
        $source = $this->customer($tenant, ['name' => 'Blocked Record', 'status' => 'blocked']);

        $merged = $this->expect($this->api('post', "customers/{$target['id']}/merge", $tenant['token'], ['source_id' => $source['id']]), 200)['data']['customer'];
        $this->assertSame('blocked', $merged['status']);
    }

    public function testMergeIsTenantIsolatedAndRejectsSelfMerge(): void
    {
        $a = $this->createTenant('Merge Tenant A');
        $b = $this->createTenant('Merge Tenant B');
        $mine = $this->customer($a, ['name' => 'Mine']);
        $theirs = $this->customer($b, ['name' => 'Theirs']);

        $this->assertApiError($this->api('post', "customers/{$mine['id']}/merge", $a['token'], ['source_id' => $mine['id']]), 422);
        $this->assertApiError($this->api('post', "customers/{$mine['id']}/merge", $a['token'], ['source_id' => $theirs['id']]), 422);
        $this->assertApiError($this->api('post', "customers/{$theirs['id']}/merge", $a['token'], ['source_id' => $mine['id']]), 404);
        $this->expect($this->api('get', "customers/{$theirs['id']}", $b['token']), 200);
    }

    private function customer(array $tenant, array $data): array
    {
        return $this->expect($this->api('post', 'customers', $tenant['token'], ['type' => 'individual', ...$data]), 201)['data'];
    }

    private function resource(array $tenant): array
    {
        $branches = $this->expect($this->api('get', 'branches', $tenant['token']), 200)['data'];
        $types = $this->expect($this->api('get', 'resource-types', $tenant['token']), 200)['data'];
        $type = current(array_filter($types, static fn ($type) => $type['default_booking_mode'] === 'hourly'));
        $resource = $this->expect($this->api('post', 'resources', $tenant['token'], [
            'branch_id' => $branches[0]['id'], 'resource_type_id' => $type['id'], 'name' => 'Hall', 'code' => 'HALL',
            'booking_mode' => 'hourly', 'price' => 100, 'currency' => 'LSL',
        ]), 201)['data'];

        return ['id' => $resource['id'], 'branch_id' => $branches[0]['id']];
    }

    private function booking(array $tenant, string $customerId, array $resource, int $hour): array
    {
        $day = date('Y-m-d', strtotime('+12 days'));

        return $this->expect($this->api('post', 'bookings', $tenant['token'], [
            'customer_id' => $customerId, 'branch_id' => $resource['branch_id'], 'title' => 'Workshop',
            'items' => [['resource_id' => $resource['id'], 'start' => sprintf('%s %02d:00:00', $day, $hour), 'end' => sprintf('%s %02d:00:00', $day, $hour + 2)]],
        ]), 201)['data'];
    }
}
