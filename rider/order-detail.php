<?php
$pageTitle = 'Delivery Details';
$pageIcon  = 'fas fa-box-open';
require_once __DIR__ . '/includes/header.php';

$riderId = (int)$_SESSION['user_id'];
$orderId = (int)($_GET['id'] ?? 0);

// Handle Rider Actions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf   = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';
    $oid    = (int)($_POST['order_id'] ?? 0);

    if (!verifyCSRFToken($csrf)) {
        flash('Invalid security token.', 'error');
        redirect(SITE_URL . '/rider/order-detail.php?id=' . $oid);
    }

    $chkStmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $chkStmt->execute([$oid]);
    $ordRow = $chkStmt->fetch();

    if (!$ordRow) {
        flash('Order not found.', 'error');
        redirect(SITE_URL . '/rider/deliveries.php');
    }

    if ($action === 'start_delivery') {
        $upd = $pdo->prepare("UPDATE orders SET rider_id = ?, order_status = 'out_for_delivery', updated_at = NOW() WHERE id = ?");
        $upd->execute([$riderId, $oid]);

        logActivity($pdo, $riderId, 'rider_pickup', 'Rider picked up order ' . $ordRow['order_number'] . ' for delivery');
        if (!empty($ordRow['user_id'])) {
            sendNotification($pdo, (int)$ordRow['user_id'], 'Order Out for Delivery', 'Your order #' . $ordRow['order_number'] . ' is now out for delivery!', 'order');
        }
        sendOrderStatusEmail($pdo, $oid, 'out_for_delivery', 'Your rider has picked up your order and is on the way.');
        flash('Order #' . $ordRow['order_number'] . ' is now Out for Delivery.', 'success');
        redirect(SITE_URL . '/rider/order-detail.php?id=' . $oid);
    }

    if ($action === 'complete_delivery') {
        try {
            $pdo->beginTransaction();

            $isCod = $ordRow['payment_method'] === 'cod';
            if ($isCod) {
                $upd = $pdo->prepare("UPDATE orders SET rider_id = ?, order_status = 'completed', payment_status = 'paid', updated_at = NOW() WHERE id = ?");
                $upd->execute([$riderId, $oid]);

                $payUpd = $pdo->prepare("UPDATE payments SET status = 'verified', verified_by = ?, verified_at = NOW(), notes = 'COD collected by rider' WHERE order_id = ?");
                $payUpd->execute([$riderId, $oid]);
            } else {
                $upd = $pdo->prepare("UPDATE orders SET rider_id = ?, order_status = 'completed', updated_at = NOW() WHERE id = ?");
                $upd->execute([$riderId, $oid]);
            }

            $pdo->commit();

            logActivity($pdo, $riderId, 'rider_complete', 'Rider completed delivery for order ' . $ordRow['order_number'] . ($isCod ? ' (COD Collected: ' . formatPrice((float)$ordRow['total']) . ')' : ''));
            if (!empty($ordRow['user_id'])) {
                sendNotification($pdo, (int)$ordRow['user_id'], 'Order Delivered', 'Your order #' . $ordRow['order_number'] . ' has been delivered. Thank you!', 'order');
            }
            sendOrderStatusEmail($pdo, $oid, 'completed', $isCod ? 'Your COD payment has been received and your order is complete.' : 'Your order has been delivered.');
            $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll();
            foreach ($admins as $adm) {
                sendNotification($pdo, (int)$adm['id'], 'Order Delivered #' . $ordRow['order_number'], 'Rider completed delivery' . ($isCod ? ' & collected COD ' . formatPrice((float)$ordRow['total']) : '') . '.', 'order');
            }

            flash('Delivery completed!' . ($isCod ? ' COD payment marked as Paid.' : ''), 'success');
            redirect(SITE_URL . '/rider/order-detail.php?id=' . $oid);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('Failed to update delivery status.', 'error');
            redirect(SITE_URL . '/rider/order-detail.php?id=' . $oid);
        }
    }
}

$stmt = $pdo->prepare("SELECT o.*, u.name AS customer_name, u.email AS customer_email FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ? LIMIT 1");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    echo '<div class="alert alert-danger">Order not found.</div>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
$itemsStmt->execute([$orderId]);
$items = $itemsStmt->fetchAll();

$isCod = $order['payment_method'] === 'cod';
?>

<div class="mb-3">
    <a href="<?php echo SITE_URL; ?>/rider/deliveries.php" class="btn btn-sm btn-outline-dark">
        <i class="fas fa-arrow-left me-1"></i>Back to Deliveries
    </a>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-dark text-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">Order #<?php echo sanitize($order['order_number']); ?></h6>
                <span class="badge bg-danger"><?php echo ucwords(str_replace('_', ' ', $order['order_status'])); ?></span>
            </div>
            <div class="card-body">
                <h6 class="fw-bold mb-2"><i class="fas fa-map-marker-alt text-danger me-2"></i>Delivery Information</h6>
                <p class="mb-1"><strong>Recipient:</strong> <?php echo sanitize($order['shipping_name']); ?></p>
                <p class="mb-1">
                    <strong>Phone:</strong>
                    <a href="tel:<?php echo sanitize($order['shipping_phone']); ?>" class="text-danger fw-semibold text-decoration-none">
                        <i class="fas fa-phone me-1"></i><?php echo sanitize($order['shipping_phone']); ?>
                    </a>
                </p>
                <p class="mb-1"><strong>Address:</strong> <?php echo sanitize($order['shipping_address'] . ', ' . $order['shipping_city'] . ', ' . $order['shipping_province'] . ' ' . $order['shipping_zip']); ?></p>
                <?php if (!empty($order['notes'])): ?>
                    <p class="mb-0 text-muted small mt-2"><strong>Notes:</strong> <?php echo sanitize($order['notes']); ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold"><i class="fas fa-boxes text-danger me-2"></i>Items to Deliver</h6>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Product</th>
                            <th class="text-center">Qty</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?php echo sanitize($item['product_name']); ?></div>
                                    <small class="text-muted"><?php echo sanitize($item['product_code']); ?></small>
                                </td>
                                <td class="text-center fw-bold"><?php echo (int)$item['quantity']; ?></td>
                                <td class="text-end"><?php echo formatPrice((float)$item['subtotal']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-dark text-white py-3">
                <h6 class="mb-0 fw-bold"><i class="fas fa-hand-holding-usd text-danger me-2"></i>COD / Payment Summary</h6>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Payment Method</span>
                    <span class="badge <?php echo $isCod ? 'bg-warning text-dark' : 'bg-info text-dark'; ?>"><?php echo strtoupper($order['payment_method']); ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Payment Status</span>
                    <span class="badge <?php echo $order['payment_status'] === 'paid' ? 'bg-success' : 'bg-secondary'; ?>"><?php echo ucfirst($order['payment_status']); ?></span>
                </div>
                <hr>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="fw-bold fs-5">Amount to Collect:</span>
                    <?php if ($isCod && $order['payment_status'] !== 'paid'): ?>
                        <span class="fw-bold fs-4 text-danger"><?php echo formatPrice((float)$order['total']); ?></span>
                    <?php else: ?>
                        <span class="fw-bold fs-5 text-success">₱0.00 (Paid)</span>
                    <?php endif; ?>
                </div>

                <?php if (in_array($order['order_status'], ['confirmed', 'processing', 'ready_for_pickup'], true)): ?>
                    <form method="POST" class="d-grid mb-2">
                        <?php csrfField(); ?>
                        <input type="hidden" name="order_id" value="<?php echo (int)$order['id']; ?>">
                        <input type="hidden" name="action" value="start_delivery">
                        <button type="submit" class="btn btn-dark btn-lg">
                            <i class="fas fa-motorcycle me-2"></i>Pick Up &amp; Start Delivery
                        </button>
                    </form>
                <?php endif; ?>

                <?php if (in_array($order['order_status'], ['confirmed', 'processing', 'ready_for_pickup', 'out_for_delivery'], true)): ?>
                    <form method="POST" class="d-grid" onsubmit="return confirm('Confirm that items are delivered<?php echo $isCod ? ' and COD cash (' . formatPrice((float)$order['total']) . ') has been collected' : ''; ?>?');">
                        <?php csrfField(); ?>
                        <input type="hidden" name="order_id" value="<?php echo (int)$order['id']; ?>">
                        <input type="hidden" name="action" value="complete_delivery">
                        <button type="submit" class="btn btn-success btn-lg">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo $isCod ? 'Confirm COD Collected & Complete' : 'Mark as Delivered'; ?>
                        </button>
                    </form>
                <?php elseif ($order['order_status'] === 'completed'): ?>
                    <div class="alert alert-success mb-0 text-center">
                        <i class="fas fa-check-circle me-1"></i>Delivery Completed &amp; Settled
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
