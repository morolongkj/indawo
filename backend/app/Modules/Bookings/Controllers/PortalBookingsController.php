<?php

namespace App\Modules\Bookings\Controllers;

use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Http\ApiController;
use App\Core\Portal\PortalScope;
use App\Core\Support\Paginator;
use App\Modules\Bookings\Models\BookingItemModel;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Finance\Services\FinanceIntegration;
use CodeIgniter\HTTP\ResponseInterface;

/** Customer portal: the signed-in customer's bookings. */
final class PortalBookingsController extends ApiController
{
    private const CANCELLABLE = ['pending', 'quotation_sent', 'awaiting_payment'];

    public function index(): ResponseInterface
    {
        $model = PortalScope::apply((new BookingModel())->where('customer_id', PortalScope::customerId())->where('status !=', 'draft'), PortalScope::bookingIds());
        $page = Paginator::paginate($model, $this->listParams(), ['booking_number', 'title'], ['starts_at', 'created_at'], 'starts_at');
        $page['items'] = array_map(fn ($b) => $this->present($b, false), $page['items']);

        return $this->paginated($page);
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->present($this->own($id), true));
    }

    /**
     * Customers may cancel requests that are not yet confirmed (tenant
     * policy). Confirmed bookings must be cancelled by the organisation.
     */
    public function cancel(string $id): ResponseInterface
    {
        $booking = $this->own($id);
        $policy = service('moduleService')->configuration($this->context()->requireTenantId(), 'bookings')['customer_cancellation'] ?? 'before_confirmation';
        if ($policy === 'never' || ! in_array($booking['status'], self::CANCELLABLE, true)) {
            throw new ConflictException('Please contact the organisation to cancel this booking.', [], 'CANCELLATION_NOT_ALLOWED');
        }
        if (db_connect()->table('invoices')->where('tenant_id', $this->context()->requireTenantId())->where('booking_id', $id)->where('amount_paid >', 0)->countAllResults() > 0) {
            throw new ConflictException('A payment has been made on this booking. Please contact the organisation to cancel.', [], 'CANCELLATION_NOT_ALLOWED');
        }
        $data = $this->validated(['reason' => 'permit_empty|string|max_length[500]']);
        FinanceIntegration::bookings()->cancel($id, 'Cancelled by customer' . (! empty($data['reason']) ? ': ' . $data['reason'] : ''));

        return $this->ok($this->present($this->own($id), true), 'Your booking has been cancelled.');
    }

    private function own(string $id): array
    {
        PortalScope::assert(PortalScope::bookingIds(), $id);
        $booking = (new BookingModel())->where('customer_id', PortalScope::customerId())->find($id);
        if ($booking === null || $booking['status'] === 'draft') {
            throw new NotFoundException('Booking not found.');
        }

        return $booking;
    }

    private function present(array $booking, bool $detail): array
    {
        $out = array_intersect_key($booking, array_flip(['id', 'booking_number', 'title', 'status', 'source', 'currency', 'attendee_count', 'starts_at', 'ends_at', 'total', 'deposit_required', 'hold_expires_at', 'notes', 'created_at']));
        if ($detail) {
            $out['items'] = array_map(
                static fn ($i) => array_intersect_key($i, array_flip(['description', 'quantity', 'booking_mode', 'start_datetime', 'end_datetime', 'check_in_date', 'check_out_date', 'total'])),
                (new BookingItemModel())->where('booking_id', $booking['id'])->orderBy('start_datetime')->findAll(),
            );
            $policy = service('moduleService')->configuration($this->context()->requireTenantId(), 'bookings')['customer_cancellation'] ?? 'before_confirmation';
            $out['can_cancel'] = $policy !== 'never' && in_array($booking['status'], self::CANCELLABLE, true);
        }

        return $out;
    }
}
