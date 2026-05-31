<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\BookingController;
use App\Controllers\DashboardController;
use App\Controllers\HallController;
use App\Controllers\PaymentController;
use App\Controllers\ReportController;
use App\Core\Router;

require dirname(__DIR__) . '/bootstrap.php';

$router = new Router();

$authController = new AuthController();
$hallController = new HallController();
$bookingController = new BookingController();
$paymentController = new PaymentController();
$reportController = new ReportController();
$dashboardController = new DashboardController();

$router->add('POST', '/users/register', static fn () => $authController->register());

$router->add('GET', '/halls', static fn () => $hallController->index());
$router->add('POST', '/halls', static fn () => $hallController->create());
$router->add('PUT', '/halls/{id}', static fn (array $params) => $hallController->update($params));

$router->add('GET', '/bookings', static fn () => $bookingController->index());
$router->add('POST', '/bookings', static fn () => $bookingController->create());
$router->add('POST', '/bookings/{id}/approve', static fn (array $params) => $bookingController->approve($params));
$router->add('POST', '/bookings/{id}/reject', static fn (array $params) => $bookingController->reject($params));

$router->add('POST', '/payments', static fn () => $paymentController->create());
$router->add('POST', '/bookings/{bookingId}/payments/verify', static fn (array $params) => $paymentController->verify($params));
$router->add('POST', '/bookings/{bookingId}/receipt', static fn (array $params) => $paymentController->generateReceipt($params));

$router->add('GET', '/reports/transactions', static fn () => $reportController->transactions());
$router->add('GET', '/dashboard/admin', static fn () => $dashboardController->adminSummary());

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $uri ?: '/');
