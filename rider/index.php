<?php
$pageTitle = 'Rider Dashboard';
$pageIcon  = 'fas fa-motorcycle';
require_once __DIR__ . '/includes/header.php';

$riderId = (int)$_SESSION['user_id'];

// Stats queries
$readyCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status IN ('confirmed','processing','ready_for_pickup')")->fetchColumn();

$outStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE order_status = 'out_for_delivery' AND (rider_id = ? OR rider_id IS NULL)");
$outStmt->execute([$riderId]);
$outCount = (int)$outStmt->fetchColumn();

$doneStmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE order_status = 'completed' AND rider_id = ? AND DATE(updated_at) = CURDATE()");
$doneStmt->execute([$riderId]);
$doneToday = (int)$doneStmt->fetchColumn();

$codStmt = $pdo->prepare("SELECT COALESCE(SUM(total), 0) FROM orders WHERE order_status = 'completed' AND payment_method = 'cod' AND payment_status = 'paid' AND rider_id = ? AND DATE(updated_at) = CURDATE()");
$codStmt->execute([$riderId]);
$codToday = (float)$codStmt->fetchColumn();

// Active deliveries (ready/out for delivery)
$ordersStmt = $pdo->prepare("
    SELECT o.*, u.name AS customer_name
    FROM orders o
    LEFT JOIN users u ON u.id = o.user_id
    WHERE o.order_status IN ('confirmed','processing','ready_for_pickup','out_for_delivery')
      AND (o.rider_id IS NULL OR o.rider_id = ?)
    ORDER BY FIELD(o.order_status, 'out_for_delivery', 'ready_for_pickup', 'processing', 'confirmed'), o.created_at DESC
    LIMIT 15
");
$ordersStmt->execute([$riderId]);
$activeOrders = $ordersStmt->fetchAll();
?>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small">Ready for Delivery</div>
                    <div class="fs-3 fw-bold text-dark"><?php echo $readyCount; ?></div>
                </div>
                <div class="rounded-3 bg-warning bg-opacity-25 text-warning p-3">
                    <i class="fas fa-box fa-lg"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small">Out for Delivery</div>
                    <div class="fs-3 fw-bold text-primary"><?php echo $outCount; ?></div>
                </div>
                <div class="rounded-3 bg-primary bg-opacity-10 text-primary p-3">
                    <i class="fas fa-motorcycle fa-lg"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small">Delivered Today</div>
                    <div class="fs-3 fw-bold text-success"><?php echo $doneToday; ?></div>
                </div>
                <div class="rounded-3 bg-success bg-opacity-10 text-success p-3">
                    <i class="fas fa-check-circle fa-lg"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small">COD Collected Today</div>
                    <div class="fs-4 fw-bold text-danger"><?php echo formatPrice($codToday); ?></div>
                </div>
                <div class="rounded-3 bg-danger bg-opacity-10 text-danger p-3">
                    <i class="fas fa-hand-holding-usd fa-lg"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center py-3">
        <h6 class="mb-0 fw-bold"><i class="fas fa-truck text-danger me-2"></i>Active Deliveries &amp; COD Queue</h6>
        <a href="<?php echo SITE_URL; ?>/rider/deliveries.php" class="btn btn-sm btn-outline-light">View All</a>
    </div>
    <div class="card-body p-0">
        <?php if (empty($activeOrders)): ?>
            <div class="p-5 text-center text-muted">
                <i class="fas fa-check-double fa-3x mb-3 text-success"></i>
                <h6 class="fw-bold">No active deliveries right now</h6>
                <p class="small mb-0">New confirmed or ready-for-delivery orders will appear here.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Order #</th>
                            <th>Customer &amp; Address</th>
                            <th>Payment</th>
                            <th>Amount to Collect</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activeOrders as $ord): ?>
                            <?php
                                $isCod = $ord['payment_method'] === 'cod';
                                $needCollect = $isCod || $ord['payment_status'] !== 'paid';
                            ?>
                            <tr>
                                <td class="fw-bold"><?php echo sanitize($ord['order_number']); ?></td>
                                <td>
                                    <div class="fw-semibold"><?php echo sanitize($ord['shipping_name']); ?></div>
                                    <div class="small text-muted">
                                        <i class="fas fa-phone me-1"></i><?php echo sanitize($ord['shipping_phone']); ?>
                                    </div>
                                    <div class="small text-muted">
                                        <i class="fas fa-map-marker-alt text-danger me-1"></i>
                                        <?php echo sanitize($ord['shipping_address'] . ', ' . $ord['shipping_city']); ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge <?php echo $isCod ? 'bg-warning text-dark' : 'bg-info text-dark'; ?>">
                                        <?php echo strtoupper($ord['payment_method']); ?>
                                    </span>
                                    <div class="small mt-1">
                                        <span class="badge <?php echo $ord['payment_status'] === 'paid' ? 'bg-success' : 'bg-secondary'; ?>">
                                            <?php echo ucfirst($ord['payment_status']); ?>
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($needCollect): ?>
                                        <span class="fw-bold text-danger fs-6"><?php echo formatPrice((float)$ord['total']); ?></span>
                                        <div class="small text-muted">Collect Cash</div>
                                    <?php else: ?>
                                        <span class="badge bg-success">Already Paid</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                        $badge = match ($ord['order_status']) {
                                            'confirmed' => 'bg-info text-dark',
                                            'processing' => 'bg-primary',
                                            'ready_for_pickup' => 'bg-warning text-dark',
                                            'out_for_delivery' => 'bg-danger',
                                            default => 'bg-secondary',
                                        };
                                    ?>
                                    <span class="badge <?php echo $badge; ?>">
                                        <?php echo ucwords(str_replace('_', ' ', $ord['order_status'])); ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo SITE_URL; ?>/rider/order-detail.php?id=<?php echo (int)$ord['id']; ?>"
                                       class="btn btn-sm btn-dark">
                                        <i class="fas fa-eye me-1"></i>Manage
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="d-flex justify-content-end align-items-center mt-3">
    <div class="form-check form-switch mb-0">
        <input class="form-check-input" type="checkbox" id="riderAutoRefresh" checked>
        <label class="form-check-label small text-muted" for="riderAutoRefresh">
            Auto-refresh deliveries (<span id="riderRefreshSec">20</span>s)
        </label>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const toggle = document.getElementById('riderAutoRefresh');
    const cdEl   = document.getElementById('riderRefreshSec');
    let sec = 20;
    setInterval(function () {
        if (!toggle || !toggle.checked) return;
        sec--;
        if (cdEl) cdEl.textContent = sec;
        if (sec <= 0) location.reload();
    }, 1000);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
