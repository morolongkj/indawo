<?php

namespace App\Modules\Resources\Availability;

/**
 * Something that uses (some units of) a resource for a period: a booking,
 * a stay, a closure …
 */
final class Occupancy
{
    public function __construct(
        public readonly string $resourceId,
        public readonly string $start,
        public readonly string $end,
        public readonly int $quantity = 1,
        public readonly string $source = 'booking',
        public readonly ?string $reference = null,
        public readonly string $label = '',
        public readonly ?string $status = null,
        /** Whether resource buffers apply around this occupancy (bookings yes, closures no). */
        public readonly bool $buffered = true,
    ) {
    }

    public function toArray(): array
    {
        return [
            'resource_id' => $this->resourceId,
            'start'       => $this->start,
            'end'         => $this->end,
            'quantity'    => $this->quantity,
            'source'      => $this->source,
            'reference'   => $this->reference,
            'label'       => $this->label,
            'status'      => $this->status,
        ];
    }
}
