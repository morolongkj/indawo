<?php

namespace App\Modules\Notifications\Services;

/**
 * Built-in notification events with default templates. Tenants override
 * subject/body per channel; variables use {{name}} and are always escaped.
 */
final class NotificationCatalog
{
    public const CHANNELS = ['in_app', 'email', 'sms', 'push', 'whatsapp'];

    /** @return array<string, array{label:string, audience:string, subject:string, body:string, variables:list<string>}> */
    public static function events(): array
    {
        $booking = ['customer_name', 'booking_reference', 'booking_title', 'start', 'end', 'amount', 'portal_link', 'organisation_name'];

        return [
            'booking.received' => ['label' => 'Booking request received', 'audience' => 'customer', 'variables' => $booking,
                'subject' => 'We received your booking {{booking_reference}}',
                'body' => "Hello {{customer_name}},\n\nThank you for your booking request \"{{booking_title}}\" ({{booking_reference}}) from {{start}} to {{end}}. We will be in touch shortly.\n\nView your booking: {{portal_link}}"],
            'booking.new_request' => ['label' => 'New public booking (staff)', 'audience' => 'staff', 'variables' => $booking,
                'subject' => 'New booking request {{booking_reference}}',
                'body' => '{{customer_name}} requested "{{booking_title}}" from {{start}} to {{end}}.'],
            'booking.approved' => ['label' => 'Booking approved', 'audience' => 'customer', 'variables' => $booking,
                'subject' => 'Your booking {{booking_reference}} has been approved',
                'body' => "Hello {{customer_name}},\n\nYour booking {{booking_reference}} has been approved and is awaiting payment of the deposit.\n\nView and pay: {{portal_link}}"],
            'booking.confirmed' => ['label' => 'Booking confirmed', 'audience' => 'customer', 'variables' => $booking,
                'subject' => 'Booking {{booking_reference}} confirmed',
                'body' => "Hello {{customer_name}},\n\nYour booking \"{{booking_title}}\" ({{booking_reference}}) is confirmed for {{start}} to {{end}}.\n\nView your booking: {{portal_link}}"],
            'booking.cancelled' => ['label' => 'Booking cancelled', 'audience' => 'customer', 'variables' => $booking,
                'subject' => 'Booking {{booking_reference}} cancelled',
                'body' => "Hello {{customer_name}},\n\nYour booking {{booking_reference}} has been cancelled. Please contact us if you have any questions."],
            'quotation.sent' => ['label' => 'Quotation sent', 'audience' => 'customer', 'variables' => ['customer_name', 'quotation_number', 'amount', 'valid_until', 'portal_link', 'organisation_name'],
                'subject' => 'Quotation {{quotation_number}} from {{organisation_name}}',
                'body' => "Hello {{customer_name}},\n\nPlease find quotation {{quotation_number}} for {{amount}}, valid until {{valid_until}}.\n\nReview and accept online: {{portal_link}}"],
            'quotation.accepted' => ['label' => 'Quotation accepted (staff)', 'audience' => 'staff', 'variables' => ['customer_name', 'quotation_number', 'amount'],
                'subject' => 'Quotation {{quotation_number}} accepted',
                'body' => '{{customer_name}} accepted quotation {{quotation_number}} ({{amount}}).'],
            'payment.received' => ['label' => 'Payment received', 'audience' => 'customer', 'variables' => ['customer_name', 'amount', 'invoice_number', 'receipt_number', 'balance', 'portal_link'],
                'subject' => 'Payment received — receipt {{receipt_number}}',
                'body' => "Hello {{customer_name}},\n\nWe received your payment of {{amount}} for invoice {{invoice_number}}. Remaining balance: {{balance}}.\n\nDownload your receipt: {{portal_link}}"],
            'payment.proof_uploaded' => ['label' => 'Proof of payment to review (staff)', 'audience' => 'staff', 'variables' => ['customer_name', 'amount', 'payment_number'],
                'subject' => 'Proof of payment to review: {{payment_number}}',
                'body' => '{{customer_name}} uploaded proof of payment for {{amount}} ({{payment_number}}).'],
            'payment.rejected' => ['label' => 'Payment rejected', 'audience' => 'customer', 'variables' => ['customer_name', 'amount', 'payment_number', 'reason', 'portal_link'],
                'subject' => 'We could not confirm your payment {{payment_number}}',
                'body' => "Hello {{customer_name}},\n\nWe could not confirm your payment of {{amount}}: {{reason}}.\n\nPlease upload a new proof of payment: {{portal_link}}"],
            'invoice.balance_due' => ['label' => 'Balance due / overdue', 'audience' => 'customer', 'variables' => ['customer_name', 'invoice_number', 'balance', 'due_date', 'portal_link'],
                'subject' => 'Invoice {{invoice_number}} is overdue',
                'body' => "Hello {{customer_name}},\n\nInvoice {{invoice_number}} has an outstanding balance of {{balance}} (due {{due_date}}).\n\nPay online: {{portal_link}}"],
            'stay.checkin_reminder' => ['label' => 'Check-in reminder', 'audience' => 'customer', 'variables' => ['customer_name', 'booking_reference', 'check_in', 'check_out', 'organisation_name'],
                'subject' => 'See you tomorrow — check-in {{check_in}}',
                'body' => "Hello {{customer_name}},\n\nWe look forward to welcoming you on {{check_in}} (check-out {{check_out}}). Booking reference: {{booking_reference}}."],
            'stay.checkout_reminder' => ['label' => 'Check-out reminder', 'audience' => 'customer', 'variables' => ['customer_name', 'booking_reference', 'check_out'],
                'subject' => 'Check-out today',
                'body' => "Hello {{customer_name}},\n\nA reminder that check-out is today, {{check_out}}. We hope you enjoyed your stay."],
            'ticket.issued' => ['label' => 'Tickets issued', 'audience' => 'customer', 'variables' => ['customer_name', 'event_name', 'event_date', 'quantity', 'portal_link'],
                'subject' => 'Your tickets for {{event_name}}',
                'body' => "Hello {{customer_name}},\n\nYour {{quantity}} ticket(s) for {{event_name}} on {{event_date}} are ready.\n\nDownload your tickets: {{portal_link}}"],
            'event.reminder' => ['label' => 'Event reminder', 'audience' => 'customer', 'variables' => ['customer_name', 'event_name', 'event_date', 'venue'],
                'subject' => 'Reminder: {{event_name}} is tomorrow',
                'body' => "Hello {{customer_name}},\n\n{{event_name}} starts on {{event_date}} at {{venue}}. Please bring your ticket QR code."],
            'housekeeping.task_assigned' => ['label' => 'Housekeeping task assigned', 'audience' => 'staff', 'variables' => ['task_type', 'room', 'priority'],
                'subject' => 'Room {{room}}: {{task_type}}', 'body' => 'You have been assigned {{task_type}} for room {{room}} ({{priority}} priority).'],
            'operations.task_assigned' => ['label' => 'Operational task assigned', 'audience' => 'staff', 'variables' => ['task_title', 'due_at', 'priority'],
                'subject' => 'New task: {{task_title}}', 'body' => 'You have been assigned "{{task_title}}" ({{priority}} priority), due {{due_at}}.'],
        ];
    }

    /** Fills {{variables}}; the template is escaped first, then each value, so neither can inject markup. */
    public static function render(string $template, array $variables): string
    {
        $escaped = esc($template);

        return (string) preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', static fn ($m) => array_key_exists($m[1], $variables) ? esc((string) $variables[$m[1]]) : '', $escaped);
    }
}
