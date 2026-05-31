<?php
declare(strict_types=1);

const BOOKING_STATUS_PENDING = [
    'pending',
    'pending_confirmation',
    'pending confirmation',
    'awaiting_approval',
    'awaiting approval',
    'pending_payment',
    'pending_admin_approval',
    'awaiting_accountant_verification',
    'cancellation_requested',
    'refund_processing',
];

const BOOKING_STATUS_APPROVED = [
    'approved',
    'confirmed',
    'booking confirmed',
    'completed',
    'finished',
    'paid',
    'payment_confirmed',
];

const BOOKING_STATUS_CLOSED = [
    'cancelled',
    'canceled',
    'booking_cancelled',
    'booking cancelled',
    'rejected',
    'refunded',
];

const BOOKING_STATUS_CANCELLED_REJECTED = [
    'cancelled',
    'canceled',
    'booking_cancelled',
    'booking cancelled',
    'rejected',
];

const PAYMENT_STATUS_APPROVED = [
    'payment successful',
    'payment approved',
    'payment verified by accountant',
    'paid',
    'completed',
    'confirmed',
    'payment_confirmed',
    'payment confirmed',
    'approved',
    'fully paid',
];

const PAYMENT_STATUS_PENDING = [
    'payment pending',
    'pending payment',
    'pending',
    'payment sent',
    'payment submitted',
    'partially paid',
    'balance payment submitted',
    'refund processing',
];

const PAYMENT_STATUS_CLOSED = [
    'refunded',
    'cancelled',
    'canceled',
];

const BOOKING_FLOW_PENDING_ADMIN_REVIEW = [
    'pending',
    'pending confirmation',
    'pending_confirmation',
    'awaiting approval',
    'awaiting_approval',
    'pending admin review',
    'pending_admin_review',
    'pending admin approval',
    'pending_admin_approval',
];

const BOOKING_FLOW_PAYMENT_PENDING = [
    'payment pending',
    'payment_pending',
    'pending payment',
    'pending_payment',
    'payment requested',
    'payment_requested',
    'payment submitted',
    'payment_submitted',
    'awaiting accountant verification',
    'awaiting_accountant_verification',
];

const BOOKING_FLOW_ADMIN_APPROVAL = [
    'admin booking approval',
    'admin_booking_approval',
    'payment confirmed',
    'payment_confirmed',
    'paid',
];

const BOOKING_FLOW_CONFIRMED = [
    'booking confirmed',
    'booking_confirmed',
    'approved',
    'confirmed',
];

const BOOKING_FLOW_REJECTED = [
    'rejected',
];

const BOOKING_FLOW_CANCELLED = [
    'cancelled',
    'canceled',
    'booking_cancelled',
    'booking cancelled',
];

const BOOKING_FLOW_CANCELLATION_REQUESTED = [
    'cancellation_requested',
    'cancellation requested',
];

const BOOKING_FLOW_REFUND_PROCESSING = [
    'refund_processing',
    'refund processing',
];

const BOOKING_ADMIN_CONFIRMATION_QUEUE_CLOSED = [
    'approved',
    'confirmed',
    'booking_confirmed',
    'completed',
    'finished',
    'paid',
    'cancelled',
    'canceled',
    'booking_cancelled',
    'rejected',
    'refunded',
    'refund_processing',
];

function status_normalize(?string $value): string
{
    return strtolower(trim((string) $value));
}

function status_normalize_key(?string $value): string
{
    return str_replace(' ', '_', status_normalize($value));
}

function booking_is_admin_confirmation_queue_status(?string $bookingStatus): bool
{
    return !in_array(status_normalize_key($bookingStatus), BOOKING_ADMIN_CONFIRMATION_QUEUE_CLOSED, true);
}

function booking_admin_confirmation_queue_sql(string $column = 'b.status'): string
{
    return "REPLACE(LOWER(TRIM(COALESCE({$column}, ''))), ' ', '_') NOT IN (" . status_sql_in(BOOKING_ADMIN_CONFIRMATION_QUEUE_CLOSED) . ")";
}

function booking_flow_key(?string $bookingStatus, ?string $paymentStatus = null): string
{
    $status = status_normalize($bookingStatus);

    if (status_in($status, BOOKING_FLOW_CONFIRMED)) {
        return 'booking_confirmed';
    }

    if (status_in($status, BOOKING_FLOW_REJECTED)) {
        return 'rejected';
    }

    if (status_in($status, BOOKING_FLOW_CANCELLED)) {
        return 'cancelled';
    }

    if (status_in($status, BOOKING_FLOW_CANCELLATION_REQUESTED)) {
        return 'cancellation_requested';
    }

    if (status_in($status, BOOKING_FLOW_REFUND_PROCESSING)) {
        return 'refund_processing';
    }

    if (status_in($status, BOOKING_FLOW_ADMIN_APPROVAL)) {
        return 'admin_booking_approval';
    }

    if (status_in($status, BOOKING_FLOW_PAYMENT_PENDING)) {
        return 'payment_pending';
    }

    if (status_in($status, BOOKING_FLOW_PENDING_ADMIN_REVIEW) || $status === '') {
        return 'pending_admin_review';
    }

    return $status;
}

function booking_flow_label(?string $bookingStatus, ?string $paymentStatus = null): string
{
    return match (booking_flow_key($bookingStatus, $paymentStatus)) {
        'pending_admin_review' => 'PENDING ADMIN REVIEW',
        'payment_pending' => 'PENDING PAYMENT',
        'admin_booking_approval' => 'ADMIN BOOKING APPROVAL',
        'booking_confirmed' => 'BOOKING CONFIRMED',
        'cancellation_requested' => 'CANCELLATION REQUESTED',
        'refund_processing' => 'REFUND PROCESSING',
        'rejected' => 'REJECTED',
        'cancelled' => 'BOOKING CANCELLED',
        default => strtoupper(str_replace(['_', '-'], ' ', trim((string) $bookingStatus))),
    };
}

function booking_flow_badge_class(?string $bookingStatus, ?string $paymentStatus = null): string
{
    return match (booking_flow_key($bookingStatus, $paymentStatus)) {
        'booking_confirmed' => 'badge-approved',
        'rejected' => 'badge-rejected',
        'admin_booking_approval' => 'badge-paid',
        'refund_processing', 'payment_pending', 'cancelled' => 'badge-pending',
        'cancellation_requested' => 'badge-pending-admin',
        default => 'badge-pending-admin',
    };
}

function status_in(?string $value, array $statuses): bool
{
    return in_array(status_normalize($value), $statuses, true);
}

function status_sql_in(array $statuses): string
{
    return implode(', ', array_map(
        static fn (string $status): string => "'" . str_replace("'", "''", $status) . "'",
        $statuses
    ));
}

function payment_status_label(?string $value): string
{
    $status = status_normalize($value);

    if (status_in($status, PAYMENT_STATUS_APPROVED)) {
        if ($status === 'payment successful') {
            return 'Payment Successful';
        }

        if ($status === 'fully paid') {
            return 'Fully Paid';
        }

        if (in_array($status, ['paid', 'completed', 'confirmed', 'payment_confirmed', 'payment confirmed', 'approved'], true)) {
            return 'Payment Successful';
        }

        return 'Payment Successful';
    }

    if ($status === 'payment submitted') {
        return 'PAYMENT UNDER VERIFICATION';
    }

    if ($status === 'payment rejected') {
        return 'Payment Rejected';
    }

    if ($status === 'refund processing') {
        return 'Refund Processing';
    }

    if ($status === 'completed') {
        return 'Completed';
    }

    if ($status === 'partially paid') {
        return 'Payment Successful';
    }

    if ($status === 'balance payment submitted') {
        return 'Payment Successful';
    }

    if ($status === 'refunded') {
        return 'Refunded';
    }

    if (status_in($status, ['cancelled', 'canceled'])) {
        return 'Cancelled';
    }

    return 'PENDING PAYMENT';
}

function payment_status_badge_class(?string $value): string
{
    $status = status_normalize($value);

    if (status_in($status, PAYMENT_STATUS_APPROVED)) {
        return 'badge-paid';
    }

    if (status_in($status, array_merge(PAYMENT_STATUS_CLOSED, ['payment rejected']))) {
        return 'badge-refunded';
    }

    return 'badge-pending';
}

function payment_actions_locked(?string $value): bool
{
    return status_in($value, array_merge(PAYMENT_STATUS_APPROVED, ['refunded', 'payment rejected']));
}
