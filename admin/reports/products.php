<?php
require_once '../../config/config.php';
requireRole([ROLE_ADMIN]);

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

// Combine online order lines and POS transaction lines into one product ranking.
$sql = "
    SELECT s.product_id,
           MAX(s.product_name) AS product_name,
           MAX(s.product_code) AS product_code,
           SUM(s.qty)          AS units_sold,
           SUM(s.line_revenue) AS revenue
      FROM (
            SELECT oi.product_id, oi.product_name, oi.product_code,
                   oi.quantity AS qty, oi.subtotal AS line_revenue, o.created_at AS sold_at
              FROM order_items oi
              JOIN orders o ON o.id = oi.order_id
             WHERE o.order_status != 'cancelled'
            UNION ALL
            SELECT ti.product_id, ti.product_name, ti.product_code,
                   ti.quantity AS qty, ti.subtotal AS line_revenue, t.created_at AS sold_at
              FROM transaction_items ti
              JOIN transactions t ON t.id = ti.transaction_id
             WHERE t.status = 'completed'
      ) s
     WHERE DATE(s.sold_at) BETWEEN :dfrom AND :dto
     GROUP BY s.product_id
     ORDER BY units_sold DESC, revenue DESC
";

$rows         = [];
$totalUnits   = 0;
$totalRevenue = 0.0;

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':dfrom' => $dateFrom, ':dto' => $dateTo]);
    $rows = $stmt->fetchAll();
    foreach ($rows as $r) {
        $totalUnits   += (int)$r['units_sold'];
        $totalRevenue += (float)$r['revenue'];
    }
} catch (PDOException $e) {
    error_log('Products report failed: ' . $e->getMessage());
    flash('Unable to generate the products report right now.', 'error');
}

// Export CSV
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'export') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid CSRF token.', 'error');
        redirect(SITE_URL . '/admin/reports/products.php');
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="products_report_' . $dateFrom . '_to_' . $dateTo . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Product', 'Code', 'Units Sold', 'Revenue']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['product_name'],
            $r['product_code'],
            (int)$r['units_sold'],
            number_format((float)$r['revenue'], 2, '.', ''),
        ]);
    }
    fputcsv($out, ['TOTAL', '', $totalUnits, number_format($totalRevenue, 2, '.', '')]);
    fclose($out);
    exit;
}

$pageTitle      = 'Products Report';
$pageIcon       = 'fas fa-boxes';
$pageBreadcrumb = ['Reports' => null, 'Products' => null];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-lg-9">
                <form method="GET" class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Period</label>
                        <select name="range" class="form-select form-select-sm">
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
            <div class="col-lg-3 text-lg-end">
                <form method="POST" class="d-inline">
                    <?php csrfField(); ?>
                    <input type="hidden" name="action" value="export">
                    <input type="hidden" name="range" value="<?= sanitize($range) ?>">
                    <input type="hidden" name="date_from" value="<?= sanitize($dateFrom) ?>">
                    <input type="hidden" name="date_to" value="<?= sanitize($dateTo) ?>">
                    <button type="submit" class="btn btn-success btn-sm w-100 w-lg-auto">
                        <i class="fas fa-file-csv me-1"></i> Export CSV
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Products Sold</div>
                <div class="fs-3 fw-bold text-primary"><?= number_format(count($rows)) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Units Sold</div>
                <div class="fs-3 fw-bold text-dark"><?= number_format($totalUnits) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Revenue</div>
                <div class="fs-3 fw-bold text-success"><?= formatPrice($totalRevenue) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-bold">
        <i class="fas fa-ranking-star text-danger me-2"></i>Product Sales (<?= sanitize($dateFrom) ?> to <?= sanitize($dateTo) ?>)
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 datatable">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Product</th>
                    <th>Code</th>
                    <th class="text-end">Units Sold</th>
                    <th class="text-end">Revenue</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No product sales for the selected period.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $i => $r): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td class="fw-semibold"><?= sanitize($r['product_name']) ?></td>
                            <td><span class="badge bg-secondary"><?= sanitize($r['product_code']) ?></span></td>
                            <td class="text-end"><?= number_format((int)$r['units_sold']) ?></td>
                            <td class="text-end fw-semibold"><?= formatPrice((float)$r['revenue']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
