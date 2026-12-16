<?php
require_once __DIR__ . '/../config/config.php';

requireRole([ROLE_CUSTOMER]);

$orderId = (int)($_GET['id'] ?? 0);
$userId  = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = :id AND user_id = :uid LIMIT 1");
$stmt->execute([':id' => $orderId, ':uid' => $userId]);
$order = $stmt->fetch();

if (!$order) {
    flash('Order not found.', 'error');
    redirect(SITE_URL . '/customer/orders.php');
}

$itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
$itemsStmt->execute([$orderId]);
$orderItems = $itemsStmt->fetchAll();

$payStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1");
$payStmt->execute([$orderId]);
$payment = $payStmt->fetch();

$timelineSteps = [
    'pending'          => ['Pending', 'Order placed and awaiting confirmation'],
    'confirmed'        => ['Confirmed', 'Order has been confirmed by MotoShop'],
    'processing'       => ['Processing', 'Items are being prepared and packed'],
    'ready_for_pickup' => ['Ready', 'Order is ready for dispatch / pickup'],
    'out_for_delivery' => ['Out for Delivery', 'Rider is on the way to your address'],
    'completed'        => ['Completed', 'Order delivered and completed'],
];

$stepKeys     = array_keys($timelineSteps);
$currentIndex = array_search($order['order_status'], $stepKeys, true);
$isCancelled  = $order['order_status'] === 'cancelled';

$statusBadgeMap = [
    'pending'          => 'bg-warning text-dark',
    'confirmed'        => 'bg-info text-dark',
    'processing'       => 'bg-primary',
    'ready_for_pickup' => 'bg-secondary',
    'out_for_delivery' => 'bg-dark',
    'completed'        => 'bg-success',
    'cancelled'        => 'bg-danger',
];
$badgeClass = $statusBadgeMap[$order['order_status']] ?? 'bg-secondary';

$pageTitle = 'Order #' . $order['order_number'];
include __DIR__ . '/../includes/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo SITE_URL; ?>/customer/orders.php" class="text-decoration-none text-danger">My Orders</a></li>
        <li class="breadcrumb-item active">Order #<?php echo sanitize($order['order_number']); ?></li>
    </ol>
</nav>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h2 class="fw-bold mb-0">Order #<?php echo sanitize($order['order_number']); ?></h2>
        <?php if (!in_array($order['order_status'], ['completed', 'cancelled'], true)): ?>
            <small class="text-muted no-print" id="autoRefreshNote">
                <i class="fas fa-sync-alt fa-spin me-1 text-danger"></i>Live tracking auto-refreshes in <span id="refreshSec">20</span>s
            </small>
        <?php endif; ?>
    </div>
    <div class="d-flex gap-2 no-print">
        <button type="button" onclick="window.print()" class="btn btn-danger btn-sm">
            <i class="fas fa-print me-1"></i>Print Receipt
        </button>
        <a href="<?php echo SITE_URL; ?>/customer/orders.php" class="btn btn-outline-dark btn-sm">
            <i class="fas fa-arrow-left me-1"></i>Back to My Orders
        </a>
    </div>
</div>
<style>
@media print {
    .topbar, .main-navbar, footer, .breadcrumb, .no-print { display: none !important; }
    body { background: #fff !important; }
}
</style>
<?php if (!in_array($order['order_status'], ['completed', 'cancelled'], true)): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    let sec = 20;
    const el = document.getElementById('refreshSec');
    setInterval(function () {
        sec--;
        if (el) el.textContent = sec;
        if (sec <= 0) location.reload();
    }, 1000);
});
</script>
<?php endif; ?>

<!-- Order Info Box -->
<div class="card border-0 shadow-sm rounded-3 p-4 mb-4">
    <div class="row g-3 text-center text-md-start">
        <div class="col-md-3">
            <div class="small text-muted">Order Number</div>
            <div class="fw-bold"><?php echo sanitize($order['order_number']); ?></div>
        </div>
        <div class="col-md-3">
            <div class="small text-muted">Order Date</div>
            <div class="fw-semibold"><?php echo formatDate($order['created_at'], 'M d, Y h:i A'); ?></div>
        </div>
        <div class="col-md-3">
            <div class="small text-muted">Order Status</div>
            <div><span class="badge <?php echo $badgeClass; ?>"><?php echo ucwords(str_replace('_', ' ', $order['order_status'])); ?></span></div>
        </div>
        <div class="col-md-3">
            <div class="small text-muted">Payment</div>
            <div class="fw-semibold text-uppercase">
                <?php echo sanitize($order['payment_method']); ?>
                <span class="badge bg-light text-dark border ms-1"><?php echo ucfirst($order['payment_status']); ?></span>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Left: Timeline & Items -->
    <div class="col-lg-8">
        <!-- Vertical Status Stepper -->
        <div class="card border-0 shadow-sm rounded-3 p-4 mb-4">
            <h5 class="fw-bold mb-3"><i class="fas fa-route me-2 text-danger"></i>Order Status Timeline</h5>
            <?php if ($isCancelled): ?>
                <div class="alert alert-danger mb-0">
                    <i class="fas fa-times-circle me-2"></i>This order was <strong>Cancelled</strong>.
                </div>
            <?php else: ?>
                <div class="ps-2">
                    <?php $idx = 0; foreach ($timelineSteps as $key => [$label, $desc]): ?>
                        <?php
                            $done    = $currentIndex !== false && $idx <= $currentIndex;
                            $current = $currentIndex !== false && $idx === $currentIndex;
                        ?>
                        <div class="d-flex gap-3 pb-3 <?php echo $idx < count($timelineSteps) - 1 ? 'border-start border-2 ms-2 ps-3' : 'ms-2 ps-3'; ?>"
                             style="<?php echo $done ? 'border-color: #dc2626 !important;' : 'border-color: #dee2e6 !important;'; ?>">
                            <div style="margin-left: -26px;">
                                <span class="badge rounded-pill <?php echo $current ? 'bg-danger' : ($done ? 'bg-success' : 'bg-secondary'); ?>" style="width:24px;height:24px;display:inline-flex;align-items:center;justify-content:center;">
                                    <i class="fas <?php echo $done ? 'fa-check' : 'fa-circle'; ?>" style="font-size:.65rem;"></i>
                                </span>
                            </div>
                            <div>
                                <div class="fw-bold <?php echo $current ? 'text-danger' : ($done ? 'text-dark' : 'text-muted'); ?>">
                                    <?php echo $label; ?>
                                    <?php if ($current): ?><span class="badge bg-danger ms-1">Current</span><?php endif; ?>
                                </div>
                                <div class="small text-muted"><?php echo $desc; ?></div>
                            </div>
                        </div>
                        <?php $idx++; endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Order Items Table -->
        <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
            <div class="card-header bg-white py-3">
                <h5 class="fw-bold mb-0"><i class="fas fa-shopping-bag me-2 text-danger"></i>Order Items</h5>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Product</th>
                            <th class="text-center">Qty</th>
                            <th class="text-end">Price</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orderItems as $item): ?>
                            <?php
                                $imgSrc = !empty($item['product_image'])
                                    ? UPLOAD_URL . 'products/' . htmlspecialchars($item['product_image'], ENT_QUOTES, 'UTF-8')
                                    : SITE_URL . '/assets/images/no-product.png';
                            ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-3">
                                        <img src="<?php echo $imgSrc; ?>" alt="<?php echo sanitize($item['product_name']); ?>"
                                             class="rounded bg-light" style="width:52px;height:52px;object-fit:contain;"
                                             onerror="this.src='https://placehold.co/52x52?text=No+Img'">
                                        <div>
                                            <div class="fw-semibold"><?php echo sanitize($item['product_name']); ?></div>
                                            <div class="small text-muted"><?php echo sanitize($item['product_code']); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-center"><?php echo (int)$item['quantity']; ?></td>
                                <td class="text-end"><?php echo formatPrice((float)$item['price']); ?></td>
                                <td class="text-end fw-bold"><?php echo formatPrice((float)$item['subtotal']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light">
                        <tr>
                            <td colspan="3" class="text-end">Subtotal</td>
                            <td class="text-end fw-semibold"><?php echo formatPrice((float)$order['subtotal']); ?></td>
                        </tr>
                        <tr>
                            <td colspan="3" class="text-end">Shipping Fee</td>
                            <td class="text-end fw-semibold"><?php echo formatPrice((float)$order['shipping_fee']); ?></td>
                        </tr>
                        <tr>
                            <td colspan="3" class="text-end fw-bold fs-5">Total</td>
                            <td class="text-end fw-bold fs-5 text-danger"><?php echo formatPrice((float)$order['total']); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- Right: Payment & Delivery Info -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-3 p-4 mb-4">
            <h5 class="fw-bold mb-3"><i class="fas fa-wallet me-2 text-danger"></i>Payment Information</h5>
            <p class="mb-2 small"><strong>Method:</strong> <span class="text-uppercase"><?php echo sanitize($order['payment_method']); ?></span></p>
            <p class="mb-2 small"><strong>Status:</strong> <span class="badge bg-secondary"><?php echo ucfirst($payment['status'] ?? $order['payment_status']); ?></span></p>
            <p class="mb-2 small"><strong>Amount:</strong> <?php echo formatPrice((float)($payment['amount'] ?? $order['total'])); ?></p>
            <?php if (!empty($payment['reference_number'])): ?>
                <p class="mb-2 small"><strong>GCash Reference #:</strong> <?php echo sanitize($payment['reference_number']); ?></p>
            <?php endif; ?>
            <?php if (!empty($payment['proof_image'])): ?>
                <div class="mt-2">
                    <div class="small fw-semibold mb-1">Payment Proof:</div>
                    <a href="<?php echo UPLOAD_URL . 'payments/' . htmlspecialchars($payment['proof_image'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank">
                        <img src="<?php echo UPLOAD_URL . 'payments/' . htmlspecialchars($payment['proof_image'], ENT_QUOTES, 'UTF-8'); ?>"
                             alt="Payment Proof" class="img-fluid rounded border" style="max-height: 180px;">
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <div class="card border-0 shadow-sm rounded-3 p-4">
            <h5 class="fw-bold mb-3"><i class="fas fa-map-marker-alt me-2 text-danger"></i>Delivery Information</h5>
            <p class="mb-1 fw-semibold"><?php echo sanitize($order['shipping_name']); ?></p>
            <p class="mb-2 small text-muted"><i class="fas fa-phone me-1"></i><?php echo sanitize($order['shipping_phone']); ?></p>
            <p class="mb-2 small">
                <?php echo sanitize($order['shipping_address']); ?><br>
                <?php echo sanitize($order['shipping_city']); ?>, <?php echo sanitize($order['shipping_province']); ?>
                <?php echo !empty($order['shipping_zip']) ? ' ' . sanitize($order['shipping_zip']) : ''; ?>
            </p>
            <?php if (!empty($order['notes'])): ?>
                <div class="small bg-light p-2 rounded">
                    <strong>Notes:</strong> <?php echo sanitize($order['notes']); ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
