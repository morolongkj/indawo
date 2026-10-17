<?php

namespace App\Modules\Resources\Services;

use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Modules\ModuleService;
use App\Core\Tenancy\TenantContext;
use App\Modules\Resources\Availability\AvailabilityResult;
use App\Modules\Resources\Availability\Occupancy;
use App\Modules\Resources\Availability\RecurrenceRule;
use App\Modules\Resources\Availability\Window;
use App\Modules\Resources\Contracts\OccupancyProvider;
use App\Modules\Resources\Models\ClosureModel;
use App\Modules\Resources\Models\ResourceModel;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The reusable availability engine. Used by the API (checks, slots,
 * calendar) and — from Phase 3 — by the Bookings module inside withLock()
 * before writing, so double bookings are prevented server-side.
 *
 * Every resource has a capacity ("quantity", 1 for rooms/halls). A request
 * is available when, across its buffered window, the peak load of overlapping
 * closures and occupancies plus the requested quantity stays within capacity,
 * and the resource's own rules (status, durations, operating hours) pass.
 */
final class AvailabilityService
{
    public const EXTENSION_POINT = 'resources.occupancy';

    private const WEEKDAYS = [1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly ModuleService $modules,
    ) {
    }

    /**
     * @param array{allow_past?: bool, ignore_reference?: string|null} $options
     */
    public function check(string|array $resource, string $start, string $end, int $quantity = 1, array $options = []): AvailabilityResult
    {
        $resource = is_array($resource) ? $resource : $this->resource($resource);
        $window   = Window::forResource($resource, $start, $end);
        [$from, $to] = $this->fetchBounds($resource, $window);

        $occupancies = $this->occupancies([$resource], $from, $to, $options['ignore_reference'] ?? null);

        return $this->evaluate($resource, $window, $quantity, $occupancies, $options);
    }

    /**
     * Check every occurrence of a recurring request.
     *
     * @return array{all_available: bool, available_count: int, occurrences: list<array>}
     */
    public function checkSeries(string $resourceId, string $start, string $end, array $recurrence, int $quantity = 1, array $options = []): array
    {
        $resource    = $this->resource($resourceId);
        $occurrences = RecurrenceRule::fromArray($recurrence)->expand($start, $end);
        if ($occurrences === []) {
            throw new ValidationException('The recurrence produces no occurrences.', ['recurrence' => 'No occurrences.']);
        }

        // One provider query covering the whole series.
        $first       = Window::forResource($resource, $occurrences[0]['start'], $occurrences[0]['end']);
        $lastOcc     = end($occurrences);
        $last        = Window::forResource($resource, $lastOcc['start'], $lastOcc['end']);
        [$from]      = $this->fetchBounds($resource, $first);
        [, $to]      = $this->fetchBounds($resource, $last);
        $occupancies = $this->occupancies([$resource], $from, $to, $options['ignore_reference'] ?? null);

        $results = [];
        foreach ($occurrences as $occ) {
            $window    = Window::forResource($resource, $occ['start'], $occ['end']);
            $results[] = $this->evaluate($resource, $window, $quantity, $occupancies, $options)->toArray();
        }
        $availableCount = count(array_filter($results, static fn ($r) => $r['available']));

        return [
            'all_available'   => $availableCount === count($results),
            'available_count' => $availableCount,
            'occurrences'     => $results,
        ];
    }

    /**
     * Bookable start times on a date for a time-based resource.
     *
     * @return list<array{start:string, end:string, remaining:int}>
     */
    public function slots(string $resourceId, string $date, int $durationMinutes, ?int $stepMinutes = null, int $quantity = 1): array
    {
        $resource = $this->resource($resourceId);
        if (! in_array($resource['booking_mode'], ['hourly', 'flexible', 'quantity'], true)) {
            throw new ValidationException('Time slots apply to hourly, flexible and quantity resources only.', ['resource_id' => 'Not a time-based resource.']);
        }
        if ($durationMinutes < 15 || $durationMinutes > 24 * 60) {
            throw new ValidationException('Duration must be between 15 minutes and 24 hours.', ['duration' => 'Invalid duration.']);
        }

        $day   = Window::parse($date, 'date')->setTime(0, 0);
        $hours = $this->hoursFor($resource, $day);
        if ($hours === false) {
            return [];
        }
        $open  = $hours === null ? $day : $day->setTime(...$this->hm($hours['open']));
        $close = $hours === null ? $day->modify('+1 day') : $day->setTime(...$this->hm($hours['close']));
        $step  = $stepMinutes ?? (int) ($this->modules->configuration($this->context->requireTenantId(), 'resources')['slot_step_minutes'] ?? 30);
        $step  = max(5, $step);

        $pad         = (int) $resource['buffer_before'] + (int) $resource['buffer_after'];
        $occupancies = $this->occupancies(
            [$resource],
            $open->modify("-{$pad} minutes")->format(Window::FORMAT),
            $close->modify("+{$pad} minutes")->format(Window::FORMAT),
        );

        $slots = [];
        for ($t = $open; $t->modify("+{$durationMinutes} minutes") <= $close; $t = $t->modify("+{$step} minutes")) {
            $window = Window::forResource($resource, $t->format(Window::FORMAT), $t->modify("+{$durationMinutes} minutes")->format(Window::FORMAT));
            $result = $this->evaluate($resource, $window, $quantity, $occupancies, []);
            if ($result->isAvailable()) {
                $slots[] = ['start' => $window->startString(), 'end' => $window->endString(), 'remaining' => $result->capacity - $result->peakLoad];
            }
        }

        return $slots;
    }

    /**
     * Resource calendar feed: resources (filtered, branch-scoped) and their
     * closures + occupancies within [from, to].
     */
    public function calendar(string $from, string $to, array $filters = []): array
    {
        $start = Window::parse($from, 'from')->setTime(0, 0);
        $end   = Window::parse($to, 'to')->setTime(0, 0)->modify('+1 day');
        if ($end <= $start || $start->diff($end)->days > 62) {
            throw new ValidationException('The calendar range must be between 1 and 62 days.', ['to' => 'Invalid range.']);
        }

        $model = (new ResourceModel())->whereIn('status', ['active', 'maintenance']);
        foreach (['branch_id', 'resource_type_id', 'booking_mode'] as $filter) {
            if (! empty($filters[$filter])) {
                $model->where($filter, $filters[$filter]);
            }
        }
        if (! empty($filters['resource_ids'])) {
            $model->whereIn('id', $filters['resource_ids']);
        }
        $resources = $model->orderBy('sort_order')->orderBy('name')->findAll(200);

        $events = array_map(
            static fn (Occupancy $o) => $o->toArray(),
            $this->occupancies($resources, $start->format(Window::FORMAT), $end->format(Window::FORMAT)),
        );
        usort($events, static fn ($a, $b) => strcmp($a['start'], $b['start']));

        return [
            'from'      => $start->format('Y-m-d'),
            'to'        => $end->modify('-1 day')->format('Y-m-d'),
            'resources' => array_map(static fn ($r) => [
                'id' => $r['id'], 'name' => $r['name'], 'code' => $r['code'], 'branch_id' => $r['branch_id'],
                'resource_type_id' => $r['resource_type_id'], 'booking_mode' => $r['booking_mode'],
                'status' => $r['status'], 'quantity' => (int) $r['quantity'], 'operating_hours' => $r['operating_hours'],
            ], $resources),
            'events'    => $events,
        ];
    }

    /**
     * Serialises concurrent writers for the given resources. Bookings call
     * this, re-check availability inside the callback, then insert — so two
     * requests can never both take the last slot. MySQL: SELECT … FOR UPDATE
     * row locks; SQLite: the write transaction itself is exclusive.
     *
     * @template T
     * @param list<string> $resourceIds
     * @param callable(): T $callback
     * @return T
     */
    public function withLock(array $resourceIds, callable $callback): mixed
    {
        return \App\Core\Support\Transaction::run(function () use ($resourceIds, $callback): mixed {
            $db = db_connect();
            if ($db->DBDriver === 'MySQLi' && $resourceIds !== []) {
                $ids = array_values(array_unique($resourceIds));
                sort($ids); // consistent lock order avoids deadlocks
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $db->query(
                    "SELECT id FROM resources WHERE tenant_id = ? AND id IN ({$placeholders}) FOR UPDATE",
                    [$this->context->requireTenantId(), ...$ids],
                );
            }

            return $callback();
        });
    }

    // ---------------------------------------------------------------------

    private function evaluate(array $resource, Window $window, int $quantity, array $occupancies, array $options): AvailabilityResult
    {
        $capacity = max(1, (int) $resource['quantity']);
        $result   = new AvailabilityResult($resource, $window, $quantity, $capacity);

        if ($quantity < 1) {
            $result->fail('INVALID_QUANTITY', 'Quantity must be at least 1.');
        }
        if ($quantity > $capacity) {
            $result->fail('QUANTITY_EXCEEDS_CAPACITY', "Only {$capacity} unit(s) of this resource exist.");
        }

        if ($resource['status'] === 'inactive') {
            $result->fail('RESOURCE_INACTIVE', 'This resource is not available for booking.');
        } elseif ($resource['status'] === 'maintenance') {
            $result->fail('RESOURCE_UNDER_MAINTENANCE', 'This resource is under maintenance.');
        }

        // Nightly stays are sold by property date: a same-day arrival after the
        // standard check-in time (a walk-in) is still bookable.
        $past = $resource['booking_mode'] === 'nightly'
            ? $window->start->format('Y-m-d') < $this->now()->format('Y-m-d')
            : $window->start < $this->now();
        if (! ($options['allow_past'] ?? false) && $past) {
            $result->fail('IN_PAST', 'The requested time is in the past.');
        }

        $this->checkDuration($resource, $window, $result);
        $this->checkOperatingHours($resource, $window, $result);

        // Peak concurrent load inside the buffered window.
        [$from, $to] = $this->paddedBounds($resource, $window);
        $overlapping = [];
        foreach ($occupancies as $occ) {
            if ($occ->resourceId !== $resource['id']) {
                continue;
            }
            [$os, $oe] = $this->occupancyBounds($resource, $occ);
            if ($os < $to && $from < $oe) {
                $overlapping[] = [$os, $oe, $occ];
            }
        }
        $result->peakLoad = $this->peakLoad($overlapping, $capacity);

        if ($quantity <= $capacity && $result->peakLoad + $quantity > $capacity) {
            $closed = array_filter($overlapping, static fn ($o) => $o[2]->source === 'closure');
            $result->fail(
                $closed !== [] && count($closed) === count($overlapping) ? 'CLOSED' : 'UNAVAILABLE',
                $closed !== [] ? 'The resource is closed or blocked during this period.' : 'The resource is already booked during this period.',
            );
            foreach ($overlapping as [, , $occ]) {
                $result->conflict($occ);
            }
        }

        return $result;
    }

    private function checkDuration(array $resource, Window $window, AvailabilityResult $result): void
    {
        $min = $resource['minimum_duration'] !== null ? (int) $resource['minimum_duration'] : null;
        $max = $resource['maximum_duration'] !== null ? (int) $resource['maximum_duration'] : null;
        $label = match ($window->unit) {
            'minute' => 'minutes',
            'day'    => 'day(s)',
            'night'  => 'night(s)',
        };

        if ($min !== null && $min > 0 && $window->units < $min) {
            $result->fail('BELOW_MINIMUM_DURATION', "Minimum booking is {$min} {$label}.");
        }
        if ($max !== null && $max > 0 && $window->units > $max) {
            $result->fail('ABOVE_MAXIMUM_DURATION', "Maximum booking is {$max} {$label}.");
        }
    }

    /**
     * Time-based bookings must fall inside each day's opening hours; day-based
     * bookings may not include closed days. Nightly stays ignore opening hours.
     */
    private function checkOperatingHours(array $resource, Window $window, AvailabilityResult $result): void
    {
        if (empty($resource['operating_hours']) || $resource['booking_mode'] === 'nightly') {
            return;
        }

        $timeBased = in_array($resource['booking_mode'], ['hourly', 'flexible', 'quantity'], true);
        for ($day = $window->start->setTime(0, 0); $day < $window->end; $day = $day->modify('+1 day')) {
            $hours = $this->hoursFor($resource, $day);
            if ($hours === false) {
                $result->fail('CLOSED_DAY', 'The resource is closed on ' . $day->format('l, j M Y') . '.');

                return;
            }
            if (! $timeBased || $hours === null) {
                continue;
            }
            $open     = $day->setTime(...$this->hm($hours['open']));
            $close    = $day->setTime(...$this->hm($hours['close']));
            $segStart = max($window->start, $day);
            $segEnd   = min($window->end, $day->modify('+1 day'));
            if ($segStart < $open || $segEnd > $close) {
                $result->fail('OUTSIDE_OPERATING_HOURS', sprintf('Open %s–%s on %s.', $hours['open'], $hours['close'], $day->format('l')));

                return;
            }
        }
    }

    /**
     * false = closed that day, null = open all day, array = {open, close}.
     */
    private function hoursFor(array $resource, DateTimeImmutable $day): array|false|null
    {
        $hours = $resource['operating_hours'] ?? null;
        if (empty($hours)) {
            return null;
        }
        $key = self::WEEKDAYS[(int) $day->format('N')];
        if (! array_key_exists($key, $hours)) {
            return null;
        }

        return empty($hours[$key]) ? false : $hours[$key];
    }

    /** @param list<array{DateTimeImmutable, DateTimeImmutable, Occupancy}> $intervals */
    private function peakLoad(array $intervals, int $capacity): int
    {
        $points = [];
        foreach ($intervals as [$s, $e, $occ]) {
            $load     = $occ->quantity <= 0 ? $capacity : $occ->quantity;
            $points[] = [$s->getTimestamp(), $load];
            $points[] = [$e->getTimestamp(), -$load];
        }
        // Ends before starts at the same instant (back-to-back is not overlap).
        usort($points, static fn ($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

        $current = $peak = 0;
        foreach ($points as [, $delta]) {
            $current += $delta;
            $peak = max($peak, $current);
        }

        return min($peak, $capacity);
    }

    /** Request window widened by set-up (before) and clean-up (after) buffers. */
    private function paddedBounds(array $resource, Window $window): array
    {
        return [
            $window->start->modify('-' . (int) $resource['buffer_before'] . ' minutes'),
            $window->end->modify('+' . (int) $resource['buffer_after'] . ' minutes'),
        ];
    }

    /**
     * Range to load occupancies for: an existing booking conflicts when its
     * own buffered span touches our buffered span, so look both buffers further.
     */
    private function fetchBounds(array $resource, Window $window): array
    {
        $pad = (int) $resource['buffer_before'] + (int) $resource['buffer_after'];

        return [$window->start->modify("-{$pad} minutes"), $window->end->modify("+{$pad} minutes")];
    }

    private function occupancyBounds(array $resource, Occupancy $occ): array
    {
        $s = Window::parse(substr($occ->start, 0, 19), 'start');
        $e = Window::parse(substr($occ->end, 0, 19), 'end');
        if ($occ->buffered) {
            $s = $s->modify('-' . (int) $resource['buffer_before'] . ' minutes');
            $e = $e->modify('+' . (int) $resource['buffer_after'] . ' minutes');
        }

        return [$s, $e];
    }

    /**
     * Closures + occupancies contributed by enabled modules.
     *
     * @param list<array> $resources
     * @return list<Occupancy>
     */
    private function occupancies(array $resources, DateTimeImmutable|string $from, DateTimeImmutable|string $to, ?string $ignoreReference = null): array
    {
        if ($resources === []) {
            return [];
        }
        $from = $from instanceof DateTimeImmutable ? $from->format(Window::FORMAT) : $from;
        $to   = $to instanceof DateTimeImmutable ? $to->format(Window::FORMAT) : $to;

        $out = $this->closureOccupancies($resources, $from, $to);
        $ids = array_column($resources, 'id');

        foreach ($this->modules->extensions(self::EXTENSION_POINT) as $provider) {
            if ($provider instanceof OccupancyProvider) {
                array_push($out, ...$provider->occupancies($ids, $from, $to, $ignoreReference));
            }
        }

        return $out;
    }

    /** @return list<Occupancy> */
    private function closureOccupancies(array $resources, string $from, string $to): array
    {
        $byId      = array_column($resources, null, 'id');
        $branchIds = array_values(array_unique(array_column($resources, 'branch_id')));

        $rows = (new ClosureModel())
            ->where('starts_at <', $to)->where('ends_at >', $from)
            ->groupStart()
                ->whereIn('resource_id', array_keys($byId))
                ->orGroupStart()->where('resource_id', null)->whereIn('branch_id', $branchIds)->groupEnd()
                ->orGroupStart()->where('resource_id', null)->where('branch_id', null)->groupEnd()
            ->groupEnd()
            ->findAll();

        $out = [];
        foreach ($rows as $row) {
            $targets = $row['resource_id'] !== null
                ? [$row['resource_id']]
                : array_keys(array_filter($byId, static fn ($r) => $row['branch_id'] === null || $r['branch_id'] === $row['branch_id']));

            foreach ($targets as $resourceId) {
                $out[] = new Occupancy(
                    $resourceId,
                    $row['starts_at'],
                    $row['ends_at'],
                    $row['quantity'] !== null ? (int) $row['quantity'] : 0, // 0 = whole resource
                    'closure',
                    $row['id'],
                    $row['title'],
                    $row['type'],
                    false,
                );
            }
        }

        return $out;
    }

    private function resource(string $id): array
    {
        return (new ResourceModel())->find($id) ?? throw new NotFoundException('Resource not found.');
    }

    private function now(): DateTimeImmutable
    {
        $tz = $this->context->tenant()['timezone'] ?? 'Africa/Maseru';

        // Wall-clock "now" in the organisation's timezone, without tz info (matches stored values).
        return new DateTimeImmutable((new DateTimeImmutable('now', new DateTimeZone($tz)))->format(Window::FORMAT));
    }

    /** @return array{int,int} */
    private function hm(string $value): array
    {
        [$h, $m] = array_map('intval', explode(':', $value));

        return [$h, $m];
    }
}
