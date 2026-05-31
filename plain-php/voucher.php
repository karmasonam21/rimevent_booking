<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';
require __DIR__ . '/status.php';

require_login();

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$downloadPdf = strtolower((string) ($_GET['download'] ?? '')) === 'pdf';
$autoPrint = (string) ($_GET['print'] ?? '') === '1';

if ($bookingId <= 0) {
    http_response_code(400);
    echo 'Invalid booking selected.';
    exit;
}

$role = strtolower((string) current_user_role());
$canViewAll = in_array($role, ['admin', 'admin_state_manager', 'director', 'accountant'], true);

$stmt = $pdo->prepare(
    "SELECT b.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.role AS user_role,
            h.name AS hall_name, h.location AS hall_location, h.capacity AS hall_capacity,
            p.amount AS payment_record_amount, p.payment_amount AS payment_record_payment_amount,
            p.gst_amount AS payment_record_gst_amount, p.journal_number AS payment_record_journal,
            p.receipt_number AS payment_record_receipt, p.receipt_paid_at AS payment_record_paid_at,
            p.method AS payment_method, p.payment_status AS payment_status,
            p.payer_name, p.payer_email, p.payer_phone
     FROM bookings b
     INNER JOIN users u ON u.id = b.user_id
     LEFT JOIN halls h ON h.id = b.hall_id
     LEFT JOIN (
         SELECT p1.*
         FROM payments p1
         INNER JOIN (
             SELECT booking_id, MAX(id) AS max_id
             FROM payments
             GROUP BY booking_id
         ) latest_payment ON latest_payment.booking_id = p1.booking_id AND latest_payment.max_id = p1.id
     ) p ON p.booking_id = b.id
     WHERE b.id = :id
     LIMIT 1"
);
$stmt->execute([':id' => $bookingId]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    http_response_code(404);
    echo 'Booking not found.';
    exit;
}

if (!$canViewAll && (int) ($booking['user_id'] ?? 0) !== (int) current_user_id()) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

if (!status_in((string) ($booking['status'] ?? ''), BOOKING_STATUS_APPROVED)) {
    http_response_code(403);
    echo 'Final voucher is available only after admin approval.';
    exit;
}

if (!status_in((string) ($booking['payment_status'] ?? ''), PAYMENT_STATUS_APPROVED)) {
    http_response_code(403);
    echo 'Final voucher is available only after payment approval.';
    exit;
}

function voucher_h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function voucher_money(float $amount): string
{
    return 'Nu ' . number_format($amount, 2);
}

function voucher_amount_words(float $value): string
{
    $amount = (int) round($value);
    if ($amount <= 0) {
        return 'Zero Ngultrum Only';
    }

    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $belowThousand = static function (int $num) use ($ones, $tens): string {
        $words = [];
        if ($num >= 100) {
            $words[] = $ones[(int) floor($num / 100)] . ' Hundred';
            $num %= 100;
        }
        if ($num >= 20) {
            $words[] = $tens[(int) floor($num / 10)];
            $num %= 10;
        }
        if ($num > 0) {
            $words[] = $ones[$num];
        }

        return implode(' ', $words);
    };

    $parts = [];
    $crore = (int) floor($amount / 10000000);
    $amount %= 10000000;
    $lakh = (int) floor($amount / 100000);
    $amount %= 100000;
    $thousand = (int) floor($amount / 1000);
    $amount %= 1000;

    if ($crore > 0) {
        $parts[] = $belowThousand($crore) . ' Crore';
    }
    if ($lakh > 0) {
        $parts[] = $belowThousand($lakh) . ' Lakh';
    }
    if ($thousand > 0) {
        $parts[] = $belowThousand($thousand) . ' Thousand';
    }
    if ($amount > 0) {
        $parts[] = $belowThousand($amount);
    }

    return implode(' ', $parts) . ' Ngultrum Only';
}

function voucher_date(?string $value, string $fallback = '-'): string
{
    $value = trim((string) $value);
    if ($value === '' || strtotime($value) === false) {
        return $fallback;
    }

    return date('d M Y', strtotime($value));
}

function voucher_datetime(?string $value, string $fallback = '-'): string
{
    $value = trim((string) $value);
    if ($value === '' || strtotime($value) === false) {
        return $fallback;
    }

    return date('d M Y, h:i A', strtotime($value));
}

function pdf_escape(string $text): string
{
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
}

function output_voucher_pdf(array $lines, int $bookingId): void
{
    $objects = [];
    $content = "BT\n/F1 18 Tf\n50 790 Td\n(" . pdf_escape('Royal Institute of Management - Receipt Voucher') . ") Tj\n";
    $content .= "/F1 10 Tf\n0 -22 Td\n";
    foreach ($lines as $line) {
        $content .= '(' . pdf_escape($line) . ") Tj\n0 -15 Td\n";
    }
    $content .= "ET\n";

    $objects[] = "<< /Type /Catalog /Pages 2 0 R >>";
    $objects[] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
    $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>";
    $objects[] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
    $objects[] = "<< /Length " . strlen($content) . " >>\nstream\n{$content}endstream";

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n{$object}\nendobj\n";
    }
    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="voucher_' . $bookingId . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

$voucherNumber = trim((string) ($booking['receipt_number'] ?? ''))
    ?: trim((string) ($booking['payment_record_receipt'] ?? ''))
    ?: sprintf('VCH-%s-%04d', date('Y'), $bookingId);
$originalAmount = (float) ($booking['original_amount'] ?? 0);
if ($originalAmount <= 0) {
    $originalAmount = max(0.0, (float) ($booking['total_price'] ?? 0) - (float) ($booking['gst_amount'] ?? 0));
}
$gstPercentage = (float) ($booking['gst_percentage'] ?? 0);
if ($gstPercentage <= 0 && $originalAmount > 0 && (float) ($booking['gst_amount'] ?? 0) > 0) {
    $gstPercentage = round(((float) ($booking['gst_amount'] ?? 0) / $originalAmount) * 100, 2);
}
$gstAmount = (float) ($booking['gst_amount'] ?? $booking['payment_record_gst_amount'] ?? 0);
$subtotalAmount = (float) ($booking['subtotal_amount'] ?? 0);
if ($subtotalAmount <= 0) {
    $subtotalAmount = $originalAmount + $gstAmount;
}
$discountPercentage = (float) ($booking['discount_percentage'] ?? 0);
$discountAmount = (float) ($booking['discount_amount'] ?? 0);
$finalAmount = (float) ($booking['final_amount'] ?? 0);
if ($finalAmount <= 0) {
    $finalAmount = (float) ($booking['total_price'] ?? $booking['payment_record_amount'] ?? 0);
}
$paidAmount = (float) ($booking['receipt_amount'] ?? 0);
if ($paidAmount <= 0) {
    $paidAmount = (float) (($booking['payment_record_amount'] ?? 0) > 0 ? $booking['payment_record_amount'] : ($booking['payment_amount'] ?? $finalAmount));
}
$paymentDate = voucher_datetime((string) ($booking['payment_record_paid_at'] ?? $booking['receipt_paid_at'] ?? $booking['updated_at'] ?? ''));
$eventDateRange = voucher_date((string) ($booking['event_date'] ?? ''));
if (!empty($booking['end_date']) && (string) $booking['end_date'] !== (string) $booking['event_date']) {
    $eventDateRange .= ' - ' . voucher_date((string) $booking['end_date']);
}
$payerName = trim((string) ($booking['payer_name'] ?? '')) ?: trim((string) ($booking['receipt_payer_name'] ?? '')) ?: (string) ($booking['user_name'] ?? '');
$payerEmail = trim((string) ($booking['payer_email'] ?? '')) ?: trim((string) ($booking['receipt_payer_email'] ?? '')) ?: (string) ($booking['user_email'] ?? '');
$displayAmount = $paidAmount > 0 ? $paidAmount : $finalAmount;
$printedAt = date('d-M-y \a\t H:i');
$voucherDateRaw = (string) ($booking['payment_record_paid_at'] ?? $booking['receipt_paid_at'] ?? $booking['updated_at'] ?? '');
$voucherDate = trim($voucherDateRaw) !== '' && strtotime($voucherDateRaw) !== false ? date('d-M-y', strtotime($voucherDateRaw)) : date('d-M-y');
$accountText = trim((string) ($booking['hall_name'] ?? 'Hall Booking'));
$particularText = trim((string) ($booking['payment_description'] ?? ''));
if ($particularText === '') {
    $particularText = 'Amount received from ' . ($payerName !== '' ? $payerName : (string) ($booking['user_name'] ?? 'User'))
        . ' for ' . ((string) ($booking['event_name'] ?? '') !== '' ? (string) $booking['event_name'] : 'hall booking')
        . ' at ' . ((string) ($booking['hall_name'] ?? '') !== '' ? (string) $booking['hall_name'] : 'RIM')
        . ' on ' . $eventDateRange . '.';
}
$paymentReference = trim((string) ($booking['payment_record_journal'] ?? $booking['journal_number'] ?? ''));
$amountWords = voucher_amount_words($displayAmount);
$voucherDateSql = trim($voucherDateRaw) !== '' && strtotime($voucherDateRaw) !== false ? date('Y-m-d', strtotime($voucherDateRaw)) : date('Y-m-d');
$voucherSaveStmt = $pdo->prepare(
    "INSERT INTO final_vouchers (
        booking_id, voucher_number, voucher_date, account_name, particulars, amount, amount_words,
        payment_reference, prepared_by, authorised_by
    ) VALUES (
        :booking_id, :voucher_number, :voucher_date, :account_name, :particulars, :amount, :amount_words,
        :payment_reference, :prepared_by, :authorised_by
    )
    ON DUPLICATE KEY UPDATE
        voucher_number = VALUES(voucher_number),
        voucher_date = VALUES(voucher_date),
        account_name = VALUES(account_name),
        particulars = VALUES(particulars),
        amount = VALUES(amount),
        amount_words = VALUES(amount_words),
        payment_reference = VALUES(payment_reference),
        prepared_by = VALUES(prepared_by),
        authorised_by = VALUES(authorised_by),
        updated_at = CURRENT_TIMESTAMP"
);
$voucherSaveStmt->execute([
    ':booking_id' => $bookingId,
    ':voucher_number' => $voucherNumber,
    ':voucher_date' => $voucherDateSql,
    ':account_name' => $accountText,
    ':particulars' => $particularText,
    ':amount' => number_format($displayAmount, 2, '.', ''),
    ':amount_words' => $amountWords,
    ':payment_reference' => $paymentReference !== '' ? $paymentReference : null,
    ':prepared_by' => null,
    ':authorised_by' => null,
]);
$voucherLines = [
    'Voucher Number: ' . $voucherNumber,
    'Booking ID: ' . $bookingId,
    'Approval Status: Approved',
    'User: ' . (string) ($booking['user_name'] ?? '-'),
    'Email: ' . (string) ($booking['user_email'] ?? '-'),
    'Venue: ' . (string) ($booking['hall_name'] ?? '-'),
    'Location: ' . (string) ($booking['hall_location'] ?? '-'),
    'Event: ' . (string) ($booking['event_name'] ?? '-'),
    'Event Date: ' . $eventDateRange,
    'Event Time: ' . (string) ($booking['event_time'] ?? '-'),
    'Original Amount: ' . voucher_money($originalAmount),
    'GST: ' . number_format($gstPercentage, 2) . '% / ' . voucher_money($gstAmount),
    'Discount: ' . number_format($discountPercentage, 2) . '% / ' . voucher_money($discountAmount),
    'Final Amount Paid: ' . voucher_money($paidAmount > 0 ? $paidAmount : $finalAmount),
    'Payment Method: ' . (string) ($booking['payment_method'] ?? '-'),
    'Payment Date: ' . $paymentDate,
];

if ($downloadPdf) {
    output_voucher_pdf($voucherLines, $bookingId);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Voucher #<?php echo (int) $bookingId; ?> | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; background: #f3f4f6; color: #111; font-size: 12px; }
        .voucher-actions { width: min(100%, 760px); margin: 1rem auto 0; display: flex; justify-content: space-between; align-items: center; gap: 10px; }
        .voucher-action-group { display: flex; gap: 8px; flex-wrap: wrap; justify-content: flex-end; }
        .voucher-actions a,
        .voucher-actions button { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #d1d5db; background: #fff; color: #111; padding: 8px 12px; border-radius: 6px; text-decoration: none; font-weight: 700; box-shadow: 0 8px 18px rgba(15,23,42,.1); cursor: pointer; font: inherit; }
        .page { width: min(100%, 760px); min-height: 960px; margin: 1.25rem auto; background: #fff; padding: 38px 56px; box-sizing: border-box; box-shadow: 0 16px 42px rgba(15,23,42,.14); }
        .printed { text-align: right; font-size: 11px; font-style: italic; margin-bottom: 8px; }
        .org-wrap { display: grid; grid-template-columns: 76px 1fr 76px; align-items: start; gap: 12px; margin-bottom: 18px; }
        .voucher-logo { width: 64px; height: 64px; object-fit: contain; }
        .org { text-align: center; line-height: 1.18; }
        .org strong { display: block; font-size: 12px; }
        .title { text-align: center; font-weight: 700; margin: 14px 0 22px; }
        .meta { display: grid; grid-template-columns: 1fr auto; gap: 1rem; align-items: end; margin-bottom: 8px; }
        .meta-line { display: flex; gap: 10px; align-items: baseline; }
        .meta-label { min-width: 32px; }
        .meta-value { font-weight: 700; }
        table { width: 100%; border-collapse: collapse; }
        .voucher-table { border-top: 1px solid #111; border-bottom: 1px solid #111; margin-top: 8px; }
        .voucher-table th { border-bottom: 1px solid #111; font-weight: 400; padding: 3px 6px; }
        .voucher-table th:first-child, .voucher-table td:first-child { border-right: 1px solid #111; }
        .voucher-table td { vertical-align: top; padding: 7px 8px; }
        .particulars { min-height: 230px; }
        .particulars p { margin: 0 0 8px; line-height: 1.25; }
        .particulars .indent { margin-left: 28px; }
        .amount-col { width: 168px; text-align: right; font-weight: 700; }
        .total-row td { border-top: 1px solid #111; padding: 4px 8px; }
        .through { margin-top: 44px; }
        .words { margin-top: 10px; font-weight: 700; }
        .bank { margin-top: 10px; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 120px; margin-top: 92px; }
        .signature { border-top: 1px solid #111; padding-top: 5px; text-align: center; }
        @media (max-width: 780px) { .voucher-actions { margin: 0; padding: 12px; box-sizing: border-box; align-items: flex-start; } .page { margin: 0; min-height: 100vh; padding: 28px 18px; box-shadow: none; } .org-wrap { grid-template-columns: 54px 1fr; } .org-wrap::after { display: none; } .voucher-logo { width: 46px; height: 46px; } .amount-col { width: 120px; } .signatures { gap: 42px; } }
        @page { size: A4; margin: 12mm; }
        @media print {
            body { background: #fff; font-size: 11px; }
            .voucher-actions { display: none !important; }
            .page { width: 100%; min-height: auto; margin: 0; padding: 0; box-shadow: none; }
            a[href]::after { content: ""; }
        }
    </style>
</head>
<body>
    <div class="voucher-actions">
        <a href="javascript:history.back()"><i class="bi bi-arrow-left"></i> Back</a>
        <div class="voucher-action-group">
            <a href="voucher.php?id=<?php echo (int) $bookingId; ?>&download=pdf"><i class="bi bi-download"></i> Download</a>
            <button type="button" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
        </div>
    </div>
    <main class="page">
        <div class="printed">Printed on <?php echo voucher_h($printedAt); ?></div>
        <header class="org-wrap">
            <img class="voucher-logo" src="images/logo.png" alt="RIM Logo">
            <div class="org">
                <strong>Royal Institute of Management</strong>
                <div>Simtokha</div>
                <div>Thimphu Bhutan</div>
                <div>Phone No: +975 02 351013</div>
                <div>Contact: 17686781</div>
                <div>E-Mail : paclam@rim.edu.bt</div>
            </div>
            <span aria-hidden="true"></span>
        </header>

        <div class="title">Receipt Voucher</div>

        <section class="meta">
            <div class="meta-line"><span class="meta-label">No.</span><span>:</span><span class="meta-value"><?php echo voucher_h($voucherNumber); ?></span></div>
            <div class="meta-line"><span>Dated</span><span>:</span><span class="meta-value"><?php echo voucher_h($voucherDate); ?></span></div>
        </section>

        <table class="voucher-table">
            <thead>
                <tr>
                    <th>Particulars</th>
                    <th class="amount-col">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="particulars">
                        <p><strong>Account:</strong></p>
                        <p class="indent">406.01- <?php echo voucher_h($accountText); ?></p>

                        <p class="through"><strong>Through :</strong></p>
                        <p class="indent">101.01 RIM Fund <?php echo voucher_h($voucherNumber); ?></p>

                        <p><strong>Account of :</strong></p>
                        <p><?php echo voucher_h($particularText); ?></p>

                        <p class="bank"><strong>Bank Transaction Details:</strong></p>
                        <p>Cheque/DD : <?php echo voucher_h($paymentReference !== '' ? $paymentReference : 'Not Applicable'); ?></p>

                        <p class="words"><strong>Amount (In Words) :</strong><br><?php echo voucher_h($amountWords); ?></p>
                    </td>
                    <td class="amount-col"><?php echo number_format($displayAmount, 2); ?></td>
                </tr>
                <tr class="total-row">
                    <td></td>
                    <td class="amount-col">Nu. <?php echo number_format($displayAmount, 2); ?></td>
                </tr>
            </tbody>
        </table>

        <section class="signatures">
            <div class="signature">Prepared by</div>
            <div class="signature">Authorised Signatory</div>
        </section>
    </main>
    <?php if ($autoPrint): ?>
    <script>
        window.addEventListener('load', function () {
            window.print();
        });
    </script>
    <?php endif; ?>
</body>
</html>
