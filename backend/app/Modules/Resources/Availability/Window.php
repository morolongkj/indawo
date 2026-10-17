<?php

namespace App\Modules\Resources\Availability;

use App\Core\Exceptions\ValidationException;
use DateTimeImmutable;

/**
 * A requested period normalised for a resource's booking mode.
 *
 *   hourly / flexible / quantity : exact datetimes, units = minutes
 *   daily / multi_day            : whole days (end date inclusive), units = days
 *   nightly                      : check-in date @ check-in time → check-out date @ check-out time, units = nights
 */
final class Window
{
    public const FORMAT = 'Y-m-d H:i:s';

    private function __construct(
        public readonly DateTimeImmutable $start,
        public readonly DateTimeImmutable $end,
        public readonly int $units,
        public readonly string $unit,
    ) {
    }

    public static function forResource(array $resource, string $start, string $end): self
    {
        $s = self::parse($start, 'start');
        $e = self::parse($end, 'end');

        switch ($resource['booking_mode']) {
            case 'daily':
            case 'multi_day':
                $s    = $s->setTime(0, 0);
                $e    = $e->setTime(0, 0)->modify('+1 day'); // end date is inclusive
                $days = (int) $s->diff($e)->days;
                self::assertOrder($s, $e);

                return new self($s, $e, $days, 'day');

            case 'nightly':
                [$inH, $inM]   = self::time($resource['check_in_time'] ?? null, '14:00');
                [$outH, $outM] = self::time($resource['check_out_time'] ?? null, '10:00');
                $checkIn       = $s->setTime(0, 0);
                $checkOut      = $e->setTime(0, 0);
                $nights        = $checkIn < $checkOut ? (int) $checkIn->diff($checkOut)->days : 0;
                if ($nights < 1) {
                    throw new ValidationException('Check-out must be after check-in.', ['end' => 'Check-out must be after check-in.']);
                }

                return new self($checkIn->setTime($inH, $inM), $checkOut->setTime($outH, $outM), $nights, 'night');

            default: // hourly, flexible, quantity
                self::assertOrder($s, $e);
                $minutes = intdiv($e->getTimestamp() - $s->getTimestamp(), 60);

                return new self($s, $e, $minutes, 'minute');
        }
    }

    public static function parse(string $value, string $field): DateTimeImmutable
    {
        $value = str_replace('T', ' ', trim($value));
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $format) {
            $dt = DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($dt !== false && $dt->format($format) === $value) {
                return $dt;
            }
        }

        throw new ValidationException("Invalid {$field} date/time.", [$field => 'Use YYYY-MM-DD or YYYY-MM-DD HH:MM.']);
    }

    public function startString(): string
    {
        return $this->start->format(self::FORMAT);
    }

    public function endString(): string
    {
        return $this->end->format(self::FORMAT);
    }

    public function toArray(): array
    {
        return ['start' => $this->startString(), 'end' => $this->endString(), 'units' => $this->units, 'unit' => $this->unit];
    }

    /** @return array{int,int} */
    private static function time(?string $value, string $default): array
    {
        [$h, $m] = array_map('intval', explode(':', $value ?: $default));

        return [$h, $m];
    }

    private static function assertOrder(DateTimeImmutable $s, DateTimeImmutable $e): void
    {
        if ($e <= $s) {
            throw new ValidationException('The end must be after the start.', ['end' => 'The end must be after the start.']);
        }
    }
}
