<?php

namespace App\Modules\Finance\Services;

use App\Core\Exceptions\ConflictException;
use App\Core\Support\DocumentNumberService;
use App\Core\Support\Money;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Finance\Models\InvoiceModel;
use App\Modules\Resources\Services\AvailabilityService;
use App\Modules\Resources\Services\PricingService;
use CodeIgniter\Events\Events;

/**
 * Wiring between Finance and the booking engine. Finance consumes bookings;
 * bookings never depend on Finance. Every hook is a no-op when the module
 * on the other side is disabled for the tenant.
 */
final class FinanceIntegration
{
    public static function quotations(): QuotationService
    {
        $context = service('tenantContext');

        return new QuotationService($context, service('audit'), new DocumentNumberService($context), new BookingLineService());
    }

    public static function invoices(): InvoiceService
    {
        $context = service('tenantContext');

        return new InvoiceService($context, service('audit'), new DocumentNumberService($context), new BookingLineService());
    }

    public static function creditNotes(): CreditNoteService
    {
        $context = service('tenantContext');

        return new CreditNoteService($context, service('audit'), new DocumentNumberService($context), self::invoices());
    }

    public static function bookings(): BookingService
    {
        $context = service('tenantContext');

        return new BookingService($context, new AvailabilityService($context, service('moduleService')), new PricingService($context), service('audit'));
    }

    private static function enabled(string $module): bool
    {
        $context = service('tenantContext');

        return $context->hasTenant() && service('moduleService')->isEnabled($module, $context->tenantId());
    }

    /** An accepted quotation moves its booking to payment, or confirms it when no deposit is due. */
    public static function afterQuotationAccepted(string $bookingId): void
    {
        $booking = (new BookingModel())->find($bookingId);
        if ($booking === null || ! in_array($booking['status'], ['pending', 'quotation_sent'], true)) {
            return;
        }
        $invoice = (new InvoiceModel())->where('booking_id', $bookingId)->whereNotIn('status', ['draft', 'cancelled'])->first();
        $depositDue = $invoice !== null && Money::cents($invoice['deposit_amount']) > 0;
        if ($depositDue) {
            self::bookings()->commercialTransition($bookingId, 'awaiting_payment', 'Quotation accepted; awaiting deposit');

            return;
        }
        self::tryConfirm($bookingId, 'Quotation accepted');
    }

    /** Payments changed an invoice: confirm the booking once its deposit (or full amount) is covered. */
    public static function afterSettlement(array $invoice, string $previousStatus): void
    {
        Events::trigger('invoice.settlementChanged', ['invoice_id' => $invoice['id'], 'from' => $previousStatus, 'to' => $invoice['status']]);

        if ($invoice['booking_id'] === null || ! self::enabled('bookings') || ! FinanceSettings::current()->get('confirm_booking_on_deposit')) {
            return;
        }
        $booking = (new BookingModel())->find($invoice['booking_id']);
        if ($booking === null || ! in_array($booking['status'], ['pending', 'quotation_sent', 'awaiting_payment'], true)) {
            return;
        }
        $policy = service('moduleService')->configuration(service('tenantContext')->requireTenantId(), 'bookings')['public_policy'] ?? null;
        $required = $policy === 'full_payment_required' ? Money::cents($invoice['total']) : Money::cents($invoice['deposit_amount']);
        $netPaid = Money::cents($invoice['amount_paid']) - Money::cents($invoice['amount_refunded']);
        if ($netPaid > 0 && ($required === 0 ? $booking['status'] === 'awaiting_payment' : $netPaid >= $required)) {
            self::tryConfirm($booking['id'], 'Deposit received on ' . $invoice['invoice_number']);
        }
    }

    /** Listener: optional automatic invoice when a booking is confirmed. */
    public static function onBookingStatusChanged(array $event): void
    {
        if (($event['to'] ?? null) !== 'confirmed' || ! self::enabled('finance') || ! service('featureService')->isEnabled('automatic_invoices')) {
            return;
        }
        self::invoices()->generateForBooking($event['booking_id']);
    }

    private static function tryConfirm(string $bookingId, string $reason): void
    {
        try {
            self::bookings()->confirm($bookingId);
        } catch (ConflictException $e) {
            // The hold lapsed and the inventory was taken: keep the money,
            // leave the booking for staff to resolve rather than failing the payment.
            log_message('warning', 'Booking {id} could not be auto-confirmed ({reason}): {message}', ['id' => $bookingId, 'reason' => $reason, 'message' => $e->getMessage()]);
            service('audit')->log('booking.auto_confirm_failed', 'booking', $bookingId, null, ['reason' => $reason, 'error' => $e->getErrorCode()]);
        }
    }
}
