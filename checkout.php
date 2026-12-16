<?php
require_once __DIR__ . '/config/config.php';

requireLogin();
requireRole([ROLE_CUSTOMER]);

$userId      = (int)$_SESSION['user_id'];
$currentUser = getCurrentUser($pdo);
$settings    = getSettings($pdo);

// Fetch user's cart
$cartStmt = $pdo->prepare("SELECT id FROM carts WHERE user_id = ? LIMIT 1");
$cartStmt->execute([$userId]);
$cartId = (int)$cartStmt->fetchColumn();

// Support checking out only selected cart items (?items=1,2,3)
$selectedParam = trim($_POST['selected_items'] ?? $_GET['items'] ?? '');
$selectedIds   = array_values(array_filter(array_map('intval', explode(',', $selectedParam))));

$cartItems = [];
if ($cartId > 0) {
    if (!empty($selectedIds)) {
        $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
        $itemsStmt = $pdo->prepare(
            "SELECT ci.id AS cart_item_id, ci.product_id, ci.quantity, ci.price,
                    p.name, p.product_code, p.image, p.stock, p.status
             FROM cart_items ci
             JOIN products p ON p.id = ci.product_id
             WHERE ci.cart_id = ? AND ci.id IN ($placeholders)"
        );
        $itemsStmt->execute(array_merge([$cartId], $selectedIds));
    } else {
        $itemsStmt = $pdo->prepare(
            "SELECT ci.id AS cart_item_id, ci.product_id, ci.quantity, ci.price,
                    p.name, p.product_code, p.image, p.stock, p.status
             FROM cart_items ci
             JOIN products p ON p.id = ci.product_id
             WHERE ci.cart_id = ?"
        );
        $itemsStmt->execute([$cartId]);
    }
    $cartItems = $itemsStmt->fetchAll();
}

if (empty($cartItems)) {
    flash('Your cart is empty. Add items before checking out.', 'warning');
    redirect(SITE_URL . '/cart.php');
}

$subtotal = 0.0;
foreach ($cartItems as $ci) {
    $subtotal += (float)$ci['price'] * (int)$ci['quantity'];
}
$baseShipping = (float)($settings['shipping_fee'] ?? 150);
$shippingFee  = $subtotal > 5000 ? 0.0 : $baseShipping;
$total        = $subtotal + $shippingFee;

$errors = [];
$form = [
    'shipping_name'     => $currentUser['name'] ?? '',
    'shipping_phone'    => $currentUser['phone'] ?? '',
    'shipping_address'  => $currentUser['address'] ?? '',
    'shipping_city'     => '',
    'shipping_province' => '',
    'shipping_zip'      => '',
    'notes'             => '',
    'payment_method'    => 'cod',
    'reference_number'  => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    foreach (array_keys($form) as $k) {
        $form[$k] = trim($_POST[$k] ?? $form[$k]);
    }

    if (!verifyCSRFToken($csrf)) {
        $errors[] = 'Invalid security token. Please try again.';
    }
    if ($form['shipping_name'] === '')     $errors[] = 'Recipient name is required.';
    if ($form['shipping_phone'] === '')    $errors[] = 'Phone number is required.';
    if ($form['shipping_address'] === '')  $errors[] = 'Street address is required.';
    if ($form['shipping_city'] === '')     $errors[] = 'City is required.';
    if ($form['shipping_province'] === '') $errors[] = 'Province is required.';
    if (!in_array($form['payment_method'], ['gcash', 'cod'], true)) {
        $errors[] = 'Please select a valid payment method.';
    }

    // Verify stock availability (a stricter, locked check runs inside the transaction)
    foreach ($cartItems as $ci) {
        if ($ci['status'] !== 'active' || (int)$ci['stock'] < (int)$ci['quantity']) {
            $errors[] = 'Insufficient stock for "' . $ci['name'] . '" (Available: ' . (int)$ci['stock'] . ').';
        }
    }

    $proofFilename = null;
    if (empty($errors) && $form['payment_method'] === 'gcash') {
        if (empty($_FILES['payment_proof']['name'])) {
            $errors[] = 'Please upload your GCash payment proof screenshot.';
        } else {
            $upload = uploadImage($_FILES['payment_proof'], 'payments');
            if (!$upload['success']) {
                $errors[] = 'Payment proof upload failed: ' . $upload['error'];
            } else {
                $proofFilename = $upload['filename'];
            }
        }
    }

    if (empty($errors)) {
        $orderNumber = generateOrderNumber();
        try {
            $pdo->beginTransaction();

            // Lock the products and re-check stock inside the transaction so two
            // concurrent checkouts cannot oversell the same item.
            $lockStmt = $pdo->prepare("SELECT id, stock, status FROM products WHERE id = :id FOR UPDATE");
            foreach ($cartItems as $ci) {
                $lockStmt->execute([':id' => (int)$ci['product_id']]);
                $locked = $lockStmt->fetch();
                if (!$locked || $locked['status'] !== 'active' || (int)$locked['stock'] < (int)$ci['quantity']) {
                    throw new RuntimeException('Insufficient stock for "' . $ci['name'] . '".');
                }
            }

            $orderStmt = $pdo->prepare(
                "INSERT INTO orders (
                    order_number, user_id, subtotal, shipping_fee, discount, tax, total,
                    payment_method, payment_status, order_status,
                    shipping_name, shipping_phone, shipping_address, shipping_city, shipping_province, shipping_zip, notes,
                    created_at, updated_at
                ) VALUES (
                    :order_number, :user_id, :subtotal, :shipping_fee, 0.00, 0.00, :total,
                    :payment_method, 'pending', 'pending',
                    :shipping_name, :shipping_phone, :shipping_address, :shipping_city, :shipping_province, :shipping_zip, :notes,
                    NOW(), NOW()
                )"
            );
            $orderStmt->execute([
                ':order_number'      => $orderNumber,
                ':user_id'           => $userId,
                ':subtotal'          => $subtotal,
                ':shipping_fee'      => $shippingFee,
                ':total'             => $total,
                ':payment_method'    => $form['payment_method'],
                ':shipping_name'     => $form['shipping_name'],
                ':shipping_phone'    => $form['shipping_phone'],
                ':shipping_address'  => $form['shipping_address'],
                ':shipping_city'     => $form['shipping_city'],
                ':shipping_province' => $form['shipping_province'],
                ':shipping_zip'      => $form['shipping_zip'],
                ':notes'             => $form['notes'],
            ]);
            $orderId = (int)$pdo->lastInsertId();

            $oiStmt = $pdo->prepare(
                "INSERT INTO order_items (order_id, product_id, product_name, product_code, product_image, quantity, price, subtotal)
                 VALUES (:order_id, :product_id, :product_name, :product_code, :product_image, :quantity, :price, :subtotal)"
            );
            foreach ($cartItems as $ci) {
                $lineSub = (float)$ci['price'] * (int)$ci['quantity'];
                $oiStmt->execute([
                    ':order_id'      => $orderId,
                    ':product_id'    => (int)$ci['product_id'],
                    ':product_name'  => $ci['name'],
                    ':product_code'  => $ci['product_code'],
                    ':product_image' => $ci['image'],
                    ':quantity'      => (int)$ci['quantity'],
                    ':price'         => (float)$ci['price'],
                    ':subtotal'      => $lineSub,
                ]);
            }

            $payStmt = $pdo->prepare(
                "INSERT INTO payments (order_id, payment_method, amount, reference_number, proof_image, status, created_at)
                 VALUES (:order_id, :method, :amount, :ref, :proof, 'pending', NOW())"
            );
            $payStmt->execute([
                ':order_id' => $orderId,
                ':method'   => $form['payment_method'],
                ':amount'   => $total,
                ':ref'      => $form['payment_method'] === 'gcash' ? ($form['reference_number'] ?: null) : null,
                ':proof'    => $proofFilename,
            ]);

            // Update inventory before committing so stock and the order commit together.
            foreach ($cartItems as $ci) {
                $updated = updateInventory(
                    $pdo,
                    (int)$ci['product_id'],
                    'out',
                    (int)$ci['quantity'],
                    'order',
                    $orderId,
                    'Order #' . $orderNumber,
                    $userId
                );
                if (!$updated) {
                    throw new RuntimeException('Unable to update inventory for "' . $ci['name'] . '".');
                }
            }

            // Remove only the checked-out cart items
            $checkedOutItemIds = array_map(static fn($ci) => (int)$ci['cart_item_id'], $cartItems);
            if (!empty($checkedOutItemIds)) {
                $delPlaceholders = implode(',', array_fill(0, count($checkedOutItemIds), '?'));
                $pdo->prepare("DELETE FROM cart_items WHERE cart_id = ? AND id IN ($delPlaceholders)")
                    ->execute(array_merge([$cartId], $checkedOutItemIds));
            }

            $pdo->commit();

            logActivity($pdo, $userId, 'place_order', 'Placed order ' . $orderNumber);

            // Notify customer & all active admins
            sendNotification(
                $pdo,
                $userId,
                'Order Placed #' . $orderNumber,
                'Your order (' . formatPrice($total) . ') has been placed and is now pending.',
                'order',
                SITE_URL . '/customer/order-detail.php?id=' . $orderId
            );
            $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll();
            foreach ($admins as $adm) {
                sendNotification(
                    $pdo,
                    (int)$adm['id'],
                    'New Order #' . $orderNumber,
                    'Customer ' . $form['shipping_name'] . ' placed an order (' . formatPrice($total) . ').',
                    'order',
                    SITE_URL . '/admin/orders/view.php?id=' . $orderId
                );
            }

            // Send SMTP order confirmation email (safe no-op if SMTP is disabled)
            sendOrderConfirmationEmail($pdo, $orderId);

            redirect(SITE_URL . '/order-success.php?order_id=' . $orderId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Checkout failed: ' . $e->getMessage());
            $errors[] = 'Failed to place order. Please try again.';
        }
    }
}

$pageTitle = 'Checkout';
include __DIR__ . '/includes/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo SITE_URL; ?>/index.php" class="text-decoration-none text-danger">Home</a></li>
        <li class="breadcrumb-item"><a href="<?php echo SITE_URL; ?>/cart.php" class="text-decoration-none text-danger">Cart</a></li>
        <li class="breadcrumb-item active">Checkout</li>
    </ol>
</nav>

<h2 class="fw-bold mb-4"><i class="fas fa-credit-card me-2 text-danger"></i>Checkout</h2>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $err): ?>
                <li><?php echo htmlspecialchars($err, ENT_QUOTES, 'UTF-8'); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" action="<?php echo SITE_URL; ?>/checkout.php" enctype="multipart/form-data">
    <?php csrfField(); ?>
    <input type="hidden" name="selected_items" value="<?php echo htmlspecialchars(implode(',', $selectedIds), ENT_QUOTES, 'UTF-8'); ?>">
    <div class="row g-4">
        <!-- Left: Delivery & Payment -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-3 p-4 mb-4">
                <h5 class="fw-bold mb-3"><i class="fas fa-shipping-fast me-2 text-danger"></i>Delivery Information</h5>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Full Name *</label>
                        <input type="text" name="shipping_name" class="form-control" value="<?php echo sanitize($form['shipping_name']); ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Phone Number *</label>
                        <input type="text" name="shipping_phone" class="form-control" value="<?php echo sanitize($form['shipping_phone']); ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Street Address / Barangay *</label>
                        <textarea name="shipping_address" class="form-control" rows="2" required><?php echo sanitize($form['shipping_address']); ?></textarea>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">City / Municipality *</label>
                        <input type="text" name="shipping_city" class="form-control" value="<?php echo sanitize($form['shipping_city']); ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Province *</label>
                        <input type="text" name="shipping_province" class="form-control" value="<?php echo sanitize($form['shipping_province']); ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">ZIP Code</label>
                        <input type="text" name="shipping_zip" class="form-control" value="<?php echo sanitize($form['shipping_zip']); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Order Notes (Optional)</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Delivery instructions, landmarks, etc."><?php echo sanitize($form['notes']); ?></textarea>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-3 p-4">
                <h5 class="fw-bold mb-3"><i class="fas fa-wallet me-2 text-danger"></i>Payment Method</h5>

                <div class="form-check p-3 border rounded-3 mb-3">
                    <input class="form-check-input ms-1 me-2" type="radio" name="payment_method" id="payCod" value="cod"
                           <?php echo $form['payment_method'] === 'cod' ? 'checked' : ''; ?>>
                    <label class="form-check-label fw-semibold" for="payCod">
                        <i class="fas fa-money-bill-wave text-success me-2"></i>Cash on Delivery (COD)
                    </label>
                    <div class="small text-muted ms-4">Pay in cash when your order arrives at your doorstep.</div>
                </div>

                <div class="form-check p-3 border rounded-3">
                    <input class="form-check-input ms-1 me-2" type="radio" name="payment_method" id="payGcash" value="gcash"
                           <?php echo $form['payment_method'] === 'gcash' ? 'checked' : ''; ?>>
                    <label class="form-check-label fw-semibold" for="payGcash">
                        <i class="fas fa-mobile-alt text-primary me-2"></i>GCash
                    </label>
                    <div class="small text-muted ms-4">Send payment via GCash and upload your receipt screenshot.</div>

                    <div id="gcashDetails" class="mt-3 p-3 bg-light rounded-3 <?php echo $form['payment_method'] === 'gcash' ? '' : 'd-none'; ?>">
                        <div class="row g-3 align-items-center">
                            <div class="col-sm-4 text-center">
                                <?php if (!empty($settings['gcash_qr'])): ?>
                                    <img src="<?php echo UPLOAD_URL . 'payments/' . rawurlencode($settings['gcash_qr']); ?>"
                                         alt="GCash QR" class="img-fluid rounded border bg-white p-1" style="max-height: 140px;">
                                <?php else: ?>
                                    <div class="border rounded bg-white d-flex align-items-center justify-content-center text-muted small"
                                         style="height:140px;">
                                        QR not uploaded
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="col-sm-8">
                                <p class="mb-1 small"><strong>Account Name:</strong> <?php echo sanitize($settings['gcash_name'] ?? 'MotoShop Official'); ?></p>
                                <p class="mb-2 small"><strong>GCash Number:</strong> <?php echo sanitize($settings['gcash_number'] ?? '09171234567'); ?></p>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold mb-1">Reference Number (Optional)</label>
                                    <input type="text" name="reference_number" class="form-control form-control-sm"
                                           value="<?php echo sanitize($form['reference_number']); ?>" placeholder="e.g. 1234567890">
                                </div>
                                <div>
                                    <label class="form-label small fw-semibold mb-1">Upload Payment Proof *</label>
                                    <input type="file" name="payment_proof" id="paymentProofInput" class="form-control form-control-sm" accept="image/*">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Order Summary -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-3 p-4">
                <h5 class="fw-bold mb-3">Order Summary</h5>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr class="text-muted small">
                                <th>Item</th>
                                <th class="text-center">Qty</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cartItems as $ci): ?>
                                <tr>
                                    <td class="small fw-semibold"><?php echo sanitize($ci['name']); ?></td>
                                    <td class="text-center small"><?php echo (int)$ci['quantity']; ?></td>
                                    <td class="text-end small fw-semibold"><?php echo formatPrice((float)$ci['price'] * (int)$ci['quantity']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between py-2 border-top">
                    <span class="text-muted">Subtotal</span>
                    <span class="fw-semibold"><?php echo formatPrice($subtotal); ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Shipping Fee</span>
                    <span class="fw-semibold"><?php echo $shippingFee == 0.0 ? '<span class="text-success">FREE</span>' : formatPrice($shippingFee); ?></span>
                </div>
                <div class="d-flex justify-content-between py-3 fs-5 fw-bold text-danger">
                    <span>Total</span>
                    <span><?php echo formatPrice($total); ?></span>
                </div>

                <button type="submit" class="btn btn-danger btn-lg w-100 fw-bold mt-2">
                    <i class="fas fa-check-circle me-2"></i>Place Order
                </button>
            </div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const payCod      = document.getElementById('payCod');
    const payGcash    = document.getElementById('payGcash');
    const gcashBox    = document.getElementById('gcashDetails');
    const proofInput  = document.getElementById('paymentProofInput');

    function toggleGcash() {
        if (payGcash.checked) {
            gcashBox.classList.remove('d-none');
            proofInput.required = true;
        } else {
            gcashBox.classList.add('d-none');
            proofInput.required = false;
        }
    }

    payCod.addEventListener('change', toggleGcash);
    payGcash.addEventListener('change', toggleGcash);
    toggleGcash();
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
