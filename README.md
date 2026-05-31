# rimevent_booking

A PHP MVC-style Event and Hall Booking Management System with multi-role workflow (Admin, Student, Faculty, Staff, Guard, Accountant, Other agency).

## Features

- Role-based access control for Admin, Student, Faculty, Staff, Guard, Accountant, and Other agency users.
- Hall management (list, create, update, active/inactive).
- Booking workflow with staged approval: Guard -> Accountant -> Admin.
- Payment submission and accountant verification.
- Receipt generation for approved + verified bookings.
- Transaction reporting for admins and accountants.
- Admin dashboard summary (booking status, halls, pending payment checks, revenue).

## Project Structure

- `/public/index.php` Front controller and route map.
- `/app/controllers` HTTP layer for feature endpoints.
- `/app/models` Data access and database operations.
- `/app/services` Authorization and booking workflow logic.
- `/app/core` Router, base controller, and PDO MySQL connection.
- `/database/schema.sql` MySQL schema.

## Setup

1. Create MySQL database/tables:
   - Import `/database/schema.sql`.
2. Configure database credentials with environment variables:
   - `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_CHARSET`
3. Serve the app from `/public`:
   ```bash
   php -S 127.0.0.1:8080 -t public
   ```

## Authentication Model

This starter uses header-driven role simulation for API usage:

- `X-User-Id`: numeric user id
- `X-User-Role`: one of `admin|student|faculty|staff|guard|accountant|other_agency`

## Key Endpoints

- `POST /users/register`
- `GET /halls`
- `POST /halls` (admin)
- `PUT /halls/{id}` (admin)
- `POST /bookings`
- `GET /bookings` (admin/guard/accountant)
- `POST /bookings/{id}/approve` (stage role only)
- `POST /bookings/{id}/reject` (stage role only)
- `POST /payments`
- `POST /bookings/{bookingId}/payments/verify` (accountant)
- `POST /bookings/{bookingId}/receipt` (accountant/admin)
- `GET /reports/transactions` (admin/accountant)
- `GET /dashboard/admin` (admin)
