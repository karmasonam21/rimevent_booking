<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/status.php';

header('Content-Type: application/json');

require_login();

$role = (string) current_user_role();
if (!in_array($role, ['accountant', 'admin', 'admin_state_manager', 'director'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

$year = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');
if ($year < 2000 || $year > 2100) {
    $year = (int) date('Y');
}

try {
    $paymentApprovedSql = status_sql_in(PAYMENT_STATUS_APPROVED);
    $paymentClosedSql = status_sql_in(PAYMENT_STATUS_CLOSED);

    $latestPaymentsSql = "
        SELECT p1.*
        FROM payments p1
        INNER JOIN (
            SELECT booking_id, MAX(id) AS max_id
            FROM payments
            GROUP BY booking_id
        ) latest_payment ON latest_payment.booking_id = p1.booking_id AND latest_payment.max_id = p1.id
    ";

    $monthlyStmt = $pdo->prepare(
        "SELECT
            MONTH(COALESCE(p.receipt_paid_at, p.created_at)) AS month_no,
            SUM(CASE
                WHEN LOWER(TRIM(COALESCE(p.payment_status, ''))) IN ({$paymentApprovedSql})
                THEN COALESCE(NULLIF(p.amount, 0), NULLIF(p.payment_amount, 0), 0)
                ELSE 0
            END) AS revenue,
            SUM(CASE
                WHEN LOWER(TRIM(COALESCE(p.payment_status, ''))) IN ({$paymentClosedSql})
                THEN COALESCE(NULLIF(p.amount, 0), NULLIF(p.payment_amount, 0), 0)
                ELSE 0
            END) AS expenses,
            SUM(CASE
                WHEN LOWER(TRIM(COALESCE(p.payment_status, ''))) IN ({$paymentApprovedSql})
                THEN COALESCE(p.gst_amount, 0)
                ELSE 0
            END) AS tax,
            SUM(CASE
                WHEN LOWER(TRIM(COALESCE(p.payment_status, ''))) IN ({$paymentApprovedSql})
                THEN 1
                ELSE 0
            END) AS payment_count
         FROM ({$latestPaymentsSql}) p
         WHERE YEAR(COALESCE(p.receipt_paid_at, p.created_at)) = :year
           AND COALESCE(NULLIF(p.amount, 0), NULLIF(p.payment_amount, 0), 0) > 0
         GROUP BY month_no
         ORDER BY month_no"
    );
    $monthlyStmt->execute([':year' => $year]);
    $rows = $monthlyStmt->fetchAll(PDO::FETCH_ASSOC);

    $months = [];
    for ($i = 1; $i <= 12; $i++) {
        $months[$i] = [
            'month' => date('M', mktime(0, 0, 0, $i, 1)),
            'revenue' => 0.0,
            'expenses' => 0.0,
            'gross_profit' => 0.0,
            'ebit' => 0.0,
            'tax' => 0.0,
            'net_profit' => 0.0,
            'margin' => 0.0,
            'payment_count' => 0,
        ];
    }

    foreach ($rows as $row) {
        $monthNo = (int) ($row['month_no'] ?? 0);
        if ($monthNo < 1 || $monthNo > 12) {
            continue;
        }

        $revenue = (float) ($row['revenue'] ?? 0);
        $expenses = (float) ($row['expenses'] ?? 0);
        $tax = (float) ($row['tax'] ?? 0);
        $grossProfit = $revenue - $expenses;
        $netProfit = $grossProfit - $tax;

        $months[$monthNo]['revenue'] = $revenue;
        $months[$monthNo]['expenses'] = $expenses;
        $months[$monthNo]['gross_profit'] = $grossProfit;
        $months[$monthNo]['ebit'] = $grossProfit;
        $months[$monthNo]['tax'] = $tax;
        $months[$monthNo]['net_profit'] = $netProfit;
        $months[$monthNo]['margin'] = $revenue > 0 ? round(($netProfit / $revenue) * 100, 1) : 0.0;
        $months[$monthNo]['payment_count'] = (int) ($row['payment_count'] ?? 0);
    }

    $upsertReportStmt = $pdo->prepare(
        "INSERT INTO financial_reports (
            report_year, report_month, revenue, expenses, gross_profit, ebit, tax, net_profit, margin_percent, payment_count
         )
         VALUES (
            :report_year, :report_month, :revenue, :expenses, :gross_profit, :ebit, :tax, :net_profit, :margin_percent, :payment_count
         )
         ON DUPLICATE KEY UPDATE
            revenue = VALUES(revenue),
            expenses = VALUES(expenses),
            gross_profit = VALUES(gross_profit),
            ebit = VALUES(ebit),
            tax = VALUES(tax),
            net_profit = VALUES(net_profit),
            margin_percent = VALUES(margin_percent),
            payment_count = VALUES(payment_count),
            updated_at = CURRENT_TIMESTAMP"
    );

    foreach ($months as $monthNo => $month) {
        $upsertReportStmt->execute([
            ':report_year' => $year,
            ':report_month' => (int) $monthNo,
            ':revenue' => (float) $month['revenue'],
            ':expenses' => (float) $month['expenses'],
            ':gross_profit' => (float) $month['gross_profit'],
            ':ebit' => (float) $month['ebit'],
            ':tax' => (float) $month['tax'],
            ':net_profit' => (float) $month['net_profit'],
            ':margin_percent' => (float) $month['margin'],
            ':payment_count' => (int) $month['payment_count'],
        ]);
    }

    $reportStmt = $pdo->prepare(
        "SELECT report_month, revenue, expenses, gross_profit, ebit, tax, net_profit, margin_percent, payment_count
         FROM financial_reports
         WHERE report_year = :year
         ORDER BY report_month"
    );
    $reportStmt->execute([':year' => $year]);
    $reportRows = $reportStmt->fetchAll(PDO::FETCH_ASSOC);

    $months = [];
    for ($i = 1; $i <= 12; $i++) {
        $months[$i] = [
            'month' => date('M', mktime(0, 0, 0, $i, 1)),
            'revenue' => 0.0,
            'expenses' => 0.0,
            'gross_profit' => 0.0,
            'ebit' => 0.0,
            'tax' => 0.0,
            'net_profit' => 0.0,
            'margin' => 0.0,
            'payment_count' => 0,
        ];
    }

    foreach ($reportRows as $row) {
        $monthNo = (int) ($row['report_month'] ?? 0);
        if ($monthNo < 1 || $monthNo > 12) {
            continue;
        }

        $months[$monthNo]['revenue'] = (float) ($row['revenue'] ?? 0);
        $months[$monthNo]['expenses'] = (float) ($row['expenses'] ?? 0);
        $months[$monthNo]['gross_profit'] = (float) ($row['gross_profit'] ?? 0);
        $months[$monthNo]['ebit'] = (float) ($row['ebit'] ?? 0);
        $months[$monthNo]['tax'] = (float) ($row['tax'] ?? 0);
        $months[$monthNo]['net_profit'] = (float) ($row['net_profit'] ?? 0);
        $months[$monthNo]['margin'] = (float) ($row['margin_percent'] ?? 0);
        $months[$monthNo]['payment_count'] = (int) ($row['payment_count'] ?? 0);
    }

    $totalRevenue = array_sum(array_column($months, 'revenue'));
    $totalExpenses = array_sum(array_column($months, 'expenses'));
    $grossProfit = array_sum(array_column($months, 'gross_profit'));
    $tax = array_sum(array_column($months, 'tax'));
    $paymentCount = array_sum(array_column($months, 'payment_count'));
    $ebit = $grossProfit;
    $netProfit = $grossProfit - $tax;

    echo json_encode([
        'success' => true,
        'year' => $year,
        'summary' => [
            'revenue' => $totalRevenue,
            'expenses' => $totalExpenses,
            'gross_profit' => $grossProfit,
            'ebit' => $ebit,
            'net_profit' => $netProfit,
            'tax' => $tax,
            'payment_count' => $paymentCount,
            'margin' => $totalRevenue > 0 ? round(($netProfit / $totalRevenue) * 100, 1) : 0.0,
        ],
        'months' => array_values($months),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Failed to load financial analysis.']);
}
