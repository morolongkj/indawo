<?php

namespace Tests\Feature;

use Tests\Support\TestCase;

final class HousekeepingTest extends TestCase
{
    private array $tenant;
    private string $branchId;
    private array $roomType;
    private array $ratePlan;
    private string $roomId;
    private string $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = $this->createTenant('Housekeeping Lodge');
        $this->branchId = $this->expect($this->api('get', 'branches', $this->tenant['token']), 200)['data'][0]['id'];
        $this->roomType = $this->expect($this->api('post', 'accommodation/room-types', $this->tenant['token'], [
            'branch_id' => $this->branchId,
            'name' => 'Standard Room',
            'code' => 'STD',
            'maximum_adults' => 2,
            'maximum_children' => 0,
            'maximum_occupancy' => 2,
            'base_rate' => 700,
            'currency' => 'LSL',
            'minimum_stay_nights' => 1,
            'publicly_bookable' => true,
        ]), 201)['data'];
        $this->roomId = $this->expect($this->api('post', 'accommodation/rooms', $this->tenant['token'], [
            'branch_id' => $this->branchId,
            'room_type_id' => $this->roomType['id'],
            'room_number' => '101',
            'floor' => '1',
        ]), 201)['data']['id'];
        $this->ratePlan = $this->expect($this->api('post', 'accommodation/rate-plans', $this->tenant['token'], [
            'name' => 'Room only',
            'code' => 'ROOM',
            'meal_plan' => 'room_only',
            'refundable' => true,
            'active' => true,
        ]), 201)['data'];
        $this->customerId = $this->expect($this->api('post', 'customers', $this->tenant['token'], [
            'type' => 'individual',
            'name' => 'Mpho Guest',
            'email' => 'mpho@example.test',
        ]), 201)['data']['id'];
    }

    public function testCheckoutCleaningAndInspectionLifecycle(): void
    {
        $housekeeper = $this->createUser($this->tenant['tenant'], 'housekeeper', 'cleaner@housekeeping.test', [$this->branchId]);
        $stay = $this->createStay('2032-02-10', '2032-02-12');

        $this->api('post', "accommodation/stays/{$stay['id']}/allocate", $this->tenant['token'], [
            'stay_room_id' => $stay['rooms'][0]['id'],
            'room_id' => $this->roomId,
        ])->assertStatus(200);
        $this->api('post', "accommodation/stays/{$stay['id']}/check-in", $this->tenant['token'])->assertStatus(200);
        $this->api('post', "accommodation/stays/{$stay['id']}/check-out", $this->tenant['token'])->assertStatus(200);

        $room = $this->expect($this->api('get', 'housekeeping/rooms', $this->tenant['token']), 200)['data'][0];
        $this->assertSame('dirty', $room['housekeeping']['status']);
        $this->assertFalse($room['ready']);

        $tasks = $this->expect($this->api('get', 'housekeeping/tasks', $this->tenant['token']), 200)['data'];
        $this->assertCount(1, $tasks);
        $this->assertSame('checkout_clean', $tasks[0]['task_type']);
        $taskId = $tasks[0]['id'];

        $this->api('post', "housekeeping/tasks/{$taskId}/assign", $this->tenant['token'], ['assigned_to' => $housekeeper['id']])->assertStatus(200);
        $started = $this->expect($this->api('post', "housekeeping/tasks/{$taskId}/start", $housekeeper['token']), 200)['data'];
        $this->assertSame('in_progress', $started['status']);
        $this->assertNotEmpty($started['checklist']);

        foreach ($started['checklist'] as $item) {
            $this->api('put', "housekeeping/tasks/{$taskId}/checklist/{$item['id']}", $housekeeper['token'], ['completed' => true])->assertStatus(200);
        }
        $completed = $this->expect($this->api('post', "housekeeping/tasks/{$taskId}/complete", $housekeeper['token']), 200)['data'];
        $this->assertSame('completed', $completed['status']);
        $this->assertSame('needs_inspection', $this->roomStatus());

        $inspected = $this->expect($this->api('post', "housekeeping/tasks/{$taskId}/inspect", $this->tenant['token']), 200)['data'];
        $this->assertSame('inspected', $inspected['status']);
        $this->assertSame('inspected', $this->roomStatus());

        $nextStay = $this->createStay('2032-02-12', '2032-02-14');
        $this->api('post', "accommodation/stays/{$nextStay['id']}/allocate", $this->tenant['token'], [
            'stay_room_id' => $nextStay['rooms'][0]['id'],
            'room_id' => $this->roomId,
        ])->assertStatus(200);
        $checkedIn = $this->expect($this->api('post', "accommodation/stays/{$nextStay['id']}/check-in", $this->tenant['token']), 200)['data'];
        $this->assertSame('checked_in', $checkedIn['status']);
    }

    public function testDirtyRoomCannotBeAllocated(): void
    {
        $this->api('put', "housekeeping/rooms/{$this->roomId}/status", $this->tenant['token'], [
            'status' => 'dirty',
            'notes' => 'Previous guest departed',
        ])->assertStatus(200);
        $stay = $this->createStay('2032-03-10', '2032-03-12');

        $this->assertApiError($this->api('post', "accommodation/stays/{$stay['id']}/allocate", $this->tenant['token'], [
            'stay_room_id' => $stay['rooms'][0]['id'],
            'room_id' => $this->roomId,
        ]), 409, 'ROOM_NOT_READY');
    }

    public function testRequiredChecklistAndTaskTransitionsAreEnforced(): void
    {
        $task = $this->expect($this->api('post', 'housekeeping/tasks', $this->tenant['token'], [
            'room_id' => $this->roomId,
            'task_type' => 'checkout_clean',
            'priority' => 'high',
        ]), 201)['data'];

        $this->assertApiError($this->api('post', "housekeeping/tasks/{$task['id']}/complete", $this->tenant['token']), 409, 'INVALID_TASK_TRANSITION');
        $this->api('post', "housekeeping/tasks/{$task['id']}/start", $this->tenant['token'])->assertStatus(200);
        $this->assertApiError($this->api('post', "housekeeping/tasks/{$task['id']}/complete", $this->tenant['token']), 409, 'CHECKLIST_INCOMPLETE');
    }

    public function testCheckInIsBlockedWhenAnAllocatedRoomBecomesDirty(): void
    {
        $stay = $this->createStay('2032-04-10', '2032-04-12');
        $this->api('post', "accommodation/stays/{$stay['id']}/allocate", $this->tenant['token'], [
            'stay_room_id' => $stay['rooms'][0]['id'],
            'room_id' => $this->roomId,
        ])->assertStatus(200);
        $this->api('put', "housekeeping/rooms/{$this->roomId}/status", $this->tenant['token'], ['status' => 'dirty'])->assertStatus(200);

        $this->assertApiError($this->api('post', "accommodation/stays/{$stay['id']}/check-in", $this->tenant['token']), 409, 'ROOM_NOT_READY');
    }

    public function testTodaysDirtyArrivalIsAnUrgentTurnaround(): void
    {
        $today = date('Y-m-d');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $stay = $this->createStay($today, $tomorrow);
        $this->api('post', "accommodation/stays/{$stay['id']}/allocate", $this->tenant['token'], [
            'stay_room_id' => $stay['rooms'][0]['id'],
            'room_id' => $this->roomId,
        ])->assertStatus(200);
        $this->api('put', "housekeeping/rooms/{$this->roomId}/status", $this->tenant['token'], ['status' => 'dirty'])->assertStatus(200);

        $dashboard = $this->expect($this->api('get', 'housekeeping/dashboard', $this->tenant['token']), 200)['data'];
        $this->assertSame($this->roomId, $dashboard['urgent_turnarounds'][0]['room']['id']);
        $this->assertSame('urgent', $dashboard['urgent_turnarounds'][0]['turnaround_priority']);
    }

    public function testHousekeepingDataIsTenantIsolated(): void
    {
        $other = $this->createTenant('Other Housekeeping Lodge');
        $this->assertApiError($this->api('put', "housekeeping/rooms/{$this->roomId}/status", $other['token'], ['status' => 'dirty']), 404);
        $this->assertSame([], $this->expect($this->api('get', 'housekeeping/rooms', $other['token']), 200)['data']);
    }

    private function createStay(string $checkIn, string $checkOut): array
    {
        $r = $this->api('post', 'accommodation/stays', $this->tenant['token'], [
            'branch_id' => $this->branchId,
            'customer_id' => $this->customerId,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'adults' => 1,
            'children' => 0,
            'rooms' => [[
                'room_type_id' => $this->roomType['id'],
                'rate_plan_id' => $this->ratePlan['id'],
                'quantity' => 1,
                'adults' => 1,
                'children' => 0,
            ]],
        ]);
        $this->assertSame(201, $r->response()->getStatusCode(), (string) $r->response()->getBody());

        return $this->json($r)['data'];
    }

    private function roomStatus(): string
    {
        return $this->expect($this->api('get', "housekeeping/rooms?room_type_id={$this->roomType['id']}", $this->tenant['token']), 200)['data'][0]['housekeeping']['status'];
    }
}
