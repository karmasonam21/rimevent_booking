<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\BookingModel;
use App\Models\PaymentModel;
use App\Models\ReceiptModel;
use App\Services\AuthService;

final class PaymentController extends Controller
{
    public function create(): void
    {
        if (!AuthService::authorize(['student', 'faculty', 'staff', 'other_agency', 'admin'])) {
            $this->json(['message' => 'Unauthorized'], 403);
            return;
        }

        $payload = $this->requestBody();

        if (!isset($payload['booking_id'], $payload['amount'], $payload['payment_method'], $payload['transaction_ref'])) {
            $this->json(['message' => 'Invalid payment payload.'], 422);
            return;
        }

        $paymentModel = new PaymentModel();
        $paymentId = $paymentModel->create($payload);

        $bookingModel = new BookingModel();
        $bookingModel->setPaymentStatus((int) $payload['booking_id'], 'verification_pending');

        $this->json(['message' => 'Payment submitted for verification', 'payment_id' => $paymentId], 201);
    }

    public function verify(array $params): void
    {
        if (!AuthService::authorize(['accountant'])) {
            $this->json(['message' => 'Unauthorized'], 403);
            return;
        }

        $actor = AuthService::actor();
        $bookingId = (int) $params['bookingId'];
        $paymentModel = new PaymentModel();
        $payment = $paymentModel->findByBooking($bookingId);

        if ($payment === null) {
            $this->json(['message' => 'Payment not found'], 404);
            return;
        }

        $paymentModel->verify((int) $payment['id'], $actor['id']);

        $bookingModel = new BookingModel();
        $bookingModel->setPaymentStatus($bookingId, 'verified');

        $this->json(['message' => 'Payment verified', 'payment_id' => (int) $payment['id']]);
    }

    public function generateReceipt(array $params): void
    {
        if (!AuthService::authorize(['accountant', 'admin'])) {
            $this->json(['message' => 'Unauthorized'], 403);
            return;
        }

        $bookingId = (int) $params['bookingId'];
        $bookingModel = new BookingModel();
        $booking = $bookingModel->find($bookingId);

        if ($booking === null) {
            $this->json(['message' => 'Booking not found'], 404);
            return;
        }

        if ($booking['status'] !== 'approved' || $booking['payment_status'] !== 'verified') {
            $this->json(['message' => 'Receipt can be generated only for approved and verified bookings.'], 422);
            return;
        }

        $paymentModel = new PaymentModel();
        $payment = $paymentModel->findByBooking($bookingId);

        if ($payment === null || $payment['verification_status'] !== 'verified') {
            $this->json(['message' => 'Verified payment not found for booking.'], 422);
            return;
        }

        $receiptModel = new ReceiptModel();
        $existingReceipt = $receiptModel->findByBooking($bookingId);

        if ($existingReceipt !== null) {
            $this->json(['message' => 'Receipt already generated', 'receipt' => $existingReceipt]);
            return;
        }

        $receiptId = $receiptModel->create($bookingId, (int) $payment['id'], (float) $payment['amount']);
        $receipt = $receiptModel->findByBooking($bookingId);

        $this->json([
            'message' => 'Receipt generated',
            'receipt_id' => $receiptId,
            'receipt' => $receipt,
        ], 201);
    }
}
