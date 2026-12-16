<?php
require_once '../../config/config.php';
requireRole(['admin']);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    flash('Invalid order ID.', 'error');
    redirect(SITE_URL . '/admin/orders/index.php');
}

$stmt = $pdo->prepare("
    SELECT o.*, u.name AS account_name, u.email AS account_email, u.phone AS account_phone
    FROM orders o
    LEFT JOIN users u ON u.id = o.user_id
    WHERE o.id = :id
    LIMIT 1
");
$stmt->execute([':id' => $id]);
$order = $stmt->fetch();

if (!$order) {
    flash('Order not found.', 'error');
    redirect(SITE_URL . '/admin/orders/index.php');
}

$itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = :id");
$itemsStmt->execute([':id' => $id]);
$items = $itemsStmt->fetchAll();

$payStmt = $pdo->prepare("
    SELECT p.*, v.name AS verifier_name
    FROM payments p
    LEFT JOIN users v ON v.id = p.verified_by
    WHERE p.order_id = :id
    ORDER BY p.created_at DESC
    LIMIT 1
");
$payStmt->execute([':id' => $id]);
$payment = $payStmt->fetch();

$pageTitle      = 'Order ' . $order['order_number'];
$pageIcon       = 'fas fa-receipt';
$pageBreadcrumb = ['Orders' => SITE_URL . '/admin/orders/index.php', $order['order_number'] => null];

require_once __DIR__ . '/../includes/header.php';

$timelineSteps = [
    'pending'          => 'Pending',
    'confirmed'        => 'Confirmed',
    'processing'       => 'Processing',
    'ready_for_pickup' => 'Ready for Pickup',
    'out_for_delivery' => 'Out for Delivery',
    'completed'        => 'Completed',
];
$stepKeys     = array_keys($timelineSteps);
$currentIndex = array_search($order['order_status'], $stepKeys, true);
?>

<!-- Status Timeline -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <?php if ($order['order_status'] === 'cancelled'): ?>
            <div class="alert alert-danger mb-0 d-flex align-items-center">
                <i class="fas fa-ban fa-lg me-2"></i>
                <div><strong>Order Cancelled</strong> — Last updated <?= formatDate($order['updated_at'], 'M d, Y h:i A') ?></div>
            </div>
        <?php else: ?>
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <?php foreach ($stepKeys as $idx => $key): ?>
                    <?php
                    $done = ($currentIndex !== false && $idx <= $currentIndex);
                    $cls  = $done ? 'bg-danger text-white' : 'bg-light text-muted border';
                    ?>
                    <div class="text-center flex-fill">
                        <div class="rounded-pill px-3 py-2 small fw-semibold <?= $cls ?>">
                            <?= $done ? '<i class="fas fa-check me-1"></i>' : '' ?><?= $timelineSteps[$key] ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-3">
    <!-- Order Info Box -->
    <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold"><i class="fas fa-info-circle text-danger me-2"></i>Order Information</div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr><th width="40%">Order Number:</th><td class="fw-bold"><?= sanitize($order['order_number']) ?></td></tr>
                    <tr><th>Date Placed:</th><td><?= formatDate($order['created_at'], 'M d, Y h:i A') ?></td></tr>
                    <tr><th>Customer Account:</th><td><?= sanitize($order['account_name'] ?? 'Guest') ?> <?= !empty($order['account_email']) ? '(' . sanitize($order['account_email']) . ')' : '' ?></td></tr>
                    <tr><th>Payment Method:</th><td class="text-uppercase fw-semibold"><?= sanitize($order['payment_method']) ?></td></tr>
                    <tr><th>Payment Status:</th><td><span class="badge bg-<?= $order['payment_status'] === 'paid' ? 'success' : ($order['payment_status'] === 'failed' ? 'danger' : 'warning text-dark') ?>"><?= sanitize(ucfirst($order['payment_status'])) ?></span></td></tr>
                    <tr><th>Order Status:</th><td><span class="badge bg-dark"><?= sanitize(ucwords(str_replace('_', ' ', $order['order_status']))) ?></span></td></tr>
                    <?php if (!empty($order['notes'])): ?>
                        <tr><th>Notes:</th><td><?= sanitize($order['notes']) ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>

    <!-- Shipping Info Box -->
    <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold"><i class="fas fa-shipping-fast text-danger me-2"></i>Shipping Information</div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr><th width="35%">Recipient:</th><td class="fw-semibold"><?= sanitize($order['shipping_name']) ?></td></tr>
                    <tr><th>Phone:</th><td><?= sanitize($order['shipping_phone']) ?></td></tr>
                    <tr><th>Address:</th><td><?= sanitize($order['shipping_address']) ?></td></tr>
                    <tr><th>City / Province:</th><td><?= sanitize($order['shipping_city'] . ', ' . $order['shipping_province']) ?></td></tr>
                    <tr><th>ZIP Code:</th><td><?= sanitize($order['shipping_zip'] ?? '—') ?></td></tr>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Order Items -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white fw-bold"><i class="fas fa-list text-danger me-2"></i>Order Items</div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Image</th>
                    <th>Product</th>
                    <th>Code</th>
                    <th>Price</th>
                    <th>Qty</th>
                    <th class="text-end">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <?php if (!empty($item['product_image'])): ?>
                                <img src="<?= UPLOAD_URL . 'products/' . urlencode($item['product_image']) ?>"
                                     alt="" class="rounded border" style="width:45px;height:45px;object-fit:cover;">
                            <?php else: ?>
                                <div class="bg-light border rounded d-flex align-items-center justify-content-center text-muted" style="width:45px;height:45px;">
                                    <i class="fas fa-box"></i>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="fw-semibold"><?= sanitize($item['product_name']) ?></td>
                        <td><code><?= sanitize($item['product_code']) ?></code></td>
                        <td><?= formatPrice((float)$item['price']) ?></td>
                        <td><?= (int)$item['quantity'] ?></td>
                        <td class="text-end fw-semibold"><?= formatPrice((float)$item['subtotal']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light">
                <tr><td colspan="5" class="text-end">Subtotal:</td><td class="text-end"><?= formatPrice((float)$order['subtotal']) ?></td></tr>
                <tr><td colspan="5" class="text-end">Shipping Fee:</td><td class="text-end"><?= formatPrice((float)$order['shipping_fee']) ?></td></tr>
                <?php if ((float)$order['discount'] > 0): ?>
                    <tr><td colspan="5" class="text-end text-success">Discount:</td><td class="text-end text-success">-<?= formatPrice((float)$order['discount']) ?></td></tr>
                <?php endif; ?>
                <tr><th colspan="5" class="text-end fs-5">Total:</th><th class="text-end fs-5 text-danger"><?= formatPrice((float)$order['total']) ?></th></tr>
            </tfoot>
        </table>
    </div>
</div>

<div class="row g-3">
    <!-- Payment Verification (GCash) -->
    <?php if ($order['payment_method'] === 'gcash' || $payment): ?>
        <div class="col-md-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-bold"><i class="fas fa-mobile-alt text-danger me-2"></i>GCash Payment Details</div>
                <div class="card-body">
                    <?php if (!$payment): ?>
                        <p class="text-muted mb-0">No payment proof uploaded yet.</p>
                    <?php else: ?>
                        <p class="mb-1"><strong>Amount:</strong> <?= formatPrice((float)$payment['amount']) ?></p>
                        <p class="mb-1"><strong>Reference #:</strong> <code><?= sanitize($payment['reference_number'] ?? 'N/A') ?></code></p>
                        <p class="mb-3">
                            <strong>Status:</strong>
                            <span class="badge bg-<?= $payment['status'] === 'verified' ? 'success' : ($payment['status'] === 'rejected' ? 'danger' : 'warning text-dark') ?>">
                                <?= sanitize(ucfirst($payment['status'])) ?>
                            </span>
                            <?php if (!empty($payment['verifier_name'])): ?>
                                <small class="text-muted ms-1">by <?= sanitize($payment['verifier_name']) ?> (<?= formatDate($payment['verified_at'], 'M d, Y h:i A') ?>)</small>
                            <?php endif; ?>
                        </p>

                        <?php if (!empty($payment['proof_image'])): ?>
                            <div class="mb-3">
                                <a href="<?= UPLOAD_URL . 'payments/' . urlencode($payment['proof_image']) ?>" target="_blank">
                                    <img src="<?= UPLOAD_URL . 'payments/' . urlencode($payment['proof_image']) ?>"
                                         alt="Payment Proof" class="img-thumbnail" style="max-height:240px;">
                                </a>
                            </div>
                        <?php endif; ?>

                        <?php if ($payment['status'] === 'pending'): ?>
                            <div class="d-flex gap-2">
                                <form method="POST" action="<?= SITE_URL ?>/admin/orders/verify-payment.php">
                                    <?php csrfField(); ?>
                                    <input type="hidden" name="payment_id" value="<?= (int)$payment['id'] ?>">
                                    <input type="hidden" name="action" value="verify">
                                    <button type="submit" class="btn btn-success btn-sm">
                                        <i class="fas fa-check me-1"></i> Verify Payment
                                    </button>
                                </form>
                                <form method="POST" action="<?= SITE_URL ?>/admin/orders/verify-payment.php">
                                    <?php csrfField(); ?>
                                    <input type="hidden" name="payment_id" value="<?= (int)$payment['id'] ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <button type="submit" class="btn btn-outline-danger btn-sm"
                                            onclick="return confirm('Reject this payment?')">
                                        <i class="fas fa-times me-1"></i> Reject
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Order Status Update -->
    <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold"><i class="fas fa-sync-alt text-danger me-2"></i>Update Order Status</div>
            <div class="card-body">
                <form method="POST" action="<?= SITE_URL ?>/admin/orders/update-status.php" class="mb-3">
                    <?php csrfField(); ?>
                    <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">New Status</label>
                        <select name="order_status" class="form-select">
                            <?php foreach (['pending', 'confirmed', 'processing', 'ready_for_pickup', 'out_for_delivery', 'completed', 'cancelled'] as $st): ?>
                                <option value="<?= $st ?>" <?= $order['order_status'] === $st ? 'selected' : '' ?>>
                                    <?= ucwords(str_replace('_', ' ', $st)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-danger"><i class="fas fa-save me-1"></i> Update Status</button>
                </form>

                <?php if ($order['order_status'] !== 'cancelled' && $order['order_status'] !== 'completed'): ?>
                    <hr>
                    <form method="POST" action="<?= SITE_URL ?>/admin/orders/update-status.php">
                        <?php csrfField(); ?>
                        <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                        <input type="hidden" name="order_status" value="cancelled">
                        <button type="submit" class="btn btn-outline-danger btn-sm"
                                onclick="return confirm('Cancel this order and restore product stock?')">
                            <i class="fas fa-ban me-1"></i> Cancel Order &amp; Restore Stock
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="d-flex justify-content-end gap-2 mb-3 no-print">
    <button type="button" onclick="window.print()" class="btn btn-dark btn-sm">
        <i class="fas fa-print me-1"></i> Print Order / Invoice
    </button>
    <a href="<?= SITE_URL ?>/admin/orders/index.php" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-1"></i> Back to Orders
    </a>
</div>
<style>
@media print {
    .admin-sidebar, .admin-topbar, .no-print, form, .breadcrumb { display: none !important; }
    .admin-main { margin-left: 0 !important; padding: 0 !important; }
}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
