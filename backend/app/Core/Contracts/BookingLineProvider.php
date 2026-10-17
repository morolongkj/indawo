<?php

namespace App\Core\Contracts;

/**
 * Extension point 'finance.booking_lines': modules that add chargeable
 * records to a booking (stay extras, catering orders, ...) contribute their
 * own commercial lines so invoices and quotations are built from the
 * source records instead of being re-typed.
 */
interface BookingLineProvider
{
    /**
     * @return list<array{item_type:string, reference_type?:string, reference_id?:string, description:string, detail?:string, quantity:float|int, unit?:string, unit_price:float, discount?:float, metadata?:array}>
     */
    public function linesForBooking(array $booking): array;
}
