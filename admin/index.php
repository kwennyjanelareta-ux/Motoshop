<?php
require_once '../config/config.php';
requireRole(['admin']);

$pageTitle = 'Dashboard';
$pageIcon  = 'fas fa-tachometer-alt';

// ── Stats Queries ──────────────────────────────────────────────────────────
$totalSales     = 0.0;
$totalOrders    = 0;
$totalProducts  = 0;
$totalCustomers = 0;
$pendingOrders  = 0;
$lowStockCount  = 0;

$salesChartLabels = [];
$salesChartData   = [];
$statusLabels     = [];
$statusCounts     = [];
$recentOrders     = [];
$lowStockProducts = [];
$pendingPayments  = [];

try {
    $totalSales     = (float)$pdo->query("SELECT COALESCE(SUM(total), 0) FROM orders WHERE order_status = 'completed'")->fetchColumn();
    $totalOrders    = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    $totalProducts  = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
    $totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
    $pendingOrders  = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'pending'")->fetchColumn();
    $lowStockCount  = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE stock <= 5 AND status = 'active'")->fetchColumn();

    // Sales last 7 days
    $dailySalesMap = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $dailySalesMap[$d] = 0.0;
    }
    $stmt = $pdo->query("
        SELECT DATE(created_at) AS sale_date, COALESCE(SUM(total), 0) AS daily_total
        FROM orders
        WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
          AND order_status != 'cancelled'
        GROUP BY DATE(created_at)
        ORDER BY sale_date ASC
    ");
    foreach ($stmt->fetchAll() as $row) {
        if (isset($dailySalesMap[$row['sale_date']])) {
            $dailySalesMap[$row['sale_date']] = (float)$row['daily_total'];
        }
    }
    foreach ($dailySalesMap as $dateStr => $val) {
        $salesChartLabels[] = date('M d', strtotime($dateStr));
        $salesChartData[]   = $val;
    }

    // Orders by status
    $statusStmt = $pdo->query("
        SELECT order_status, COUNT(*) AS cnt
        FROM orders
        GROUP BY order_status
    ");
    foreach ($statusStmt->fetchAll() as $row) {
        $statusLabels[] = ucwords(str_replace('_', ' ', $row['order_status']));
        $statusCounts[] = (int)$row['cnt'];
    }

    // Recent 10 orders
    $recentOrders = $pdo->query("
        SELECT o.id, o.order_number, o.total, o.order_status, o.created_at,
               COALESCE(u.name, o.shipping_name) AS customer_name
        FROM orders o
        LEFT JOIN users u ON u.id = o.user_id
        ORDER BY o.created_at DESC
        LIMIT 10
    ")->fetchAll();

    // Low stock products
    $lowStockProducts = getLowStockProducts($pdo, 5);

    // Pending GCash payments
    $pendingPayments = $pdo->query("
        SELECT p.*, o.order_number, o.shipping_name,
               COALESCE(u.name, o.shipping_name) AS customer_name
        FROM payments p
        JOIN orders o ON o.id = p.order_id
        LEFT JOIN users u ON u.id = o.user_id
        WHERE p.status = 'pending'
        ORDER BY p.created_at DESC
        LIMIT 10
    ")->fetchAll();
} catch (PDOException $e) {
    flash('Error loading dashboard data: ' . safeErrorMessage($e), 'error');
}

require_once __DIR__ . '/includes/header.php';

function orderStatusBadge(string $status): string {
    $map = [
        'pending'          => 'warning text-dark',
        'confirmed'        => 'info text-dark',
        'processing'       => 'primary',
        'ready_for_pickup' => 'secondary',
        'out_for_delivery' => 'primary',
        'completed'        => 'success',
        'cancelled'        => 'danger',
    ];
    $cls = $map[$status] ?? 'secondary';
    return '<span class="badge bg-' . $cls . '">' . sanitize(ucwords(str_replace('_', ' ', $status))) . '</span>';
}
?>

<!-- 4 Stat Cards Row -->
<div class="row g-3 mb-3">
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="rounded-circle bg-success bg-opacity-10 text-success d-flex align-items-center justify-content-center" style="width:52px;height:52px;font-size:1.4rem;">
                    <i class="fas fa-peso-sign"></i>
                </div>
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Total Sales</div>
                    <div class="fs-4 fw-bold"><?= formatPrice($totalSales) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="rounded-circle bg-primary bg-opacity-10 text-primary d-flex align-items-center justify-content-center" style="width:52px;height:52px;font-size:1.4rem;">
                    <i class="fas fa-shopping-bag"></i>
                </div>
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Total Orders</div>
                    <div class="fs-4 fw-bold"><?= number_format($totalOrders) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="rounded-circle bg-info bg-opacity-10 text-info d-flex align-items-center justify-content-center" style="width:52px;height:52px;font-size:1.4rem;">
                    <i class="fas fa-box-open"></i>
                </div>
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Total Products</div>
                    <div class="fs-4 fw-bold"><?= number_format($totalProducts) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="rounded-circle bg-secondary bg-opacity-10 text-secondary d-flex align-items-center justify-content-center" style="width:52px;height:52px;font-size:1.4rem;">
                    <i class="fas fa-users"></i>
                </div>
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Total Customers</div>
                    <div class="fs-4 fw-bold"><?= number_format($totalCustomers) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2 Alert Stat Cards Row -->
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card border-0 border-start border-4 border-warning shadow-sm">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Pending Orders</div>
                    <div class="fs-3 fw-bold text-warning"><?= number_format($pendingOrders) ?></div>
                </div>
                <a href="<?= SITE_URL ?>/admin/orders/index.php?status=pending" class="btn btn-outline-warning btn-sm">
                    View Pending <i class="fas fa-arrow-right ms-1"></i>
                </a>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card border-0 border-start border-4 border-danger shadow-sm">
            <div class="card-body d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Low Stock Products (&le; 5)</div>
                    <div class="fs-3 fw-bold text-danger"><?= number_format($lowStockCount) ?></div>
                </div>
                <a href="<?= SITE_URL ?>/admin/reports/inventory.php" class="btn btn-outline-danger btn-sm">
                    Inventory Report <i class="fas fa-arrow-right ms-1"></i>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">
                <i class="fas fa-chart-line text-danger me-2"></i>Sales Last 7 Days
            </div>
            <div class="card-body">
                <canvas id="salesChart" height="110"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">
                <i class="fas fa-chart-pie text-danger me-2"></i>Orders by Status
            </div>
            <div class="card-body d-flex align-items-center justify-content-center">
                <?php if (empty($statusCounts)): ?>
                    <p class="text-muted mb-0">No orders recorded yet.</p>
                <?php else: ?>
                    <canvas id="ordersStatusChart" height="220"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Tables Row -->
<div class="row g-3 mb-4">
    <!-- Recent Orders -->
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="fas fa-clock text-danger me-2"></i>Recent Orders</span>
                <a href="<?= SITE_URL ?>/admin/orders/index.php" class="btn btn-sm btn-outline-dark">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentOrders)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">No recent orders.</td></tr>
                        <?php else: ?>
                            <?php foreach ($recentOrders as $ord): ?>
                                <tr>
                                    <td>
                                        <a href="<?= SITE_URL ?>/admin/orders/view.php?id=<?= (int)$ord['id'] ?>" class="fw-semibold text-decoration-none">
                                            <?= sanitize($ord['order_number']) ?>
                                        </a>
                                    </td>
                                    <td><?= sanitize($ord['customer_name'] ?? 'Guest') ?></td>
                                    <td class="fw-semibold"><?= formatPrice((float)$ord['total']) ?></td>
                                    <td><?= orderStatusBadge($ord['order_status']) ?></td>
                                    <td class="small text-muted"><?= formatDate($ord['created_at']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Low Stock Products -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="fas fa-exclamation-triangle text-danger me-2"></i>Low Stock Products</span>
                <a href="<?= SITE_URL ?>/admin/products/index.php" class="btn btn-sm btn-outline-dark">Products</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Product</th>
                            <th>Code</th>
                            <th>Stock</th>
                            <th>Alert</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($lowStockProducts)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">All products are well stocked.</td></tr>
                        <?php else: ?>
                            <?php foreach ($lowStockProducts as $prod): ?>
                                <tr>
                                    <td>
                                        <a href="<?= SITE_URL ?>/admin/products/edit.php?id=<?= (int)$prod['id'] ?>" class="text-decoration-none fw-semibold">
                                            <?= sanitize($prod['name']) ?>
                                        </a>
                                    </td>
                                    <td><code><?= sanitize($prod['product_code']) ?></code></td>
                                    <td class="fw-bold <?= (int)$prod['stock'] === 0 ? 'text-danger' : 'text-warning' ?>">
                                        <?= (int)$prod['stock'] ?>
                                    </td>
                                    <td>
                                        <?php if ((int)$prod['stock'] === 0): ?>
                                            <span class="badge bg-danger">Out of Stock</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Low Stock</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Pending GCash Payments -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold"><i class="fas fa-mobile-alt text-danger me-2"></i>Pending GCash Payments</span>
        <a href="<?= SITE_URL ?>/admin/orders/index.php?payment_method=gcash" class="btn btn-sm btn-outline-dark">All GCash Orders</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Order #</th>
                    <th>Customer</th>
                    <th>Amount</th>
                    <th>Reference #</th>
                    <th>Proof</th>
                    <th>Date</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pendingPayments)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No pending GCash payments.</td></tr>
                <?php else: ?>
                    <?php foreach ($pendingPayments as $pay): ?>
                        <tr>
                            <td class="fw-semibold"><?= sanitize($pay['order_number']) ?></td>
                            <td><?= sanitize($pay['customer_name']) ?></td>
                            <td class="fw-bold text-success"><?= formatPrice((float)$pay['amount']) ?></td>
                            <td><code><?= sanitize($pay['reference_number'] ?? 'N/A') ?></code></td>
                            <td>
                                <?php if (!empty($pay['proof_image'])): ?>
                                    <a href="<?= UPLOAD_URL . 'payments/' . urlencode($pay['proof_image']) ?>" target="_blank" class="btn btn-sm btn-outline-info">
                                        <i class="fas fa-image"></i> View
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted small">None</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= formatDate($pay['created_at'], 'M d, Y h:i A') ?></td>
                            <td>
                                <a href="<?= SITE_URL ?>/admin/orders/view.php?id=<?= (int)$pay['order_id'] ?>" class="btn btn-sm btn-danger">
                                    Review <i class="fas fa-arrow-right ms-1"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$salesLabelsJson  = json_encode($salesChartLabels);
$salesDataJson    = json_encode($salesChartData);
$statusLabelsJson = json_encode($statusLabels);
$statusCountsJson = json_encode($statusCounts);

$extraScripts = <<<HTML
<script>
document.addEventListener('DOMContentLoaded', function () {
    const salesCtx = document.getElementById('salesChart');
    if (salesCtx) {
        new Chart(salesCtx, {
            type: 'line',
            data: {
                labels: {$salesLabelsJson},
                datasets: [{
                    label: 'Daily Sales (₱)',
                    data: {$salesDataJson},
                    borderColor: '#e63946',
                    backgroundColor: 'rgba(230, 57, 70, 0.12)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.3,
                    pointRadius: 4,
                    pointBackgroundColor: '#e63946'
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });
    }

    const statusCtx = document.getElementById('ordersStatusChart');
    if (statusCtx) {
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: {$statusLabelsJson},
                datasets: [{
                    data: {$statusCountsJson},
                    backgroundColor: ['#ffc107', '#0dcaf0', '#0d6efd', '#6c757d', '#6610f2', '#198754', '#dc3545']
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }
});
</script>
HTML;

require_once __DIR__ . '/includes/footer.php';
?>
