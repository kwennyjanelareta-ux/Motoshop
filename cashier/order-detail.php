<?php
/**
 * Cashier Order Detail
 * cashier/order-detail.php
 */
require_once __DIR__ . '/../config/config.php';
requireRole(['admin', 'cashier']);

$id         = (int)($_GET['id'] ?? 0);
$cashier_id = (int)$_SESSION['user_id'];

if ($id <= 0) {
    flash('Invalid order ID.', 'error');
    redirect(SITE_URL . '/cashier/orders.php');
}

// ─── Handle Status Update (No payment verification for cashier) ───────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_status'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid security token.', 'error');
        redirect(SITE_URL . '/cashier/order-detail.php?id=' . $id);
    }

    $new_status = sanitize($_POST['new_status']);
    $allowed_transitions = [
        'pending'          => ['confirmed'],
        'confirmed'        => ['processing'],
        'processing'       => ['ready_for_pickup', 'out_for_delivery'],
        'ready_for_pickup' => ['completed'],
        'out_for_delivery' => ['completed'],
    ];

    try {
        $stmt = $pdo->prepare("SELECT id, order_number, order_status, user_id FROM orders WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $ord = $stmt->fetch();

        if ($ord && isset($allowed_transitions[$ord['order_status']]) && in_array($new_status, $allowed_transitions[$ord['order_status']], true)) {
            $pdo->prepare("UPDATE orders SET order_status = :status, updated_at = NOW() WHERE id = :id")
                ->execute([':status' => $new_status, ':id' => $id]);

            logActivity($pdo, $cashier_id, 'order_status', "Updated order #{$ord['order_number']} from {$ord['order_status']} to {$new_status}");
            if (!empty($ord['user_id'])) {
                $label = ucwords(str_replace('_', ' ', $new_status));
                sendNotification($pdo, (int)$ord['user_id'], "Order #{$ord['order_number']} Updated", "Your order status is now: {$label}.", 'order');
            }
            sendOrderStatusEmail($pdo, $id, $new_status);
            flash("Order status updated to " . ucwords(str_replace('_', ' ', $new_status)) . ".");
        } else {
            flash('Invalid order status transition.', 'error');
        }
    } catch (PDOException $e) {
        flash('Failed to update order status.', 'error');
    }
    redirect(SITE_URL . '/cashier/order-detail.php?id=' . $id);
}

try {
    $stmt = $pdo->prepare(
        "SELECT o.*, u.name AS customer_account_name, u.email AS customer_email
           FROM orders o
           LEFT JOIN users u ON u.id = o.user_id
          WHERE o.id = :id
          LIMIT 1"
    );
    $stmt->execute([':id' => $id]);
    $order = $stmt->fetch();

    if (!$order) {
        flash('Order not found.', 'error');
        redirect(SITE_URL . '/cashier/orders.php');
    }

    $itemStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = :oid ORDER BY id ASC");
    $itemStmt->execute([':oid' => $id]);
    $items = $itemStmt->fetchAll();

    $payStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id = :oid ORDER BY created_at DESC LIMIT 1");
    $payStmt->execute([':oid' => $id]);
    $payment = $payStmt->fetch();
} catch (PDOException $e) {
    flash('Failed to load order details.', 'error');
    redirect(SITE_URL . '/cashier/orders.php');
}

$pageTitle = 'Order ' . $order['order_number'];
require_once __DIR__ . '/includes/header.php';
renderFlash();

$ordBadge = match ($order['order_status']) {
    'pending'          => 'bg-warning text-dark',
    'confirmed'        => 'bg-info text-dark',
    'processing'       => 'bg-primary',
    'ready_for_pickup' => 'bg-success',
    'out_for_delivery' => 'bg-info text-dark',
    'completed'        => 'bg-success',
    'cancelled'        => 'bg-danger',
    default            => 'bg-secondary',
};
$payBadge = match ($order['payment_status']) {
    'paid'   => 'bg-success',
    'failed' => 'bg-danger',
    default  => 'bg-warning text-dark',
};
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <a href="<?= SITE_URL ?>/cashier/orders.php" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-arrow-left me-1"></i>Back to Orders
    </a>
    <div class="d-flex gap-2">
        <?php if ($order['order_status'] === 'pending'): ?>
        <form method="POST">
            <?php csrfField(); ?>
            <input type="hidden" name="new_status" value="confirmed">
            <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-check me-1"></i>Confirm Order</button>
        </form>
        <?php elseif ($order['order_status'] === 'confirmed'): ?>
        <form method="POST">
            <?php csrfField(); ?>
            <input type="hidden" name="new_status" value="processing">
            <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-cog me-1"></i>Mark Processing</button>
        </form>
        <?php elseif ($order['order_status'] === 'processing'): ?>
        <form method="POST">
            <?php csrfField(); ?>
            <input type="hidden" name="new_status" value="ready_for_pickup">
            <button type="submit" class="btn btn-sm btn-warning text-dark"><i class="fas fa-box me-1"></i>Mark Ready for Pickup</button>
        </form>
        <form method="POST">
            <?php csrfField(); ?>
            <input type="hidden" name="new_status" value="out_for_delivery">
            <button type="submit" class="btn btn-sm btn-info text-dark"><i class="fas fa-truck me-1"></i>Out for Delivery</button>
        </form>
        <?php elseif (in_array($order['order_status'], ['ready_for_pickup', 'out_for_delivery'], true)): ?>
        <form method="POST">
            <?php csrfField(); ?>
            <input type="hidden" name="new_status" value="completed">
            <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-check-double me-1"></i>Mark Completed</button>
        </form>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4">
    <!-- Order & Shipping Info -->
    <div class="col-lg-4">
        <div class="card-dark mb-4">
            <div class="card-header"><i class="fas fa-info-circle me-2" style="color:var(--accent)"></i>Order Information</div>
            <div class="p-3" style="font-size:.9rem;">
                <div class="mb-2"><span style="color:var(--text-muted-custom)">Order #:</span> <code style="color:#ffd166"><?= htmlspecialchars($order['order_number']) ?></code></div>
                <div class="mb-2"><span style="color:var(--text-muted-custom)">Order Status:</span> <span class="badge <?= $ordBadge ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $order['order_status']))) ?></span></div>
                <div class="mb-2"><span style="color:var(--text-muted-custom)">Payment Method:</span> <span class="badge bg-secondary text-uppercase"><?= htmlspecialchars($order['payment_method']) ?></span></div>
                <div class="mb-2"><span style="color:var(--text-muted-custom)">Payment Status:</span> <span class="badge <?= $payBadge ?>"><?= htmlspecialchars(ucfirst($order['payment_status'])) ?></span></div>
                <div class="mb-0"><span style="color:var(--text-muted-custom)">Placed On:</span> <?= date('M d, Y h:i A', strtotime($order['created_at'])) ?></div>
            </div>
        </div>

        <div class="card-dark mb-4">
            <div class="card-header"><i class="fas fa-shipping-fast me-2" style="color:var(--accent)"></i>Shipping Information</div>
            <div class="p-3" style="font-size:.9rem;">
                <div class="fw-semibold text-white mb-1"><?= htmlspecialchars($order['shipping_name']) ?></div>
                <div class="mb-1"><i class="fas fa-phone me-2 text-muted"></i><?= htmlspecialchars($order['shipping_phone']) ?></div>
                <?php if (!empty($order['customer_email'])): ?>
                <div class="mb-1"><i class="fas fa-envelope me-2 text-muted"></i><?= htmlspecialchars($order['customer_email']) ?></div>
                <?php endif; ?>
                <div class="mt-2" style="color:var(--text-muted-custom)">
                    <?= htmlspecialchars($order['shipping_address']) ?><br>
                    <?= htmlspecialchars($order['shipping_city']) ?>, <?= htmlspecialchars($order['shipping_province']) ?>
                    <?= !empty($order['shipping_zip']) ? ' ' . htmlspecialchars($order['shipping_zip']) : '' ?>
                </div>
                <?php if (!empty($order['notes'])): ?>
                <div class="mt-2 pt-2 border-top" style="border-color:var(--border-color)!important;">
                    <small style="color:var(--text-muted-custom)">Notes:</small> <?= htmlspecialchars($order['notes']) ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($payment): ?>
        <div class="card-dark">
            <div class="card-header"><i class="fas fa-credit-card me-2" style="color:var(--accent)"></i>Payment Details (Read-Only)</div>
            <div class="p-3" style="font-size:.9rem;">
                <div class="mb-1"><span style="color:var(--text-muted-custom)">Method:</span> <?= htmlspecialchars(strtoupper($payment['payment_method'])) ?></div>
                <div class="mb-1"><span style="color:var(--text-muted-custom)">Amount:</span> <?= formatPrice((float)$payment['amount']) ?></div>
                <?php if (!empty($payment['reference_number'])): ?>
                <div class="mb-1"><span style="color:var(--text-muted-custom)">Reference #:</span> <code><?= htmlspecialchars($payment['reference_number']) ?></code></div>
                <?php endif; ?>
                <div class="mb-2"><span style="color:var(--text-muted-custom)">Verification:</span> <span class="badge bg-secondary"><?= htmlspecialchars(ucfirst($payment['status'])) ?></span></div>
                <?php if ($payment['status'] === 'pending' && $order['payment_method'] === 'gcash'): ?>
                <div class="alert alert-dark-info py-2 px-2 mb-0" style="font-size:.78rem;">
                    <i class="fas fa-lock me-1"></i>GCash payment verification must be done by an Admin.
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Order Items -->
    <div class="col-lg-8">
        <div class="card-dark">
            <div class="card-header"><i class="fas fa-list me-2" style="color:var(--accent)"></i>Order Items</div>
            <div class="table-responsive">
                <table class="table table-dark-custom mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Product</th>
                            <th class="text-center">Qty</th>
                            <th class="text-end">Price</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($item['product_code']) ?></code></td>
                            <td><?= htmlspecialchars($item['product_name']) ?></td>
                            <td class="text-center"><?= (int)$item['quantity'] ?></td>
                            <td class="text-end"><?= formatPrice((float)$item['price']) ?></td>
                            <td class="text-end fw-semibold"><?= formatPrice((float)$item['subtotal']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top" style="border-color:var(--border-color)!important;">
                <div class="row justify-content-end">
                    <div class="col-sm-6">
                        <div class="d-flex justify-content-between py-1">
                            <span style="color:var(--text-muted-custom)">Subtotal</span>
                            <span><?= formatPrice((float)$order['subtotal']) ?></span>
                        </div>
                        <div class="d-flex justify-content-between py-1">
                            <span style="color:var(--text-muted-custom)">Shipping Fee</span>
                            <span><?= formatPrice((float)$order['shipping_fee']) ?></span>
                        </div>
                        <?php if ((float)$order['discount'] > 0): ?>
                        <div class="d-flex justify-content-between py-1">
                            <span style="color:var(--text-muted-custom)">Discount</span>
                            <span style="color:#ffc107">-<?= formatPrice((float)$order['discount']) ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="d-flex justify-content-between py-2 mt-2 border-top" style="border-color:var(--border-color)!important; font-size:1.15rem; font-weight:700;">
                            <span>Total</span>
                            <span style="color:var(--accent)"><?= formatPrice((float)$order['total']) ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
