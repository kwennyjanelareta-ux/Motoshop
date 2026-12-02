<?php
require_once __DIR__ . '/config/config.php';

if (!isLoggedIn()) {
    flash('Please register or log in first to browse and shop motorcycle parts.', 'warning');
    requireLogin();
}

$pageTitle = 'Products';

// GET filter params
$search      = trim($_GET['search'] ?? $_GET['q'] ?? '');
$categoryIds = array_values(array_filter(array_map('intval', (array)($_GET['category_id'] ?? []))));
$brandIds    = array_values(array_filter(array_map('intval', (array)($_GET['brand_id'] ?? []))));
$sort        = $_GET['sort'] ?? 'newest';
$minPrice    = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? (float)$_GET['min_price'] : null;
$maxPrice    = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float)$_GET['max_price'] : null;
$page        = max(1, (int)($_GET['page'] ?? 1));
$perPage     = 12;

// Build WHERE clause
$where  = ["p.status = 'active'"];
$params = [];

if ($search !== '') {
    $where[]          = '(p.name LIKE :search OR p.product_code LIKE :search2 OR p.description LIKE :search3)';
    $like             = '%' . $search . '%';
    $params[':search']  = $like;
    $params[':search2'] = $like;
    $params[':search3'] = $like;
}

if (!empty($categoryIds)) {
    $placeholders = [];
    foreach ($categoryIds as $idx => $cid) {
        $key = ':cat_' . $idx;
        $placeholders[] = $key;
        $params[$key] = $cid;
    }
    $where[] = 'p.category_id IN (' . implode(',', $placeholders) . ')';
}

if (!empty($brandIds)) {
    $placeholders = [];
    foreach ($brandIds as $idx => $bid) {
        $key = ':brand_' . $idx;
        $placeholders[] = $key;
        $params[$key] = $bid;
    }
    $where[] = 'p.brand_id IN (' . implode(',', $placeholders) . ')';
}

if ($minPrice !== null) {
    $where[]             = 'COALESCE(p.sale_price, p.price) >= :min_price';
    $params[':min_price'] = $minPrice;
}

if ($maxPrice !== null) {
    $where[]             = 'COALESCE(p.sale_price, p.price) <= :max_price';
    $params[':max_price'] = $maxPrice;
}

$whereSql = implode(' AND ', $where);

$orderSql = match ($sort) {
    'price_asc'  => 'COALESCE(p.sale_price, p.price) ASC',
    'price_desc' => 'COALESCE(p.sale_price, p.price) DESC',
    'name_asc'   => 'p.name ASC',
    'name_desc'  => 'p.name DESC',
    default      => 'p.created_at DESC',
};

// Count total matching products
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE $whereSql");
$countStmt->execute($params);
$totalProducts = (int)$countStmt->fetchColumn();

$pagination = paginate($totalProducts, $perPage, $page);

// Fetch paginated products
$sql = "SELECT p.*, c.name AS category_name, b.name AS brand_name
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN brands b ON b.id = p.brand_id
        WHERE $whereSql
        ORDER BY $orderSql
        LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$products = $stmt->fetchAll();

// Load categories & brands for filter sidebar
$categories = $pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$brands     = $pdo->query("SELECT id, name FROM brands WHERE status = 'active' ORDER BY name ASC")->fetchAll();

function buildFilterUrl(array $overrides = []): string {
    $query = $_GET;
    foreach ($overrides as $k => $v) {
        if ($v === null) {
            unset($query[$k]);
        } else {
            $query[$k] = $v;
        }
    }
    return SITE_URL . '/products.php?' . http_build_query($query);
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="<?php echo SITE_URL; ?>/index.php" class="text-decoration-none text-danger">Home</a></li>
                <li class="breadcrumb-item active">Products</li>
            </ol>
        </nav>
        <h2 class="fw-bold mb-0">Motorcycle Parts &amp; Accessories</h2>
    </div>
    <div class="text-muted small">
        Showing <?php echo count($products); ?> of <?php echo $totalProducts; ?> product<?php echo $totalProducts === 1 ? '' : 's'; ?>
    </div>
</div>

<div class="row g-4">
    <!-- Left Sidebar Filters -->
    <div class="col-lg-3">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-header bg-dark text-white fw-bold py-3">
                <i class="fas fa-filter me-2 text-danger"></i>Filters
            </div>
            <div class="card-body">
                <form method="GET" action="<?php echo SITE_URL; ?>/products.php">
                    <?php if ($search !== ''): ?>
                        <input type="hidden" name="search" value="<?php echo sanitize($search); ?>">
                    <?php endif; ?>
                    <input type="hidden" name="sort" value="<?php echo sanitize($sort); ?>">

                    <!-- Search inside sidebar -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-uppercase text-muted">Keyword</label>
                        <input type="text" name="search" class="form-control form-control-sm"
                               value="<?php echo sanitize($search); ?>" placeholder="Search products...">
                    </div>

                    <!-- Categories -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-uppercase text-muted">Categories</label>
                        <div style="max-height: 200px; overflow-y: auto;">
                            <?php foreach ($categories as $cat): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="category_id[]"
                                           value="<?php echo (int)$cat['id']; ?>"
                                           id="cat-<?php echo (int)$cat['id']; ?>"
                                           <?php echo in_array((int)$cat['id'], $categoryIds, true) ? 'checked' : ''; ?>>
                                    <label class="form-check-label small" for="cat-<?php echo (int)$cat['id']; ?>">
                                        <?php echo sanitize($cat['name']); ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Brands -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold small text-uppercase text-muted">Brands</label>
                        <div style="max-height: 200px; overflow-y: auto;">
                            <?php foreach ($brands as $brand): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="brand_id[]"
                                           value="<?php echo (int)$brand['id']; ?>"
                                           id="brand-<?php echo (int)$brand['id']; ?>"
                                           <?php echo in_array((int)$brand['id'], $brandIds, true) ? 'checked' : ''; ?>>
                                    <label class="form-check-label small" for="brand-<?php echo (int)$brand['id']; ?>">
                                        <?php echo sanitize($brand['name']); ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Price Range -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold small text-uppercase text-muted">Price Range (₱)</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <input type="number" name="min_price" class="form-control form-control-sm"
                                       min="0" step="1" placeholder="Min"
                                       value="<?php echo $minPrice !== null ? htmlspecialchars((string)$minPrice) : ''; ?>">
                            </div>
                            <div class="col-6">
                                <input type="number" name="max_price" class="form-control form-control-sm"
                                       min="0" step="1" placeholder="Max"
                                       value="<?php echo $maxPrice !== null ? htmlspecialchars((string)$maxPrice) : ''; ?>">
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-danger w-100 btn-sm fw-semibold mb-2">
                        <i class="fas fa-check me-1"></i>Apply Filter
                    </button>
                    <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-outline-secondary w-100 btn-sm">
                        Reset Filters
                    </a>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Product Grid -->
    <div class="col-lg-9">
        <!-- Sort Bar -->
        <div class="d-flex justify-content-between align-items-center bg-white p-3 rounded-3 shadow-sm mb-4">
            <div class="small text-muted">
                <?php if ($search !== ''): ?>
                    Results for "<strong><?php echo sanitize($search); ?></strong>"
                <?php else: ?>
                    All Active Products
                <?php endif; ?>
            </div>
            <form method="GET" action="<?php echo SITE_URL; ?>/products.php" class="d-flex align-items-center gap-2">
                <?php if ($search !== ''): ?><input type="hidden" name="search" value="<?php echo sanitize($search); ?>"><?php endif; ?>
                <?php foreach ($categoryIds as $cid): ?><input type="hidden" name="category_id[]" value="<?php echo $cid; ?>"><?php endforeach; ?>
                <?php foreach ($brandIds as $bid): ?><input type="hidden" name="brand_id[]" value="<?php echo $bid; ?>"><?php endforeach; ?>
                <?php if ($minPrice !== null): ?><input type="hidden" name="min_price" value="<?php echo htmlspecialchars((string)$minPrice); ?>"><?php endif; ?>
                <?php if ($maxPrice !== null): ?><input type="hidden" name="max_price" value="<?php echo htmlspecialchars((string)$maxPrice); ?>"><?php endif; ?>
                <label for="sortSelect" class="small text-muted mb-0">Sort:</label>
                <select name="sort" id="sortSelect" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="newest"     <?php echo $sort === 'newest' ? 'selected' : ''; ?>>Newest</option>
                    <option value="price_asc"  <?php echo $sort === 'price_asc' ? 'selected' : ''; ?>>Price: Low to High</option>
                    <option value="price_desc" <?php echo $sort === 'price_desc' ? 'selected' : ''; ?>>Price: High to Low</option>
                    <option value="name_asc"   <?php echo $sort === 'name_asc' ? 'selected' : ''; ?>>Name: A–Z</option>
                </select>
            </form>
        </div>

        <?php if (empty($products)): ?>
            <div class="card border-0 shadow-sm p-5 text-center">
                <i class="fas fa-box-open fa-4x text-muted mb-3"></i>
                <h4 class="fw-bold">No products found</h4>
                <p class="text-muted">Try adjusting your search or filter criteria.</p>
                <div>
                    <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-danger">View All Products</a>
                </div>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($products as $p): ?>
                    <?php
                        $hasSale = !empty($p['sale_price']) && (float)$p['sale_price'] < (float)$p['price'];
                        $imgSrc  = !empty($p['image'])
                            ? UPLOAD_URL . 'products/' . htmlspecialchars($p['image'], ENT_QUOTES, 'UTF-8')
                            : SITE_URL . '/assets/images/no-product.png';
                    ?>
                    <div class="col-sm-6 col-xl-4">
                        <div class="card h-100 border-0 shadow-sm rounded-3 overflow-hidden">
                            <div class="position-relative bg-light d-flex align-items-center justify-content-center" style="height:210px;">
                                <a href="<?php echo SITE_URL; ?>/product-detail.php?id=<?php echo (int)$p['id']; ?>" class="d-block w-100 h-100 d-flex align-items-center justify-content-center p-2">
                                    <img src="<?php echo $imgSrc; ?>" alt="<?php echo sanitize($p['name']); ?>"
                                         class="img-fluid" style="max-height:190px; object-fit:contain;"
                                         onerror="this.src='https://placehold.co/300x200?text=No+Image'">
                                </a>
                                <?php if ($hasSale): ?>
                                    <span class="badge bg-danger position-absolute top-0 start-0 m-2">SALE</span>
                                <?php endif; ?>
                                <?php if ((int)$p['stock'] <= 0): ?>
                                    <span class="badge bg-secondary position-absolute top-0 end-0 m-2">Out of Stock</span>
                                <?php elseif ((int)$p['stock'] <= 5): ?>
                                    <span class="badge bg-warning text-dark position-absolute top-0 end-0 m-2">Low Stock</span>
                                <?php else: ?>
                                    <span class="badge bg-success position-absolute top-0 end-0 m-2">In Stock</span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body d-flex flex-column">
                                <div class="small text-danger fw-semibold text-uppercase mb-1">
                                    <?php echo sanitize($p['brand_name'] ?? 'MotoShop'); ?>
                                </div>
                                <h6 class="card-title fw-bold mb-2">
                                    <a href="<?php echo SITE_URL; ?>/product-detail.php?id=<?php echo (int)$p['id']; ?>"
                                       class="text-dark text-decoration-none">
                                        <?php echo sanitize($p['name']); ?>
                                    </a>
                                </h6>
                                <div class="mb-3 mt-auto">
                                    <?php if ($hasSale): ?>
                                        <span class="fs-5 fw-bold text-danger"><?php echo formatPrice((float)$p['sale_price']); ?></span>
                                        <span class="small text-muted text-decoration-line-through ms-1"><?php echo formatPrice((float)$p['price']); ?></span>
                                    <?php else: ?>
                                        <span class="fs-5 fw-bold text-danger"><?php echo formatPrice((float)$p['price']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="d-grid gap-2">
                                    <button type="button"
                                            class="btn btn-danger btn-sm fw-semibold btn-add-cart"
                                            data-product-id="<?php echo (int)$p['id']; ?>"
                                            <?php echo (int)$p['stock'] <= 0 ? 'disabled' : ''; ?>>
                                        <i class="fas fa-cart-plus me-1"></i>Add to Cart
                                    </button>
                                    <a href="<?php echo SITE_URL; ?>/product-detail.php?id=<?php echo (int)$p['id']; ?>"
                                       class="btn btn-outline-dark btn-sm">
                                        View Details
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($pagination['total_pages'] > 1): ?>
                <nav class="mt-4" aria-label="Product pagination">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?php echo !$pagination['has_prev'] ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo buildFilterUrl(['page' => $pagination['prev_page']]); ?>">Previous</a>
                        </li>
                        <?php for ($i = 1; $i <= $pagination['total_pages']; $i++): ?>
                            <li class="page-item <?php echo $i === $pagination['current_page'] ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo buildFilterUrl(['page' => $i]); ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo !$pagination['has_next'] ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo buildFilterUrl(['page' => $pagination['next_page']]); ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Toast notification -->
<div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1080;">
    <div id="shopToast" class="toast align-items-center text-bg-success border-0" role="alert">
        <div class="d-flex">
            <div class="toast-body" id="shopToastMsg">Added to cart!</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = '<?php echo generateCSRFToken(); ?>';
    const toastEl   = document.getElementById('shopToast');
    const toastMsg  = document.getElementById('shopToastMsg');

    document.querySelectorAll('.btn-add-cart').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const productId = this.getAttribute('data-product-id');
            fetch('<?php echo SITE_URL; ?>/cart.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: new URLSearchParams({
                    action: 'add',
                    product_id: productId,
                    quantity: 1,
                    csrf_token: csrfToken
                })
            })
            .then(r => r.json())
            .then(data => {
                toastEl.className = 'toast align-items-center border-0 ' + (data.success ? 'text-bg-success' : 'text-bg-danger');
                toastMsg.textContent = data.message || (data.success ? 'Added to cart!' : 'Could not add item.');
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
            })
            .catch(() => {
                toastEl.className = 'toast align-items-center border-0 text-bg-danger';
                toastMsg.textContent = 'Network error. Please try again.';
                bootstrap.Toast.getOrCreateInstance(toastEl).show();
            });
        });
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
