<?php
require_once '../../config/config.php';
requireRole(['admin']);

$range    = trim($_GET['range'] ?? ($_POST['range'] ?? 'this_month'));
$dateFrom = trim($_GET['date_from'] ?? ($_POST['date_from'] ?? ''));
$dateTo   = trim($_GET['date_to'] ?? ($_POST['date_to'] ?? ''));

switch ($range) {
    case 'today':
        $dateFrom = date('Y-m-d');
        $dateTo   = date('Y-m-d');
        break;
    case 'this_week':
        $dateFrom = date('Y-m-d', strtotime('monday this week'));
        $dateTo   = date('Y-m-d');
        break;
    case 'custom':
        if ($dateFrom === '') $dateFrom = date('Y-m-01');
        if ($dateTo === '')   $dateTo   = date('Y-m-d');
        break;
    case 'this_month':
    default:
        $range    = 'this_month';
        $dateFrom = date('Y-m-01');
        $dateTo   = date('Y-m-d');
        break;
}

$dailyRows    = [];
$totalRevenue = 0.0;
$orderCount   = 0;
$avgOrder     = 0.0;

try {
    $stmt = $pdo->prepare("
        SELECT DATE(created_at) AS sale_date,
               COUNT(*) AS orders_cnt,
               COALESCE(SUM(total), 0) AS revenue
        FROM orders
        WHERE DATE(created_at) BETWEEN :dfrom AND :dto
          AND order_status != 'cancelled'
        GROUP BY DATE(created_at)
        ORDER BY sale_date ASC
    ");
    $stmt->execute([':dfrom' => $dateFrom, ':dto' => $dateTo]);
    $dailyRows = $stmt->fetchAll();

    foreach ($dailyRows as $r) {
        $totalRevenue += (float)$r['revenue'];
        $orderCount   += (int)$r['orders_cnt'];
    }
    $avgOrder = $orderCount > 0 ? ($totalRevenue / $orderCount) : 0.0;
} catch (PDOException $e) {
    flash('Error generating sales report: ' . safeErrorMessage($e), 'error');
}

// Export CSV handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'export') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid CSRF token.', 'error');
        redirect(SITE_URL . '/admin/reports/sales.php');
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sales_report_' . $dateFrom . '_to_' . $dateTo . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Orders', 'Revenue']);
    foreach ($dailyRows as $r) {
        fputcsv($out, [$r['sale_date'], $r['orders_cnt'], number_format((float)$r['revenue'], 2, '.', '')]);
    }
    fputcsv($out, ['TOTAL', $orderCount, number_format($totalRevenue, 2, '.', '')]);
    fclose($out);
    exit;
}

$pageTitle      = 'Sales Report';
$pageIcon       = 'fas fa-chart-line';
$pageBreadcrumb = ['Reports' => null, 'Sales' => null];

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Filter & Export Bar -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-lg-9">
                <form method="GET" class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Period</label>
                        <select name="range" id="rangeSelect" class="form-select form-select-sm">
                            <option value="today" <?= $range === 'today' ? 'selected' : '' ?>>Today</option>
                            <option value="this_week" <?= $range === 'this_week' ? 'selected' : '' ?>>This Week</option>
                            <option value="this_month" <?= $range === 'this_month' ? 'selected' : '' ?>>This Month</option>
                            <option value="custom" <?= $range === 'custom' ? 'selected' : '' ?>>Custom Range</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">From</label>
                        <input type="date" name="date_from" class="form-control form-control-sm" value="<?= sanitize($dateFrom) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">To</label>
                        <input type="date" name="date_to" class="form-control form-control-sm" value="<?= sanitize($dateTo) ?>">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-dark btn-sm w-100"><i class="fas fa-filter me-1"></i> Apply</button>
                    </div>
                </form>
            </div>
            <div class="col-lg-3 text-lg-end d-flex gap-2 justify-content-lg-end">
                <button type="button" onclick="window.print()" class="btn btn-outline-dark btn-sm no-print">
                    <i class="fas fa-print me-1"></i> Print
                </button>
                <form method="POST" class="d-inline no-print">
                    <?php csrfField(); ?>
                    <input type="hidden" name="action" value="export">
                    <input type="hidden" name="range" value="<?= sanitize($range) ?>">
                    <input type="hidden" name="date_from" value="<?= sanitize($dateFrom) ?>">
                    <input type="hidden" name="date_to" value="<?= sanitize($dateTo) ?>">
                    <button type="submit" class="btn btn-success btn-sm">
                        <i class="fas fa-file-csv me-1"></i> Export CSV
                    </button>
                </form>
            </div>
<style>
@media print {
    .admin-sidebar, .admin-topbar, .no-print, form { display: none !important; }
    .admin-main { margin-left: 0 !important; padding: 0 !important; }
}
</style>
        </div>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Total Revenue</div>
                <div class="fs-3 fw-bold text-success"><?= formatPrice($totalRevenue) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Order Count</div>
                <div class="fs-3 fw-bold text-primary"><?= number_format($orderCount) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Average Order Value</div>
                <div class="fs-3 fw-bold text-dark"><?= formatPrice($avgOrder) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Chart -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-bold"><i class="fas fa-chart-area text-danger me-2"></i>Daily Sales (<?= sanitize($dateFrom) ?> to <?= sanitize($dateTo) ?>)</div>
    <div class="card-body">
        <?php if (empty($dailyRows)): ?>
            <p class="text-muted text-center my-4">No sales data for the selected period.</p>
        <?php else: ?>
            <canvas id="salesReportChart" height="90"></canvas>
        <?php endif; ?>
    </div>
</div>

<!-- Sales Table -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-bold"><i class="fas fa-table text-danger me-2"></i>Daily Breakdown</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Orders</th>
                    <th class="text-end">Revenue</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($dailyRows)): ?>
                    <tr><td colspan="3" class="text-center text-muted py-4">No records found.</td></tr>
                <?php else: ?>
                    <?php foreach ($dailyRows as $r): ?>
                        <tr>
                            <td><?= formatDate($r['sale_date']) ?></td>
                            <td><?= (int)$r['orders_cnt'] ?></td>
                            <td class="text-end fw-semibold"><?= formatPrice((float)$r['revenue']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$chartLabels = json_encode(array_map(fn($r) => formatDate($r['sale_date']), $dailyRows));
$chartData   = json_encode(array_map(fn($r) => (float)$r['revenue'], $dailyRows));
$extraScripts = <<<HTML
<script>
document.addEventListener('DOMContentLoaded', function () {
    const ctx = document.getElementById('salesReportChart');
    if (ctx) {
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: {$chartLabels},
                datasets: [{
                    label: 'Revenue (₱)',
                    data: {$chartData},
                    borderColor: '#e63946',
                    backgroundColor: 'rgba(230,57,70,0.12)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.3
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } }
            }
        });
    }
});
</script>
HTML;
require_once __DIR__ . '/../includes/footer.php';
?>
