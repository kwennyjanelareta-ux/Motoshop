<?php
require_once __DIR__ . '/config/config.php';

if (!isLoggedIn()) {
    flash('Please register or log in first to view product details and shop.', 'warning');
    requireLogin();
}

$productId   = (int)($_GET['id'] ?? 0);
$productSlug = trim($_GET['slug'] ?? '');
$product     = null;

if ($productId > 0) {
    $stmt = $pdo->prepare(
        "SELECT p.*, c.name AS category_name, b.name AS brand_name
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN brands b ON b.id = p.brand_id
         WHERE p.id = :id AND p.status = 'active'
         LIMIT 1"
    );
    $stmt->execute([':id' => $productId]);
    $product = $stmt->fetch();
} elseif ($productSlug !== '') {
    $stmt = $pdo->prepare(
        "SELECT p.*, c.name AS category_name, b.name AS brand_name
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN brands b ON b.id = p.brand_id
         WHERE p.slug = :slug AND p.status = 'active'
         LIMIT 1"
    );
    $stmt->execute([':slug' => $productSlug]);
    $product = $stmt->fetch();
}

if (!$product) {
    http_response_code(404);
    $pageTitle = 'Product Not Found';
    include __DIR__ . '/includes/header.php';
    ?>
    <div class="card border-0 shadow-sm p-5 text-center my-4">
        <i class="fas fa-exclamation-triangle fa-4x text-danger mb-3"></i>
        <h2 class="fw-bold">404 — Product Not Found</h2>
        <p class="text-muted">The product you are looking for does not exist or is no longer available.</p>
        <div>
            <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-danger">Back to Products</a>
        </div>
    </div>
    <?php
    include __DIR__ . '/includes/footer.php';
    exit;
}

$pageTitle = $product['name'];
$hasSale   = !empty($product['sale_price']) && (float)$product['sale_price'] < (float)$product['price'];
$imgSrc    = !empty($product['image'])
    ? UPLOAD_URL . 'products/' . htmlspecialchars($product['image'], ENT_QUOTES, 'UTF-8')
    : SITE_URL . '/assets/images/no-product.png';

// Related products (same category, limit 4)
$relStmt = $pdo->prepare(
    "SELECT p.*, b.name AS brand_name
     FROM products p
     LEFT JOIN brands b ON b.id = p.brand_id
     WHERE p.category_id = :cid AND p.id != :pid AND p.status = 'active'
     ORDER BY p.created_at DESC
     LIMIT 4"
);
$relStmt->execute([':cid' => $product['category_id'], ':pid' => $product['id']]);
$relatedProducts = $relStmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<nav aria-label="breadcrumb" class="mb-4">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo SITE_URL; ?>/index.php" class="text-decoration-none text-danger">Home</a></li>
        <li class="breadcrumb-item">
            <a href="<?php echo SITE_URL; ?>/products.php?category_id[]=<?php echo (int)$product['category_id']; ?>" class="text-decoration-none text-danger">
                <?php echo sanitize($product['category_name'] ?? 'Products'); ?>
            </a>
        </li>
        <li class="breadcrumb-item active" aria-current="page"><?php echo sanitize($product['name']); ?></li>
    </ol>
</nav>

<div class="card border-0 shadow-sm rounded-3 p-4 mb-5">
    <div class="row g-4 align-items-start">
        <!-- Left: Product Image -->
        <div class="col-md-5">
            <div class="position-relative bg-light rounded-3 d-flex align-items-center justify-content-center p-4" style="min-height: 360px;">
                <span class="badge bg-dark position-absolute top-0 start-0 m-3">
                    <?php echo sanitize($product['product_code']); ?>
                </span>
                <?php if ($hasSale): ?>
                    <span class="badge bg-danger position-absolute top-0 end-0 m-3">SALE</span>
                <?php endif; ?>
                <img src="<?php echo $imgSrc; ?>" alt="<?php echo sanitize($product['name']); ?>"
                     class="img-fluid" style="max-height: 320px; object-fit: contain;"
                     onerror="this.src='https://placehold.co/400x320?text=No+Image'">
            </div>
        </div>

        <!-- Right: Product Details -->
        <div class="col-md-7">
            <div class="d-flex flex-wrap gap-2 mb-2">
                <?php if (!empty($product['brand_name'])): ?>
                    <span class="badge bg-danger"><?php echo sanitize($product['brand_name']); ?></span>
                <?php endif; ?>
                <?php if (!empty($product['category_name'])): ?>
                    <span class="badge bg-secondary"><?php echo sanitize($product['category_name']); ?></span>
                <?php endif; ?>
            </div>

            <h2 class="fw-bold mb-2"><?php echo sanitize($product['name']); ?></h2>
            <p class="small text-muted mb-3">Product Code: <strong><?php echo sanitize($product['product_code']); ?></strong></p>

            <div class="mb-3">
                <?php if ($hasSale): ?>
                    <span class="fs-2 fw-bold text-danger"><?php echo formatPrice((float)$product['sale_price']); ?></span>
                    <span class="fs-5 text-muted text-decoration-line-through ms-2"><?php echo formatPrice((float)$product['price']); ?></span>
                <?php else: ?>
                    <span class="fs-2 fw-bold text-danger"><?php echo formatPrice((float)$product['price']); ?></span>
                <?php endif; ?>
            </div>

            <div class="mb-3">
                <?php if ((int)$product['stock'] <= 0): ?>
                    <span class="badge bg-secondary fs-6"><i class="fas fa-times-circle me-1"></i>Out of Stock</span>
                <?php elseif ((int)$product['stock'] <= 5): ?>
                    <span class="badge bg-warning text-dark fs-6"><i class="fas fa-exclamation-circle me-1"></i>Low Stock (<?php echo (int)$product['stock']; ?> left)</span>
                <?php else: ?>
                    <span class="badge bg-success fs-6"><i class="fas fa-check-circle me-1"></i>In Stock (<?php echo (int)$product['stock']; ?> available)</span>
                <?php endif; ?>
            </div>

            <p class="text-secondary mb-4" style="white-space: pre-line;">
                <?php echo sanitize($product['description'] ?? 'No description available.'); ?>
            </p>

            <?php if ((int)$product['stock'] > 0): ?>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <div class="input-group" style="width: 140px;">
                        <button class="btn btn-outline-secondary" type="button" id="qtyMinus"><i class="fas fa-minus"></i></button>
                        <input type="number" class="form-control text-center" id="qtyInput" value="1" min="1" max="<?php echo (int)$product['stock']; ?>">
                        <button class="btn btn-outline-secondary" type="button" id="qtyPlus"><i class="fas fa-plus"></i></button>
                    </div>
                    <button type="button" class="btn btn-danger btn-lg px-4 fw-semibold" id="addToCartBtn">
                        <i class="fas fa-cart-plus me-2"></i>Add to Cart
                    </button>
                </div>
            <?php else: ?>
                <button type="button" class="btn btn-secondary btn-lg px-4" disabled>Currently Unavailable</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Related Products -->
<?php if (!empty($relatedProducts)): ?>
    <div class="mb-4">
        <h4 class="fw-bold mb-3">Related Products</h4>
        <div class="row g-4">
            <?php foreach ($relatedProducts as $rp): ?>
                <?php
                    $rpSale = !empty($rp['sale_price']) && (float)$rp['sale_price'] < (float)$rp['price'];
                    $rpImg  = !empty($rp['image'])
                        ? UPLOAD_URL . 'products/' . htmlspecialchars($rp['image'], ENT_QUOTES, 'UTF-8')
                        : SITE_URL . '/assets/images/no-product.png';
                ?>
                <div class="col-6 col-md-3">
                    <div class="card h-100 border-0 shadow-sm rounded-3 overflow-hidden">
                        <a href="<?php echo SITE_URL; ?>/product-detail.php?id=<?php echo (int)$rp['id']; ?>"
                           class="bg-light d-flex align-items-center justify-content-center p-3" style="height: 170px;">
                            <img src="<?php echo $rpImg; ?>" alt="<?php echo sanitize($rp['name']); ?>"
                                 class="img-fluid" style="max-height: 150px; object-fit: contain;"
                                 onerror="this.src='https://placehold.co/300x200?text=No+Image'">
                        </a>
                        <div class="card-body d-flex flex-column">
                            <div class="small text-danger fw-semibold"><?php echo sanitize($rp['brand_name'] ?? ''); ?></div>
                            <h6 class="fw-bold mb-2">
                                <a href="<?php echo SITE_URL; ?>/product-detail.php?id=<?php echo (int)$rp['id']; ?>" class="text-dark text-decoration-none">
                                    <?php echo sanitize($rp['name']); ?>
                                </a>
                            </h6>
                            <div class="mt-auto fw-bold text-danger">
                                <?php echo formatPrice($rpSale ? (float)$rp['sale_price'] : (float)$rp['price']); ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Toast -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1080;">
    <div id="detailToast" class="toast align-items-center text-bg-success border-0" role="alert">
        <div class="d-flex">
            <div class="toast-body" id="detailToastMsg">Added to cart!</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const qtyInput = document.getElementById('qtyInput');
    const minusBtn = document.getElementById('qtyMinus');
    const plusBtn  = document.getElementById('qtyPlus');
    const addBtn   = document.getElementById('addToCartBtn');
    const maxStock = <?php echo (int)$product['stock']; ?>;

    if (minusBtn && plusBtn && qtyInput) {
        minusBtn.addEventListener('click', () => {
            const val = parseInt(qtyInput.value, 10) || 1;
            if (val > 1) qtyInput.value = val - 1;
        });
        plusBtn.addEventListener('click', () => {
            const val = parseInt(qtyInput.value, 10) || 1;
            if (val < maxStock) qtyInput.value = val + 1;
        });
    }

    if (addBtn) {
        addBtn.addEventListener('click', function () {
            const qty = Math.max(1, Math.min(maxStock, parseInt(qtyInput.value, 10) || 1));
            fetch('<?php echo SITE_URL; ?>/cart.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: new URLSearchParams({
                    action: 'add',
                    product_id: <?php echo (int)$product['id']; ?>,
                    quantity: qty,
                    csrf_token: '<?php echo generateCSRFToken(); ?>'
                })
            })
            .then(r => r.json())
            .then(data => {
                const toastEl = document.getElementById('detailToast');
                toastEl.className = 'toast align-items-center border-0 ' + (data.success ? 'text-bg-success' : 'text-bg-danger');
                document.getElementById('detailToastMsg').textContent = data.message || (data.success ? 'Added to cart!' : 'Error');
                bootstrap.Toast.getOrCreateInstance(toastEl).show();

                if (data.success && typeof data.cart_count !== 'undefined') {
                    const cartLink = document.querySelector('a[title="Cart"]');
                    if (cartLink) {
                        let badge = cartLink.querySelector('.badge');
                        if (!badge) {
                            badge = document.createElement('span');
                            badge.className = 'badge rounded-pill';
                            cartLink.appendChild(badge);
                        }
                        badge.textContent = data.cart_count;
                    }
                }
            });
        });
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
