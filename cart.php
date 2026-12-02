<?php
require_once __DIR__ . '/config/config.php';

function getCurrentCartId(PDO $pdo, bool $createIfMissing = false): int {
    if (isLoggedIn()) {
        $stmt = $pdo->prepare("SELECT id FROM carts WHERE user_id = ? LIMIT 1");
        $stmt->execute([(int)$_SESSION['user_id']]);
        $cartId = (int)$stmt->fetchColumn();
        if (!$cartId && $createIfMissing) {
            $pdo->prepare("INSERT INTO carts (user_id, created_at, updated_at) VALUES (?, NOW(), NOW())")
                ->execute([(int)$_SESSION['user_id']]);
            $cartId = (int)$pdo->lastInsertId();
        }
    } else {
        $sid = session_id();
        $stmt = $pdo->prepare("SELECT id FROM carts WHERE session_id = ? LIMIT 1");
        $stmt->execute([$sid]);
        $cartId = (int)$stmt->fetchColumn();
        if (!$cartId && $createIfMissing) {
            $pdo->prepare("INSERT INTO carts (session_id, created_at, updated_at) VALUES (?, NOW(), NOW())")
                ->execute([$sid]);
            $cartId = (int)$pdo->lastInsertId();
        }
    }
    return $cartId;
}

function getCartTotals(PDO $pdo, int $cartId): array {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(quantity * price), 0) AS subtotal, COALESCE(SUM(quantity), 0) AS count FROM cart_items WHERE cart_id = ?");
    $stmt->execute([$cartId]);
    $row = $stmt->fetch();
    return [
        'subtotal' => (float)($row['subtotal'] ?? 0),
        'count'    => (int)($row['count'] ?? 0),
    ];
}

// ─── AJAX POST Handlers ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    if (!isLoggedIn()) {
        echo json_encode([
            'success'       => false,
            'require_login' => true,
            'redirect'      => SITE_URL . '/register.php',
            'message'       => 'Please register or log in first to add items to your cart.'
        ]);
        exit;
    }

    $action = $_POST['action'] ?? '';
    $csrf   = $_POST['csrf_token'] ?? '';

    if (!verifyCSRFToken($csrf)) {
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
        exit;
    }

    if ($action === 'add' || $action === 'add_to_cart') {
        $productId = (int)($_POST['product_id'] ?? 0);
        $qty       = max(1, (int)($_POST['quantity'] ?? 1));

        try {
            $stmt = $pdo->prepare("SELECT id, name, price, sale_price, stock FROM products WHERE id = ? AND status = 'active' LIMIT 1");
            $stmt->execute([$productId]);
            $product = $stmt->fetch();

            if (!$product) {
                echo json_encode(['success' => false, 'message' => 'Product not found']);
                exit;
            }
            if ((int)$product['stock'] < $qty) {
                echo json_encode(['success' => false, 'message' => 'Insufficient stock available']);
                exit;
            }

            $price  = (!empty($product['sale_price']) && (float)$product['sale_price'] < (float)$product['price'])
                ? (float)$product['sale_price']
                : (float)$product['price'];
            $cartId = getCurrentCartId($pdo, true);

            $chk = $pdo->prepare("SELECT id, quantity FROM cart_items WHERE cart_id = ? AND product_id = ? LIMIT 1");
            $chk->execute([$cartId, $productId]);
            $existing = $chk->fetch();

            if ($existing) {
                $newQty = (int)$existing['quantity'] + $qty;
                if ($newQty > (int)$product['stock']) {
                    echo json_encode(['success' => false, 'message' => 'Requested quantity exceeds available stock']);
                    exit;
                }
                $pdo->prepare("UPDATE cart_items SET quantity = ?, price = ? WHERE id = ?")
                    ->execute([$newQty, $price, $existing['id']]);
            } else {
                $pdo->prepare("INSERT INTO cart_items (cart_id, product_id, quantity, price, created_at) VALUES (?, ?, ?, ?, NOW())")
                    ->execute([$cartId, $productId, $qty, $price]);
            }

            $pdo->prepare("UPDATE carts SET updated_at = NOW() WHERE id = ?")->execute([$cartId]);
            $totals = getCartTotals($pdo, $cartId);

            echo json_encode([
                'success'    => true,
                'message'    => 'Added to cart',
                'cart_count' => $totals['count'],
            ]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error']);
        }
        exit;
    }

    if ($action === 'update' || $action === 'update_cart') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $qty    = (int)($_POST['quantity'] ?? 1);
        $cartId = getCurrentCartId($pdo, false);

        if (!$cartId) {
            echo json_encode(['success' => false, 'message' => 'Cart not found']);
            exit;
        }

        try {
            $stmt = $pdo->prepare(
                "SELECT ci.id, ci.price, p.stock
                 FROM cart_items ci
                 JOIN products p ON p.id = ci.product_id
                 WHERE ci.id = ? AND ci.cart_id = ?
                 LIMIT 1"
            );
            $stmt->execute([$itemId, $cartId]);
            $item = $stmt->fetch();

            if (!$item) {
                echo json_encode(['success' => false, 'message' => 'Cart item not found']);
                exit;
            }

            if ($qty <= 0) {
                $pdo->prepare("DELETE FROM cart_items WHERE id = ? AND cart_id = ?")->execute([$itemId, $cartId]);
                $itemTotal = 0.0;
            } else {
                if ($qty > (int)$item['stock']) {
                    echo json_encode(['success' => false, 'message' => 'Only ' . (int)$item['stock'] . ' left in stock']);
                    exit;
                }
                $pdo->prepare("UPDATE cart_items SET quantity = ? WHERE id = ? AND cart_id = ?")->execute([$qty, $itemId, $cartId]);
                $itemTotal = (float)$item['price'] * $qty;
            }

            $pdo->prepare("UPDATE carts SET updated_at = NOW() WHERE id = ?")->execute([$cartId]);
            $totals = getCartTotals($pdo, $cartId);

            echo json_encode([
                'success'    => true,
                'subtotal'   => formatPrice($totals['subtotal']),
                'subtotal_raw' => $totals['subtotal'],
                'item_total' => formatPrice($itemTotal),
                'cart_count' => $totals['count'],
            ]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error']);
        }
        exit;
    }

    if ($action === 'remove' || $action === 'remove_cart') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $cartId = getCurrentCartId($pdo, false);

        if (!$cartId) {
            echo json_encode(['success' => false, 'message' => 'Cart not found']);
            exit;
        }

        try {
            $del = $pdo->prepare("DELETE FROM cart_items WHERE id = ? AND cart_id = ?");
            $del->execute([$itemId, $cartId]);
            if ($del->rowCount() === 0) {
                echo json_encode(['success' => false, 'message' => 'Cart item not found']);
                exit;
            }

            $pdo->prepare("UPDATE carts SET updated_at = NOW() WHERE id = ?")->execute([$cartId]);
            $totals = getCartTotals($pdo, $cartId);

            echo json_encode([
                'success'      => true,
                'subtotal'     => formatPrice($totals['subtotal']),
                'subtotal_raw' => $totals['subtotal'],
                'cart_count'   => $totals['count'],
            ]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error']);
        }
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown action']);
    exit;
}

// ─── GET: Load Cart Items ──────────────────────────────────────────────────
if (!isLoggedIn()) {
    flash('Please register or log in first to view your shopping cart.', 'warning');
    requireLogin();
}

$pageTitle = 'Shopping Cart';
$cartId    = getCurrentCartId($pdo, false);
$cartItems = [];
$subtotal  = 0.0;

if ($cartId > 0) {
    $stmt = $pdo->prepare(
        "SELECT ci.id, ci.quantity, ci.price, p.id AS product_id, p.name, p.image, p.stock, b.name AS brand_name
         FROM cart_items ci
         JOIN products p ON p.id = ci.product_id
         LEFT JOIN brands b ON b.id = p.brand_id
         WHERE ci.cart_id = ?
         ORDER BY ci.created_at DESC"
    );
    $stmt->execute([$cartId]);
    $cartItems = $stmt->fetchAll();
    foreach ($cartItems as $item) {
        $subtotal += (float)$item['price'] * (int)$item['quantity'];
    }
}

$baseShipping = (float)getSetting($pdo, 'shipping_fee', '150');
$shippingFee  = ($subtotal > 5000 || empty($cartItems)) ? 0.0 : $baseShipping;
$total        = $subtotal + $shippingFee;

include __DIR__ . '/includes/header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo SITE_URL; ?>/index.php" class="text-decoration-none text-danger">Home</a></li>
        <li class="breadcrumb-item active">Shopping Cart</li>
    </ol>
</nav>

<h2 class="fw-bold mb-4"><i class="fas fa-shopping-cart me-2 text-danger"></i>Shopping Cart</h2>

<?php if (empty($cartItems)): ?>
    <div class="card border-0 shadow-sm p-5 text-center my-4">
        <div class="text-muted mb-3"><i class="fas fa-shopping-cart fa-5x opacity-25"></i></div>
        <h4 class="fw-bold">Your cart is empty</h4>
        <p class="text-muted mb-4">Looks like you haven't added any motorcycle parts yet.</p>
        <div>
            <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-danger px-4 py-2 fw-semibold">
                <i class="fas fa-arrow-left me-2"></i>Continue Shopping
            </a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Product</th>
                                <th>Unit Price</th>
                                <th style="width: 150px;">Quantity</th>
                                <th>Item Total</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody id="cartTableBody">
                            <?php foreach ($cartItems as $item): ?>
                                <?php
                                    $imgSrc = !empty($item['image'])
                                        ? UPLOAD_URL . 'products/' . htmlspecialchars($item['image'], ENT_QUOTES, 'UTF-8')
                                        : SITE_URL . '/assets/images/no-product.png';
                                ?>
                                <tr id="cart-row-<?php echo (int)$item['id']; ?>">
                                    <td>
                                        <div class="d-flex align-items-center gap-3">
                                            <img src="<?php echo $imgSrc; ?>" alt="<?php echo sanitize($item['name']); ?>"
                                                 class="rounded bg-light" style="width:64px;height:64px;object-fit:contain;"
                                                 onerror="this.src='https://placehold.co/64x64?text=No+Img'">
                                            <div>
                                                <a href="<?php echo SITE_URL; ?>/product-detail.php?id=<?php echo (int)$item['product_id']; ?>"
                                                   class="fw-semibold text-dark text-decoration-none">
                                                    <?php echo sanitize($item['name']); ?>
                                                </a>
                                                <?php if (!empty($item['brand_name'])): ?>
                                                    <div class="small text-muted"><?php echo sanitize($item['brand_name']); ?></div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="fw-semibold text-danger"><?php echo formatPrice((float)$item['price']); ?></td>
                                    <td>
                                        <div class="input-group input-group-sm">
                                            <button class="btn btn-outline-secondary btn-qty-minus" type="button" data-item-id="<?php echo (int)$item['id']; ?>">
                                                <i class="fas fa-minus"></i>
                                            </button>
                                            <input type="number" class="form-control text-center qty-field" id="qty-<?php echo (int)$item['id']; ?>"
                                                   value="<?php echo (int)$item['quantity']; ?>" min="1" max="<?php echo (int)$item['stock']; ?>" readonly>
                                            <button class="btn btn-outline-secondary btn-qty-plus" type="button" data-item-id="<?php echo (int)$item['id']; ?>" data-max="<?php echo (int)$item['stock']; ?>">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                    </td>
                                    <td class="fw-bold" id="item-total-<?php echo (int)$item['id']; ?>">
                                        <?php echo formatPrice((float)$item['price'] * (int)$item['quantity']); ?>
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-outline-danger btn-remove-item"
                                                data-item-id="<?php echo (int)$item['id']; ?>" title="Remove">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-3">
                <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-outline-dark">
                    <i class="fas fa-arrow-left me-2"></i>Continue Shopping
                </a>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-3 p-4">
                <h5 class="fw-bold mb-3">Order Summary</h5>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Subtotal</span>
                    <span class="fw-semibold" id="summarySubtotal"><?php echo formatPrice($subtotal); ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Shipping</span>
                    <span class="fw-semibold" id="summaryShipping">
                        <?php echo $shippingFee == 0.0 ? '<span class="text-success">FREE</span>' : formatPrice($shippingFee); ?>
                    </span>
                </div>
                <div class="small text-muted py-2">
                    <i class="fas fa-truck me-1 text-danger"></i>Free shipping on orders over ₱5,000.00
                </div>
                <div class="d-flex justify-content-between py-3 fs-5 fw-bold text-danger border-top">
                    <span>Total</span>
                    <span id="summaryTotal"><?php echo formatPrice($total); ?></span>
                </div>

                <a href="<?php echo SITE_URL; ?>/checkout.php" class="btn btn-danger w-100 py-2 fw-semibold mb-2">
                    <i class="fas fa-lock me-2"></i>Checkout
                </a>
                <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-outline-secondary w-100 py-2">
                    Continue Shopping
                </a>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken    = '<?php echo generateCSRFToken(); ?>';
    const baseShipping = <?php echo json_encode($baseShipping); ?>;

    function formatPeso(num) {
        return '₱' + Number(num).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function updateSummaryTotals(subtotalRaw, cartCount) {
        const shipping = subtotalRaw > 5000 ? 0 : baseShipping;
        const total    = subtotalRaw + shipping;

        const subEl  = document.getElementById('summarySubtotal');
        const shipEl = document.getElementById('summaryShipping');
        const totEl  = document.getElementById('summaryTotal');

        if (subEl) subEl.textContent = formatPeso(subtotalRaw);
        if (shipEl) shipEl.innerHTML = shipping === 0 ? '<span class="text-success">FREE</span>' : formatPeso(shipping);
        if (totEl) totEl.textContent = formatPeso(total);

        const cartLink = document.querySelector('a[title="Cart"]');
        if (cartLink) {
            let badge = cartLink.querySelector('.badge');
            if (cartCount > 0) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'badge rounded-pill';
                    cartLink.appendChild(badge);
                }
                badge.textContent = cartCount;
            } else if (badge) {
                badge.remove();
            }
        }
    }

    function sendUpdate(itemId, newQty) {
        fetch('<?php echo SITE_URL; ?>/cart.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: new URLSearchParams({
                action: 'update',
                item_id: itemId,
                quantity: newQty,
                csrf_token: csrfToken
            })
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                alert(data.message || 'Could not update cart');
                return;
            }
            const qtyInput = document.getElementById('qty-' + itemId);
            const itemTot  = document.getElementById('item-total-' + itemId);
            if (qtyInput) qtyInput.value = newQty;
            if (itemTot) itemTot.textContent = data.item_total;
            updateSummaryTotals(data.subtotal_raw, data.cart_count);
        });
    }

    document.querySelectorAll('.btn-qty-minus').forEach(btn => {
        btn.addEventListener('click', function () {
            const itemId = this.dataset.itemId;
            const input  = document.getElementById('qty-' + itemId);
            const cur    = parseInt(input.value, 10) || 1;
            if (cur > 1) sendUpdate(itemId, cur - 1);
        });
    });

    document.querySelectorAll('.btn-qty-plus').forEach(btn => {
        btn.addEventListener('click', function () {
            const itemId = this.dataset.itemId;
            const max    = parseInt(this.dataset.max, 10) || 999;
            const input  = document.getElementById('qty-' + itemId);
            const cur    = parseInt(input.value, 10) || 1;
            if (cur < max) sendUpdate(itemId, cur + 1);
        });
    });

    document.querySelectorAll('.btn-remove-item').forEach(btn => {
        btn.addEventListener('click', function () {
            if (!confirm('Remove this item from your cart?')) return;
            const itemId = this.dataset.itemId;
            fetch('<?php echo SITE_URL; ?>/cart.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: new URLSearchParams({
                    action: 'remove',
                    item_id: itemId,
                    csrf_token: csrfToken
                })
            })
            .then(r => r.json())
            .then(data => {
                if (!data.success) {
                    alert(data.message || 'Failed to remove item');
                    return;
                }
                const row = document.getElementById('cart-row-' + itemId);
                if (row) row.remove();
                if (data.cart_count === 0) {
                    location.reload();
                } else {
                    updateSummaryTotals(data.subtotal_raw, data.cart_count);
                }
            });
        });
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
