<?php
namespace App\Modules\Housekeeping\Services;
final class RoomReadinessProvider { public function assertReady(string $roomId):void{(new RoomStatusService(service('tenantContext'),service('audit')))->assertReady($roomId);} }
