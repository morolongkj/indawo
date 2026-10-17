<?php

namespace App\Modules\Resources\Availability;

use App\Core\Exceptions\ValidationException;
use DateInterval;
use DateTimeImmutable;

/**
 * Expands a simple recurrence into occurrences (start/end pairs keeping the
 * time-of-day and duration of the first occurrence).
 *
 *   frequency: daily | weekly | monthly, interval >= 1
 *   by_weekday: [1..7] ISO weekdays (weekly only)
 *   count (<= MAX) or until (date, inclusive)
 */
final class RecurrenceRule
{
    public const MAX_OCCURRENCES = 366;

    public function __construct(
        public readonly string $frequency,
        public readonly int $interval = 1,
        public readonly array $byWeekday = [],
        public readonly ?int $count = null,
        public readonly ?string $until = null,
    ) {
        if (! in_array($frequency, ['daily', 'weekly', 'monthly'], true) || $interval < 1) {
            throw new ValidationException('Invalid recurrence rule.', ['recurrence' => 'Invalid frequency or interval.']);
        }
        if ($count === null && $until === null) {
            throw new ValidationException('A recurrence needs a count or an end date.', ['recurrence' => 'Set a count or an end date.']);
        }
    }

    public static function fromArray(array $rule): self
    {
        return new self(
            (string) ($rule['frequency'] ?? ''),
            (int) ($rule['interval'] ?? 1),
            array_map('intval', $rule['by_weekday'] ?? []),
            isset($rule['count']) ? (int) $rule['count'] : null,
            $rule['until'] ?? null,
        );
    }

    /**
     * @return list<array{start:string, end:string}>
     */
    public function expand(string $start, string $end): array
    {
        $first    = Window::parse($start, 'start');
        $last     = Window::parse($end, 'end');
        $duration = $last->getTimestamp() - $first->getTimestamp();
        $limit    = min($this->count ?? self::MAX_OCCURRENCES, self::MAX_OCCURRENCES);
        $until    = $this->until !== null ? Window::parse($this->until, 'until')->setTime(23, 59, 59) : null;

        $out    = [];
        $cursor = $first;
        $guard  = 0;

        while (count($out) < $limit && $guard++ < 5000) {
            if ($until !== null && $cursor > $until) {
                break;
            }

            if ($this->frequency === 'weekly' && $this->byWeekday !== []) {
                // Walk the days of the current week block.
                $weekStart = $cursor->modify('monday this week')->setTime((int) $first->format('H'), (int) $first->format('i'));
                for ($d = 0; $d < 7 && count($out) < $limit; $d++) {
                    $day = $weekStart->add(new DateInterval("P{$d}D"));
                    if ($day < $first || ! in_array((int) $day->format('N'), $this->byWeekday, true)) {
                        continue;
                    }
                    if ($until !== null && $day > $until) {
                        break 2;
                    }
                    $out[] = $this->occurrence($day, $duration);
                }
                $cursor = $weekStart->modify('+' . $this->interval . ' week');

                continue;
            }

            $out[]  = $this->occurrence($cursor, $duration);
            $cursor = match ($this->frequency) {
                'daily'   => $cursor->modify('+' . $this->interval . ' day'),
                'weekly'  => $cursor->modify('+' . $this->interval . ' week'),
                'monthly' => $cursor->modify('+' . $this->interval . ' month'),
            };
        }

        return $out;
    }

    private function occurrence(DateTimeImmutable $start, int $duration): array
    {
        return [
            'start' => $start->format(Window::FORMAT),
            'end'   => $start->modify("+{$duration} seconds")->format(Window::FORMAT),
        ];
    }
}
