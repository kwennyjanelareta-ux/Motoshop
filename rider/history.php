<?php
$pageTitle = 'COD & Delivery History';
$pageIcon  = 'fas fa-history';
require_once __DIR__ . '/includes/header.php';

$riderId = (int)$_SESSION['user_id'];

$sumStmt = $pdo->prepare("SELECT COUNT(*) AS total_deliveries, COALESCE(SUM(CASE WHEN payment_method='cod' AND payment_status='paid' THEN total ELSE 0 END), 0) AS total_cod FROM orders WHERE order_status = 'completed' AND rider_id = ?");
$sumStmt->execute([$riderId]);
$summary = $sumStmt->fetch();

$stmt = $pdo->prepare("SELECT * FROM orders WHERE order_status = 'completed' AND rider_id = ? ORDER BY updated_at DESC LIMIT 50");
$stmt->execute([$riderId]);
$history = $stmt->fetchAll();
?>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card border-0 shadow-sm p-3">
            <div class="text-muted small">Total Completed Deliveries</div>
            <div class="fs-3 fw-bold text-dark"><?php echo (int)($summary['total_deliveries'] ?? 0); ?></div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card border-0 shadow-sm p-3">
            <div class="text-muted small">Total COD Cash Collected</div>
            <div class="fs-3 fw-bold text-danger"><?php echo formatPrice((float)($summary['total_cod'] ?? 0)); ?></div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php if (empty($history)): ?>
            <div class="p-5 text-center text-muted">
                <i class="fas fa-history fa-3x mb-3"></i>
                <h6>No completed deliveries yet.</h6>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Payment</th>
                            <th>Amount</th>
                            <th>Delivered At</th>
                            <th class="text-end">View</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $row): ?>
                            <tr>
                                <td class="fw-bold"><?php echo sanitize($row['order_number']); ?></td>
                                <td>
                                    <div><?php echo sanitize($row['shipping_name']); ?></div>
                                    <small class="text-muted"><?php echo sanitize($row['shipping_city']); ?></small>
                                </td>
                                <td>
                                    <span class="badge <?php echo $row['payment_method'] === 'cod' ? 'bg-warning text-dark' : 'bg-info text-dark'; ?>">
                                        <?php echo strtoupper($row['payment_method']); ?>
                                    </span>
                                    <span class="badge bg-success"><?php echo ucfirst($row['payment_status']); ?></span>
                                </td>
                                <td class="fw-bold"><?php echo formatPrice((float)$row['total']); ?></td>
                                <td class="small text-muted"><?php echo formatDate($row['updated_at'], 'M d, Y h:i A'); ?></td>
                                <td class="text-end">
                                    <a href="<?php echo SITE_URL; ?>/rider/order-detail.php?id=<?php echo (int)$row['id']; ?>" class="btn btn-sm btn-outline-dark">Details</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
