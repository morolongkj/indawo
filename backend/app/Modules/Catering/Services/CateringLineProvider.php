<?php

namespace App\Modules\Catering\Services;

use App\Core\Contracts\BookingLineProvider;
use App\Modules\Catering\Models\CateringOrderItemModel;
use App\Modules\Catering\Models\CateringOrderModel;

/** Confirmed catering linked to a booking flows into the booking's quotation/invoice. */
final class CateringLineProvider implements BookingLineProvider
{
    public function linesForBooking(array $booking): array
    {
        $orders = (new CateringOrderModel())->where('booking_id', $booking['id'])->whereIn('status', CateringOrderModel::COMMITTED)->findAll();
        $invoiced = $orders === [] ? [] : array_column(db_connect()->table('invoices')->select('source_id')->where('tenant_id', service('tenantContext')->requireTenantId())
            ->where('source_type', 'catering_order')->whereIn('source_id', array_column($orders, 'id'))->where('status !=', 'cancelled')->get()->getResultArray(), 'source_id');
        $lines = [];
        foreach ($orders as $order) {
            if (in_array($order['id'], $invoiced, true)) {
                continue; // billed separately
            }
            foreach ((new CateringOrderItemModel())->where('order_id', $order['id'])->where('status !=', 'cancelled')->orderBy('service_date')->orderBy('service_time')->findAll() as $item) {
                $lines[] = CateringOrderService::invoiceLine($item);
            }
        }

        return $lines;
    }
}
