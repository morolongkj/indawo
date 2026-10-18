<?php

namespace App\Modules\Bookings\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Paginator;
use App\Core\Support\Transaction;
use App\Core\Tenancy\TenantContext;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Bookings\Models\BookingSeriesModel;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Resources\Availability\RecurrenceRule;
use App\Modules\Resources\Services\AvailabilityService;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Recurring booking series. A series is a template (customer, title, items)
 * plus a recurrence rule; every occurrence becomes an ordinary booking that
 * carries series_id / series_index, so pricing, availability, finance and
 * operations treat it exactly like a one-off booking and staff can edit or
 * cancel single occurrences.
 *
 * Every item keeps its own time of day and length; occurrences shift all
 * items by whole days from the first (anchor) occurrence.
 */
final class BookingSeriesService
{
    public const MAX_OCCURRENCES = 104;

    private const FINISHED = ['completed', 'cancelled', 'no_show'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly BookingService $bookings,
        private readonly AvailabilityService $availability,
        private readonly AuditService $audit,
    ) {
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new BookingSeriesModel();
        foreach (['branch_id', 'customer_id', 'status'] as $field) {
            if (! empty($filters[$field])) {
                $model->where($field, $filters[$field]);
            }
        }
        $page = Paginator::paginate($model, $params, ['title'], ['title', 'status', 'created_at'], 'created_at');
        $page['items'] = $this->presentMany($page['items'], false);

        return $page;
    }

    public function find(string $id): array
    {
        return $this->presentMany([$this->load($id)], true)[0];
    }

    /**
     * Expands the series and checks every item of every occurrence.
     *
     * @return array{occurrence_count:int, available_count:int, occurrences:list<array>}
     */
    public function preview(array $data): array
    {
        $this->assertEnabled();
        $occurrences = $this->plan($data);
        foreach ($occurrences as &$occurrence) {
            $occurrence = $this->checkOccurrence($occurrence);
        }
        unset($occurrence);

        return [
            'occurrence_count' => count($occurrences),
            'available_count'  => count(array_filter($occurrences, static fn ($o) => $o['available'])),
            'occurrences'      => $occurrences,
        ];
    }

    /**
     * Creates the series and one booking per occurrence, all or nothing.
     * With skip_unavailable, clashing occurrences are recorded as skipped
     * instead of failing the series. With submit, each booking is submitted
     * (holding inventory) under the availability lock.
     */
    public function create(array $data): array
    {
        $preview = $this->preview($data);
        $skip = filter_var($data['skip_unavailable'] ?? false, FILTER_VALIDATE_BOOL);
        $submit = filter_var($data['submit'] ?? false, FILTER_VALIDATE_BOOL);

        $unavailable = array_values(array_filter($preview['occurrences'], static fn ($o) => ! $o['available']));
        if ($unavailable !== [] && ! $skip) {
            throw new ConflictException(
                count($unavailable) . ' occurrence(s) are not available. Adjust the schedule or skip them.',
                ['occurrences' => array_map(static fn ($o) => ['index' => $o['index'], 'start' => $o['start'], 'reasons' => $o['reasons']], $unavailable)],
                'SERIES_UNAVAILABLE',
            );
        }
        $bookable = array_values(array_filter($preview['occurrences'], static fn ($o) => $o['available']));
        if ($bookable === []) {
            throw new ConflictException('None of the occurrences are available.', [], 'SERIES_UNAVAILABLE');
        }

        $template = $this->template($data);
        $seriesId = Transaction::run(function () use ($data, $template, $bookable, $unavailable, $submit): string {
            $seriesId = (new BookingSeriesModel())->create([
                'branch_id' => $this->branchFor($template),
                'customer_id' => $template['customer_id'],
                'title' => $template['title'],
                'status' => 'active',
                'recurrence' => $this->normaliseRule($data['recurrence']),
                'template' => $template,
                'occurrence_count' => count($bookable),
                'skipped' => array_map(static fn ($o) => ['index' => $o['index'], 'start' => $o['start']], $unavailable),
                'created_by' => $this->context->userId(),
            ]);
            foreach ($bookable as $occurrence) {
                $booking = $this->bookings->create([...$template, 'items' => $occurrence['items']]);
                (new BookingModel())->update($booking['id'], ['series_id' => $seriesId, 'series_index' => $occurrence['index']]);
                if ($submit) {
                    $this->bookings->submit($booking['id']);
                }
            }

            return $seriesId;
        });
        $this->audit->log('booking_series.created', 'booking_series', $seriesId, null, [
            'title' => $template['title'], 'occurrences' => count($bookable), 'skipped' => count($unavailable), 'submitted' => $submit,
        ]);

        return $this->find($seriesId);
    }

    /**
     * Cancels every open occurrence starting on or after $from (default: now).
     * Earlier and finished occurrences are left untouched. Cancelling the
     * whole remainder closes the series.
     */
    public function cancel(string $id, string $reason, ?string $from = null): array
    {
        $series = $this->load($id);
        if ($series['status'] === 'cancelled') {
            throw new ConflictException('This series is already cancelled.', [], 'SERIES_CANCELLED');
        }
        $cutoff = $from !== null && $from !== '' ? substr($from, 0, 10) . ' 00:00:00' : $this->now();
        $targets = (new BookingModel())->where('series_id', $id)->where('starts_at >=', $cutoff)
            ->whereNotIn('status', self::FINISHED)->orderBy('series_index')->findAll();

        Transaction::run(function () use ($id, $targets, $reason, $from): void {
            foreach ($targets as $booking) {
                $this->bookings->cancel($booking['id'], $reason);
            }
            if ($from === null || $from === '') {
                (new BookingSeriesModel())->update($id, ['status' => 'cancelled', 'cancelled_at' => date('Y-m-d H:i:s')]);
            }
        });
        $this->audit->log('booking_series.cancelled', 'booking_series', $id, ['status' => $series['status']], [
            'cancelled_bookings' => count($targets), 'from' => $cutoff, 'reason' => $reason,
        ]);

        return $this->find($id);
    }

    // ---------------------------------------------------------------------

    /** @return list<array{index:int, start:string, end:string, items:list<array>}> */
    private function plan(array $data): array
    {
        $items = $data['items'] ?? null;
        if (! is_array($items) || $items === []) {
            throw new ValidationException('A booking series requires at least one item.', ['items' => 'At least one item is required.']);
        }
        if (! is_array($data['recurrence'] ?? null)) {
            throw new ValidationException('A recurrence rule is required.', ['recurrence' => 'Recurrence is required.']);
        }
        $parsed = [];
        foreach (array_values($items) as $index => $item) {
            if (! is_array($item) || empty($item['resource_id']) || empty($item['start']) || empty($item['end'])) {
                throw new ValidationException('Each booking item requires a resource, start and end.', ["items.{$index}" => 'Resource, start and end are required.']);
            }
            $parsed[] = [
                ...$item,
                '_start' => $this->parse((string) $item['start'], "items.{$index}.start"),
                '_end' => $this->parse((string) $item['end'], "items.{$index}.end"),
            ];
        }
        $anchor = min(array_column($parsed, '_start'))->setTime(0, 0);

        $rule = RecurrenceRule::fromArray($this->normaliseRule($data['recurrence']));
        $dates = $rule->expand($anchor->format('Y-m-d H:i:s'), $anchor->format('Y-m-d H:i:s'));
        if ($dates === []) {
            throw new ValidationException('The recurrence produces no occurrences.', ['recurrence' => 'No occurrences.']);
        }
        if (count($dates) > self::MAX_OCCURRENCES) {
            throw new ValidationException('A series can have at most ' . self::MAX_OCCURRENCES . ' occurrences.', ['recurrence' => 'Too many occurrences.']);
        }

        $out = [];
        foreach ($dates as $i => $date) {
            $days = (int) $anchor->diff(new DateTimeImmutable(substr($date['start'], 0, 10), new DateTimeZone('UTC')))->format('%r%a');
            $shifted = array_map(function (array $item) use ($days): array {
                $start = $item['_start']->modify("+{$days} days");
                $end = $item['_end']->modify("+{$days} days");
                unset($item['_start'], $item['_end']);

                return [...$item, 'start' => $this->format($start, (string) $item['start']), 'end' => $this->format($end, (string) $item['end'])];
            }, $parsed);
            $out[] = [
                'index' => $i + 1,
                'start' => min(array_column($shifted, 'start')),
                'end' => max(array_column($shifted, 'end')),
                'items' => $shifted,
            ];
        }

        return $out;
    }

    private function checkOccurrence(array $occurrence): array
    {
        $reasons = [];
        foreach ($occurrence['items'] as $index => $item) {
            $result = $this->availability->check((string) $item['resource_id'], $item['start'], $item['end'], max(1, (int) ($item['quantity'] ?? 1)));
            foreach ($result->toArray()['reasons'] as $reason) {
                $reasons[] = ['item_index' => $index, 'resource_id' => $item['resource_id'], ...$reason];
            }
        }

        return [...$occurrence, 'available' => $reasons === [], 'reasons' => $reasons];
    }

    private function template(array $data): array
    {
        return array_filter([
            'customer_id' => $data['customer_id'] ?? null,
            'branch_id' => $data['branch_id'] ?? null,
            'title' => isset($data['title']) ? trim((string) $data['title']) : null,
            'source' => $data['source'] ?? null,
            'attendee_count' => isset($data['attendee_count']) && $data['attendee_count'] !== '' ? (int) $data['attendee_count'] : null,
            'notes' => $data['notes'] ?? null,
            'internal_notes' => $data['internal_notes'] ?? null,
        ], static fn ($value) => $value !== null && $value !== '');
    }

    private function branchFor(array $template): string
    {
        // BookingService validates branch access; mirror its default (main branch).
        if (! empty($template['branch_id'])) {
            return $template['branch_id'];
        }
        $main = (new \App\Modules\Branches\Models\BranchModel())->where('is_main', 1)->first();

        return $main['id'] ?? throw new ValidationException('Select a branch.', ['branch_id' => 'Branch is required.']);
    }

    private function normaliseRule(array $rule): array
    {
        return array_filter([
            'frequency' => (string) ($rule['frequency'] ?? ''),
            'interval' => max(1, (int) ($rule['interval'] ?? 1)),
            'by_weekday' => array_values(array_unique(array_map('intval', (array) ($rule['by_weekday'] ?? [])))),
            'count' => isset($rule['count']) && $rule['count'] !== '' ? (int) $rule['count'] : null,
            'until' => isset($rule['until']) && $rule['until'] !== '' ? (string) $rule['until'] : null,
        ], static fn ($value) => $value !== null && $value !== []);
    }

    private function assertEnabled(): void
    {
        if (! service('featureService')->isEnabled('recurring_bookings', $this->context->requireTenantId())) {
            throw new ForbiddenException('Recurring bookings are not enabled for this organisation.', [], 'FEATURE_DISABLED');
        }
    }

    private function parse(string $value, string $field): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable(str_replace('T', ' ', trim($value)), new DateTimeZone('UTC'));
        } catch (\Throwable) {
            throw new ValidationException('Invalid date.', [$field => 'Invalid date.']);
        }
    }

    /** Keeps date-only inputs (nightly/daily items) date-only. */
    private function format(DateTimeImmutable $value, string $original): string
    {
        return strlen(trim($original)) === 10 ? $value->format('Y-m-d') : $value->format('Y-m-d H:i:s');
    }

    private function now(): string
    {
        $timezone = new DateTimeZone($this->context->tenant()['timezone'] ?? 'Africa/Maseru');

        return (new DateTimeImmutable('now', $timezone))->format('Y-m-d H:i:s');
    }

    private function load(string $id): array
    {
        return (new BookingSeriesModel())->find($id) ?? throw new NotFoundException('Booking series not found.');
    }

    private function presentMany(array $rows, bool $withBookings): array
    {
        if ($rows === []) {
            return [];
        }
        $ids = array_column($rows, 'id');
        $bookings = (new BookingModel())->whereIn('series_id', $ids)->orderBy('series_index')->findAll();
        $customers = array_column((new CustomerModel())->whereIn('id', array_values(array_unique(array_column($rows, 'customer_id'))))->findAll(), null, 'id');
        $now = $this->now();

        return array_map(static function (array $row) use ($bookings, $customers, $withBookings, $now): array {
            $own = array_values(array_filter($bookings, static fn ($b) => $b['series_id'] === $row['id']));
            $open = array_filter($own, static fn ($b) => ! in_array($b['status'], self::FINISHED, true));
            $upcoming = array_values(array_filter($open, static fn ($b) => $b['starts_at'] >= $now));
            unset($row['deleted_at'], $row['created_by']);
            $row['occurrence_count'] = (int) $row['occurrence_count'];
            $row['customer'] = isset($customers[$row['customer_id']]) ? CustomerService::present($customers[$row['customer_id']]) : null;
            $row['booking_count'] = count($own);
            $row['open_count'] = count($open);
            $row['cancelled_count'] = count(array_filter($own, static fn ($b) => $b['status'] === 'cancelled'));
            $row['first_starts_at'] = $own[0]['starts_at'] ?? null;
            $row['last_ends_at'] = $own !== [] ? max(array_column($own, 'ends_at')) : null;
            $row['next_starts_at'] = $upcoming[0]['starts_at'] ?? null;
            $row['currency'] = $own[0]['currency'] ?? null;
            $row['total'] = round(array_sum(array_map(static fn ($b) => $b['status'] === 'cancelled' ? 0 : (float) $b['total'], $own)), 2);
            if ($withBookings) {
                $row['bookings'] = array_map(static fn ($b) => [...array_intersect_key($b, array_flip([
                    'id', 'booking_number', 'title', 'status', 'starts_at', 'ends_at', 'currency', 'total',
                ])), 'series_index' => (int) $b['series_index']], $own);
            }

            return $row;
        }, $rows);
    }
}
