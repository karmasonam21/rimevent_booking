<?php

declare(strict_types=1);

require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

require_login();

$role = (string) current_user_role();
if (!in_array($role, ['accountant', 'admin', 'admin_state_manager', 'director'], true)) {
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$year = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');
if ($year < 2000 || $year > 2100) {
    $year = (int) date('Y');
}

$activePage = 'financial';
$isAccountant = $role === 'accountant';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financial Analysis | RIM Event Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="accountant-navbar.css?v=20260514">
    <link rel="stylesheet" href="navbar.css">
    <style>
        body { margin: 0; font-family: "Times New Roman", Times, serif; background: #f2f8f4; color: #14331f; }
        .page-wrap { padding: 6rem 1rem 2rem; }
        .analysis-shell { max-width: 1400px; margin: 0 auto; }
        .analysis-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1rem; }
        .analysis-header h1 { margin: 0; font-size: 1.6rem; font-weight: 700; color: #12351f; }
        .toolbar { display: flex; align-items: center; gap: .6rem; flex-wrap: wrap; }
        .year-select, .tool-btn { border: 1px solid #cfe5d5; background: #fff; color: #1f4d2d; border-radius: 7px; padding: .45rem .7rem; }
        .tool-btn { display: inline-flex; align-items: center; gap: .4rem; font-weight: 600; }
        .tool-btn:hover { background: #e7f5eb; color: #12351f; }
        .summary-grid { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1rem; }
        .summary-card { background: #14532d; border: 1px solid #1f7a3f; border-radius: 8px; min-height: 108px; display: flex; flex-direction: column; align-items: center; justify-content: center; box-shadow: 0 12px 26px rgba(20, 83, 45, .18); }
        .summary-value { font-family: "Times New Roman", Times, serif; font-size: 1.55rem; font-weight: 800; color: #bbf7d0; line-height: 1.2; }
        .summary-label { color: #effaf1; font-family: "Times New Roman", Times, serif; font-size: .9rem; font-weight: 700; margin-top: .35rem; }
        .panel { background: #fff; border: 1px solid #d8eadc; border-radius: 10px; box-shadow: 0 10px 22px rgba(20, 83, 45, .08); padding: 1rem; }
        .panel h2 { font-family: "Times New Roman", Times, serif; font-size: 1rem; font-weight: 800; margin: 0; color: #1f4d2d; }
        .panel-subtitle { font-family: "Times New Roman", Times, serif; font-size: .78rem; color: #5f7f68; margin: .25rem 0 .8rem; }
        .chart-layout { display: grid; grid-template-columns: 260px minmax(0, 1fr); gap: 1rem; margin-bottom: 1rem; }
        .kpi-list { display: grid; gap: .7rem; }
        .kpi-btn { border: 0; background: #74b981; color: #fff; border-radius: 8px; min-height: 48px; text-align: left; padding: .7rem .9rem; font-weight: 800; }
        .kpi-btn.active { background: #166534; }
        .chart-box { height: 280px; }
        .waterfall-box { height: 260px; }
        .legend-row { display: flex; align-items: center; gap: 1rem; font-family: "Times New Roman", Times, serif; color: #4f6f58; font-size: .8rem; margin-top: .4rem; }
        .legend-dot { width: 10px; height: 10px; display: inline-block; border-radius: 50%; margin-right: .35rem; }
        @media (max-width: 1100px) {
            .summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .chart-layout { grid-template-columns: 1fr; }
        }
        @media (max-width: 640px) {
            .summary-grid { grid-template-columns: 1fr; }
            .page-wrap { padding-left: .6rem; padding-right: .6rem; }
        }
        @media print {
            nav, .navbar, .rim-navbar, .toolbar { display: none !important; }
            .page-wrap { padding: 0 !important; }
            body { background: #fff; }
            .panel, .summary-card { box-shadow: none; }
        }
    </style>
</head>
<body<?php echo $isAccountant ? ' class="accountant"' : ''; ?>>
    <?php require __DIR__ . '/loading-screen.php'; ?>
    <?php if ($isAccountant): ?>
        <?php require __DIR__ . '/accountant-navbar.php'; ?>
    <?php else: ?>
        <nav class="navbar navbar-expand-lg fixed-top rim-navbar">
            <div class="container">
                <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="rim-logo-mark"></span><span class="rim-brand-text fw-bold">RIM EVENT BOOKING</span></a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNavbar" aria-controls="adminNavbar" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
                <div class="collapse navbar-collapse" id="adminNavbar">
                    <?php require __DIR__ . '/admin-navbar-links.php'; ?>
                </div>
            </div>
        </nav>
    <?php endif; ?>

    <main class="page-wrap">
        <div class="analysis-shell">
            <div class="analysis-header">
                <h1>Financial Analysis</h1>
                <div class="toolbar">
                    <select id="yearSelect" class="year-select" aria-label="Report year">
                        <?php for ($y = (int) date('Y'); $y >= (int) date('Y') - 5; $y--): ?>
                            <option value="<?php echo $y; ?>"<?php echo $y === $year ? ' selected' : ''; ?>><?php echo $y; ?></option>
                        <?php endfor; ?>
                    </select>
                    <button type="button" class="tool-btn" id="downloadCsvBtn"><i class="bi bi-download"></i>Download CSV</button>
                    <button type="button" class="tool-btn" id="printReportBtn"><i class="bi bi-printer"></i>Print Report</button>
                    <button type="button" class="tool-btn" id="refreshBtn"><i class="bi bi-arrow-clockwise"></i>Refresh</button>
                    <button type="button" class="tool-btn" id="resetBtn"><i class="bi bi-arrow-counterclockwise"></i>Reset all filters</button>
                </div>
            </div>

            <section class="summary-grid">
                <div class="summary-card"><div class="summary-value" data-summary="revenue">Nu 0</div><div class="summary-label">Revenue</div></div>
                <div class="summary-card"><div class="summary-value" data-summary="expenses">Nu 0</div><div class="summary-label">Expenses</div></div>
                <div class="summary-card"><div class="summary-value" data-summary="gross_profit">Nu 0</div><div class="summary-label">Gross Profit</div></div>
                <div class="summary-card"><div class="summary-value" data-summary="ebit">Nu 0</div><div class="summary-label">EBIT</div></div>
                <div class="summary-card"><div class="summary-value" data-summary="net_profit">Nu 0</div><div class="summary-label">Net Profit</div></div>
                <div class="summary-card"><div class="summary-value" data-summary="payment_count">0</div><div class="summary-label">Payments Received</div></div>
            </section>

            <section class="chart-layout">
                <aside class="panel">
                    <h2>KPI's</h2>
                    <p class="panel-subtitle">Click a metric to compare it against net profit.</p>
                    <div class="kpi-list">
                        <button class="kpi-btn" type="button" data-kpi="expenses">Expenses</button>
                        <button class="kpi-btn" type="button" data-kpi="gross_profit">Gross Profit</button>
                        <button class="kpi-btn active" type="button" data-kpi="ebit">EBIT</button>
                        <button class="kpi-btn" type="button" data-kpi="tax">Tax</button>
                        <button class="kpi-btn" type="button" data-kpi="net_profit">Net Profit</button>
                    </div>
                </aside>
                <section class="panel">
                    <h2><span id="selectedKpiTitle">EBIT</span> and % Net Profit Margin vs Revenue</h2>
                    <p class="panel-subtitle">Live monthly values calculated from accountant-confirmed payment records.</p>
                    <div class="chart-box"><canvas id="profitChart"></canvas></div>
                    <div class="legend-row">
                        <span><span class="legend-dot" style="background:#166534;"></span>Net Profit</span>
                        <span><span class="legend-dot" style="background:#22c55e;"></span>Margin %</span>
                        <span><span class="legend-dot" style="background:#86efac;"></span><span id="kpiLegend">EBIT</span></span>
                    </div>
                </section>
            </section>

            <section class="panel">
                <h2><span id="waterfallYear"><?php echo $year; ?></span> Progression of Financial Metrics: Revenue, Expenses, Gross Profit, EBIT and Net Profit</h2>
                <p class="panel-subtitle">Expenses are refunds/cancelled paid amounts. Tax uses GST captured on approved payments.</p>
                <div class="waterfall-box"><canvas id="waterfallChart"></canvas></div>
            </section>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            var selectedKpi = 'ebit';
            var reportData = null;
            var yearSelect = document.getElementById('yearSelect');
            var profitChart = null;
            var waterfallChart = null;

            function money(value) {
                value = Number(value) || 0;
                var abs = Math.abs(value);
                var compact = abs >= 1000000 ? (value / 1000000).toFixed(1) + 'M' : new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(value);
                return 'Nu ' + compact;
            }

            function fullMoney(value) {
                return 'Nu ' + new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(Number(value) || 0);
            }

            function titleFor(key) {
                return {
                    expenses: 'Expenses',
                    gross_profit: 'Gross Profit',
                    ebit: 'EBIT',
                    tax: 'Tax',
                    net_profit: 'Net Profit'
                }[key] || 'EBIT';
            }

            function updateCards(summary) {
                ['revenue', 'expenses', 'gross_profit', 'ebit', 'net_profit'].forEach(function (key) {
                    var node = document.querySelector('[data-summary="' + key + '"]');
                    if (node) node.textContent = money(summary[key]);
                });
                var countNode = document.querySelector('[data-summary="payment_count"]');
                if (countNode) countNode.textContent = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(Number(summary.payment_count) || 0);
            }

            function updateProfitChart(data) {
                var months = data.months || [];
                var labels = months.map(function (m) { return m.month; });
                var netProfit = months.map(function (m) { return Number(m.net_profit || 0); });
                var kpi = months.map(function (m) { return Number(m[selectedKpi] || 0); });
                var margin = months.map(function (m) { return Number(m.margin || 0); });

                document.getElementById('selectedKpiTitle').textContent = titleFor(selectedKpi);
                document.getElementById('kpiLegend').textContent = titleFor(selectedKpi);

                if (!profitChart) {
                    profitChart = new Chart(document.getElementById('profitChart'), {
                        data: {
                            labels: labels,
                            datasets: [
                                { type: 'bar', label: 'Net Profit', data: netProfit, backgroundColor: '#166534', borderRadius: 6 },
                                { type: 'bar', label: titleFor(selectedKpi), data: kpi, backgroundColor: '#86efac', borderRadius: 6 },
                                { type: 'line', label: 'Margin %', data: margin, yAxisID: 'percent', borderColor: '#22c55e', backgroundColor: '#22c55e', tension: .35, pointRadius: 4 }
                            ]
                        },
                        options: {
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (ctx) { return ctx.dataset.yAxisID === 'percent' ? ctx.parsed.y + '%' : fullMoney(ctx.parsed.y); } } } },
                            scales: {
                                y: { beginAtZero: true, ticks: { callback: function (v) { return money(v).replace('Nu ', ''); } } },
                                percent: { position: 'right', grid: { drawOnChartArea: false }, ticks: { callback: function (v) { return v + '%'; } } }
                            }
                        }
                    });
                    return;
                }

                profitChart.data.labels = labels;
                profitChart.data.datasets[0].data = netProfit;
                profitChart.data.datasets[1].label = titleFor(selectedKpi);
                profitChart.data.datasets[1].data = kpi;
                profitChart.data.datasets[2].data = margin;
                profitChart.update();
            }

            function updateWaterfall(summary) {
                var labels = ['Revenue', 'Expenses', 'Gross Profit', 'Tax', 'Net Profit'];
                var values = [
                    Number(summary.revenue || 0),
                    -Number(summary.expenses || 0),
                    Number(summary.gross_profit || 0),
                    -Number(summary.tax || 0),
                    Number(summary.net_profit || 0)
                ];
                var colors = ['#166534', '#74b981', '#22c55e', '#9ad9a6', '#22c55e'];

                if (!waterfallChart) {
                    waterfallChart = new Chart(document.getElementById('waterfallChart'), {
                        type: 'bar',
                        data: { labels: labels, datasets: [{ data: values, backgroundColor: colors, borderRadius: 6 }] },
                        options: {
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (ctx) { return fullMoney(ctx.parsed.y); } } } },
                            scales: { y: { ticks: { callback: function (v) { return money(v).replace('Nu ', ''); } } } }
                        }
                    });
                    return;
                }

                waterfallChart.data.datasets[0].data = values;
                waterfallChart.update();
            }

            function render(data) {
                reportData = data;
                document.getElementById('waterfallYear').textContent = data.year;
                updateCards(data.summary || {});
                updateProfitChart(data);
                updateWaterfall(data.summary || {});
            }

            function csvEscape(value) {
                return '"' + String(value == null ? '' : value).replace(/"/g, '""') + '"';
            }

            function downloadFinancialCsv() {
                if (!reportData) return;
                var headers = ['Year', 'Month', 'Revenue', 'Expenses', 'Gross Profit', 'EBIT', 'Tax', 'Net Profit', 'Margin %', 'Payment Count'];
                var csv = headers.map(csvEscape).join(',') + '\n';
                (reportData.months || []).forEach(function (row) {
                    csv += [
                        reportData.year,
                        row.month,
                        row.revenue,
                        row.expenses,
                        row.gross_profit,
                        row.ebit,
                        row.tax,
                        row.net_profit,
                        row.margin,
                        row.payment_count
                    ].map(csvEscape).join(',') + '\n';
                });
                var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                var link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = 'financial-report-' + (reportData.year || yearSelect.value) + '.csv';
                link.click();
                URL.revokeObjectURL(link.href);
            }

            function loadReport() {
                var year = yearSelect ? yearSelect.value : '<?php echo $year; ?>';
                fetch('api-financial-analysis.php?year=' + encodeURIComponent(year), { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
                    .then(function (response) { return response.ok ? response.json() : null; })
                    .then(function (data) {
                        if (!data || !data.success) return;
                        render(data);
                    })
                    .catch(function () {});
            }

            document.querySelectorAll('[data-kpi]').forEach(function (button) {
                button.addEventListener('click', function () {
                    document.querySelectorAll('[data-kpi]').forEach(function (b) { b.classList.remove('active'); });
                    button.classList.add('active');
                    selectedKpi = button.getAttribute('data-kpi') || 'ebit';
                    if (reportData) updateProfitChart(reportData);
                });
            });

            document.getElementById('refreshBtn').addEventListener('click', loadReport);
            document.getElementById('downloadCsvBtn').addEventListener('click', downloadFinancialCsv);
            document.getElementById('printReportBtn').addEventListener('click', function () { window.print(); });
            document.getElementById('resetBtn').addEventListener('click', function () {
                if (yearSelect) yearSelect.value = String(new Date().getFullYear());
                selectedKpi = 'ebit';
                document.querySelectorAll('[data-kpi]').forEach(function (button) {
                    button.classList.toggle('active', button.getAttribute('data-kpi') === 'ebit');
                });
                loadReport();
            });
            if (yearSelect) yearSelect.addEventListener('change', loadReport);

            loadReport();
            window.setInterval(loadReport, 5000);
        })();
    </script>
</body>
</html>
