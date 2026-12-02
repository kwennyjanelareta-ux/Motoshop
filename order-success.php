<?php
require_once __DIR__ . '/config/config.php';

requireLogin();

$orderId = (int)($_GET['order_id'] ?? 0);
$userId  = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = :id AND user_id = :uid LIMIT 1");
$stmt->execute([':id' => $orderId, ':uid' => $userId]);
$order = $stmt->fetch();

if (!$order) {
    flash('Order not found.', 'error');
    redirect(SITE_URL . '/customer/orders.php');
}

$pageTitle = 'Order Placed Successfully';
include __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center my-5">
    <div class="col-md-8 col-lg-6">
        <div class="card border-0 shadow-sm rounded-3 p-5 text-center">
            <div class="mb-3 text-success">
                <i class="fas fa-check-circle fa-5x"></i>
            </div>
            <h2 class="fw-bold mb-2">Order Placed Successfully!</h2>
            <p class="text-muted mb-4">Thank you for shopping with MotoShop. Your order has been received and is being processed.</p>

            <div class="bg-light rounded-3 p-4 text-start mb-4">
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Order Number</span>
                    <span class="fw-bold text-dark"><?php echo sanitize($order['order_number']); ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Order Date</span>
                    <span class="fw-semibold"><?php echo formatDate($order['created_at'], 'M d, Y h:i A'); ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Payment Method</span>
                    <span class="fw-semibold text-uppercase"><?php echo sanitize($order['payment_method']); ?></span>
                </div>
                <div class="d-flex justify-content-between py-2">
                    <span class="text-muted">Total Amount</span>
                    <span class="fw-bold text-danger fs-5"><?php echo formatPrice((float)$order['total']); ?></span>
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-center gap-3">
                <a href="<?php echo SITE_URL; ?>/customer/order-detail.php?id=<?php echo (int)$order['id']; ?>" class="btn btn-danger px-4 py-2 fw-semibold">
                    <i class="fas fa-truck me-2"></i>Track Your Order
                </a>
                <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-outline-dark px-4 py-2">
                    <i class="fas fa-shopping-bag me-2"></i>Continue Shopping
                </a>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
