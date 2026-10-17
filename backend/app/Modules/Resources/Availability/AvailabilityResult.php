<?php

namespace App\Modules\Resources\Availability;

final class AvailabilityResult
{
    /** @var list<array{code:string, message:string}> */
    private array $reasons = [];

    /** @var list<array> */
    private array $conflicts = [];

    public function __construct(
        public readonly array $resource,
        public readonly Window $window,
        public readonly int $quantity,
        public int $capacity = 1,
        public int $peakLoad = 0,
    ) {
    }

    public function fail(string $code, string $message): void
    {
        $this->reasons[] = ['code' => $code, 'message' => $message];
    }

    public function conflict(Occupancy $occupancy): void
    {
        $this->conflicts[] = $occupancy->toArray();
    }

    public function isAvailable(): bool
    {
        return $this->reasons === [];
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_column($this->reasons, 'code');
    }

    public function toArray(): array
    {
        return [
            'available'   => $this->isAvailable(),
            'resource_id' => $this->resource['id'],
            'window'      => $this->window->toArray(),
            'quantity'    => $this->quantity,
            'capacity'    => $this->capacity,
            'remaining'   => max(0, $this->capacity - $this->peakLoad),
            'reasons'     => $this->reasons,
            'conflicts'   => $this->conflicts,
        ];
    }
}
