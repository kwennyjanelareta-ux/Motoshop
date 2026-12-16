<?php
$pageTitle = 'Active Deliveries';
$pageIcon  = 'fas fa-shipping-fast';
require_once __DIR__ . '/includes/header.php';

$riderId = (int)$_SESSION['user_id'];
$statusFilter = $_GET['status'] ?? 'all';
$paymentFilter = $_GET['payment'] ?? 'all';

$where  = ["o.order_status IN ('confirmed','processing','ready_for_pickup','out_for_delivery')", "(o.rider_id IS NULL OR o.rider_id = :rid)"];
$params = [':rid' => $riderId];

if (in_array($statusFilter, ['confirmed', 'processing', 'ready_for_pickup', 'out_for_delivery'], true)) {
    $where[] = "o.order_status = :status";
    $params[':status'] = $statusFilter;
}
if (in_array($paymentFilter, ['cod', 'gcash'], true)) {
    $where[] = "o.payment_method = :pm";
    $params[':pm'] = $paymentFilter;
}

$sql = "SELECT o.*, u.name AS customer_name
        FROM orders o
        LEFT JOIN users u ON u.id = o.user_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY FIELD(o.order_status, 'out_for_delivery', 'ready_for_pickup', 'processing', 'confirmed'), o.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();
?>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-sm-4 col-md-3">
                <label class="form-label small fw-semibold mb-1">Order Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="all" <?php echo $statusFilter === 'all' ? 'selected' : ''; ?>>All Active</option>
                    <option value="confirmed" <?php echo $statusFilter === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                    <option value="processing" <?php echo $statusFilter === 'processing' ? 'selected' : ''; ?>>Processing</option>
                    <option value="ready_for_pickup" <?php echo $statusFilter === 'ready_for_pickup' ? 'selected' : ''; ?>>Ready for Pickup</option>
                    <option value="out_for_delivery" <?php echo $statusFilter === 'out_for_delivery' ? 'selected' : ''; ?>>Out for Delivery</option>
                </select>
            </div>
            <div class="col-sm-4 col-md-3">
                <label class="form-label small fw-semibold mb-1">Payment Method</label>
                <select name="payment" class="form-select form-select-sm">
                    <option value="all" <?php echo $paymentFilter === 'all' ? 'selected' : ''; ?>>All Payments</option>
                    <option value="cod" <?php echo $paymentFilter === 'cod' ? 'selected' : ''; ?>>Cash on Delivery (COD)</option>
                    <option value="gcash" <?php echo $paymentFilter === 'gcash' ? 'selected' : ''; ?>>GCash</option>
                </select>
            </div>
            <div class="col-sm-4 col-md-3">
                <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-filter me-1"></i>Filter</button>
                <a href="<?php echo SITE_URL; ?>/rider/deliveries.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <?php if (empty($orders)): ?>
            <div class="p-5 text-center text-muted">
                <i class="fas fa-box-open fa-3x mb-3"></i>
                <h6 class="fw-bold">No matching deliveries found</h6>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Order #</th>
                            <th>Customer &amp; Delivery Address</th>
                            <th>Payment</th>
                            <th>COD Collect</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $ord): ?>
                            <?php $isCod = $ord['payment_method'] === 'cod'; ?>
                            <tr>
                                <td class="fw-bold">
                                    <?php echo sanitize($ord['order_number']); ?>
                                    <div class="small text-muted fw-normal"><?php echo formatDate($ord['created_at']); ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?php echo sanitize($ord['shipping_name']); ?></div>
                                    <div class="small"><a href="tel:<?php echo sanitize($ord['shipping_phone']); ?>" class="text-decoration-none"><i class="fas fa-phone me-1"></i><?php echo sanitize($ord['shipping_phone']); ?></a></div>
                                    <div class="small text-muted"><?php echo sanitize($ord['shipping_address'] . ', ' . $ord['shipping_city'] . ', ' . $ord['shipping_province']); ?></div>
                                </td>
                                <td>
                                    <span class="badge <?php echo $isCod ? 'bg-warning text-dark' : 'bg-info text-dark'; ?>">
                                        <?php echo strtoupper($ord['payment_method']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($isCod && $ord['payment_status'] !== 'paid'): ?>
                                        <span class="fw-bold text-danger"><?php echo formatPrice((float)$ord['total']); ?></span>
                                    <?php elseif ($ord['payment_status'] === 'paid'): ?>
                                        <span class="badge bg-success">Paid</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Pending Verification</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-secondary"><?php echo ucwords(str_replace('_', ' ', $ord['order_status'])); ?></span>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo SITE_URL; ?>/rider/order-detail.php?id=<?php echo (int)$ord['id']; ?>" class="btn btn-sm btn-danger">
                                        <i class="fas fa-motorcycle me-1"></i>Open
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

<?php require_once __DIR__ . '/includes/footer.php'; ?>
