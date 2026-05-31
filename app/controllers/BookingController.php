<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\BookingModel;
use App\Services\AuthService;
use App\Services\BookingWorkflowService;

final class BookingController extends Controller
{
    public function index(): void
    {
        if (!AuthService::authorize(['admin', 'guard', 'accountant'])) {
            $this->json(['message' => 'Unauthorized'], 403);
            return;
        }

        $model = new BookingModel();
        $this->json(['bookings' => $model->all()]);
    }

    public function create(): void
    {
        if (!AuthService::authorize(['student', 'faculty', 'staff', 'other_agency', 'admin'])) {
            $this->json(['message' => 'Unauthorized'], 403);
            return;
        }

        $actor = AuthService::actor();
        $payload = $this->requestBody();

        if (!isset($payload['hall_id'], $payload['event_name'], $payload['event_date'], $payload['attendee_count'], $payload['purpose'])) {
            $this->json(['message' => 'Invalid booking payload.'], 422);
            return;
        }

        $model = new BookingModel();
        $bookingId = $model->create([
            'hall_id' => (int) $payload['hall_id'],
            'requested_by' => $actor['id'],
            'event_name' => trim((string) $payload['event_name']),
            'event_date' => (string) $payload['event_date'],
            'attendee_count' => (int) $payload['attendee_count'],
            'purpose' => trim((string) $payload['purpose']),
        ]);

        $this->json(['message' => 'Booking requested', 'booking_id' => $bookingId], 201);
    }

    public function approve(array $params): void
    {
        $actor = AuthService::actor();

        if (!AuthService::authorize(['guard', 'accountant', 'admin'])) {
            $this->json(['message' => 'Unauthorized'], 403);
            return;
        }

        $model = new BookingModel();
        $booking = $model->find((int) $params['id']);

        if ($booking === null) {
            $this->json(['message' => 'Booking not found'], 404);
            return;
        }

        if (BookingWorkflowService::isTerminal((string) $booking['approval_stage'])) {
            $this->json(['message' => 'Booking workflow already completed.'], 409);
            return;
        }

        if (!BookingWorkflowService::canApprove((string) $booking['approval_stage'], (string) $actor['role'])) {
            $this->json(['message' => 'Current user cannot approve at this stage.'], 403);
            return;
        }

        $nextStage = BookingWorkflowService::nextStage((string) $booking['approval_stage']);
        $status = $nextStage === 'approved' ? 'approved' : 'pending';

        $remarks = (string) ($this->requestBody()['remarks'] ?? '');
        $model->addApprovalLog((int) $booking['id'], $actor['id'], $actor['role'], 'approved', $remarks !== '' ? $remarks : null);
        $model->updateStage((int) $booking['id'], $nextStage, $status);

        $this->json([
            'message' => 'Booking approval updated',
            'booking_id' => (int) $booking['id'],
            'approval_stage' => $nextStage,
            'status' => $status,
        ]);
    }

    public function reject(array $params): void
    {
        $actor = AuthService::actor();

        if (!AuthService::authorize(['guard', 'accountant', 'admin'])) {
            $this->json(['message' => 'Unauthorized'], 403);
            return;
        }

        $model = new BookingModel();
        $booking = $model->find((int) $params['id']);

        if ($booking === null) {
            $this->json(['message' => 'Booking not found'], 404);
            return;
        }

        if (BookingWorkflowService::isTerminal((string) $booking['approval_stage'])) {
            $this->json(['message' => 'Booking workflow already completed.'], 409);
            return;
        }

        if (!BookingWorkflowService::canApprove((string) $booking['approval_stage'], (string) $actor['role'])) {
            $this->json(['message' => 'Current user cannot reject at this stage.'], 403);
            return;
        }

        $remarks = (string) ($this->requestBody()['remarks'] ?? '');
        $model->addApprovalLog((int) $booking['id'], $actor['id'], $actor['role'], 'rejected', $remarks !== '' ? $remarks : null);
        $model->updateStage((int) $booking['id'], 'rejected', 'rejected');

        $this->json(['message' => 'Booking rejected', 'booking_id' => (int) $booking['id']]);
    }
}
