<?php
/**
 * MotoShop – Public Homepage
 * index.php
 */
require_once __DIR__ . '/config/config.php';

// If logged in as admin or cashier, redirect to their dashboard
if (isLoggedIn()) {
    if (hasRole(ROLE_ADMIN)) {
        redirect(SITE_URL . '/admin/index.php');
    }
    if (hasRole(ROLE_CASHIER)) {
        redirect(SITE_URL . '/cashier/index.php');
    }
}

// ─── Queries ──────────────────────────────────────────────────────────────
$featuredProducts = [];
$categories       = [];
$brands           = [];
$specialOffers    = [];
$totalProducts    = 0;
$totalBrands      = 0;
$totalCustomers   = 0;

try {
    // 1. Featured products (featured=1, status=active, limit 8)
    $stmt = $pdo->query(
        "SELECT p.*, b.name AS brand_name, c.name AS category_name
           FROM products p
           LEFT JOIN brands b ON b.id = p.brand_id
           LEFT JOIN categories c ON c.id = p.category_id
          WHERE p.status = 'active' AND p.featured = 1
          ORDER BY p.created_at DESC
          LIMIT 8"
    );
    $featuredProducts = $stmt->fetchAll();

    // 2. All active categories with product count
    $categories = $pdo->query(
        "SELECT c.*,
                (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.status = 'active') AS product_count
           FROM categories c
          WHERE c.status = 'active'
          ORDER BY c.name ASC"
    )->fetchAll();

    // 3. All active brands
    $brands = $pdo->query(
        "SELECT * FROM brands WHERE status = 'active' ORDER BY name ASC"
    )->fetchAll();

    // 4. Special offer products (sale_price IS NOT NULL, limit 4)
    $specialOffers = $pdo->query(
        "SELECT p.*, b.name AS brand_name, c.name AS category_name
           FROM products p
           LEFT JOIN brands b ON b.id = p.brand_id
           LEFT JOIN categories c ON c.id = p.category_id
          WHERE p.status = 'active'
            AND p.sale_price IS NOT NULL
            AND p.sale_price > 0
            AND p.sale_price < p.price
          ORDER BY ((p.price - p.sale_price) / p.price) DESC
          LIMIT 4"
    )->fetchAll();

    // Stats counts
    $totalProducts  = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
    $totalBrands    = count($brands);
    $totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer' AND status = 'active'")->fetchColumn();
} catch (PDOException $e) {
    // Fallback to empty arrays
}

// Category icon helper
function getCategoryIcon(string $slug): string {
    return match (true) {
        str_contains($slug, 'helmet')  => 'fa-helmet-safety',
        str_contains($slug, 'tire')    => 'fa-circle-dot',
        str_contains($slug, 'oil')     => 'fa-oil-can',
        str_contains($slug, 'brake')   => 'fa-compact-disc',
        str_contains($slug, 'chain')   => 'fa-link',
        str_contains($slug, 'batter')  => 'fa-car-battery',
        str_contains($slug, 'mirror')  => 'fa-glasses',
        str_contains($slug, 'head') || str_contains($slug, 'light') => 'fa-lightbulb',
        str_contains($slug, 'spare')   => 'fa-gears',
        default                        => 'fa-motorcycle',
    };
}

$pageTitle = 'Home';
require_once __DIR__ . '/includes/header.php';
?>

<style>
/* Homepage Custom Styles */
.ms-hero {
    background: linear-gradient(135deg, #0d0d0d 0%, #2a080c 55%, #121212 100%);
    color: #fff;
    padding: 5.5rem 0;
    position: relative;
    overflow: hidden;
    margin-top: -1.5rem;
}
.ms-hero-icon {
    position: absolute;
    right: 6%;
    bottom: -20px;
    font-size: 14rem;
    color: rgba(230, 57, 70, 0.12);
    pointer-events: none;
}
.ms-stats-bar {
    background: #1a1a1a;
    color: #fff;
    border-top: 3px solid #e63946;
    border-bottom: 1px solid #2d2d2d;
}
.ms-section-title {
    font-weight: 800;
    color: #1a1a1a;
    position: relative;
    display: inline-block;
    margin-bottom: .5rem;
}
.ms-section-title::after {
    content: '';
    display: block;
    width: 55px;
    height: 4px;
    background: #e63946;
    margin-top: 6px;
    border-radius: 2px;
}
.ms-cat-card {
    background: #fff;
    border: 1px solid #e9ecef;
    border-radius: 12px;
    padding: 1.5rem 1rem;
    text-align: center;
    text-decoration: none;
    color: #212529;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    transition: all .25s ease;
    height: 100%;
}
.ms-cat-card:hover {
    border-color: #e63946;
    transform: translateY(-4px);
    box-shadow: 0 8px 24px rgba(230, 57, 70, 0.12);
    color: #e63946;
}
.ms-cat-card .cat-icon {
    width: 58px;
    height: 58px;
    border-radius: 50%;
    background: rgba(230, 57, 70, 0.1);
    color: #e63946;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-bottom: .85rem;
}
.ms-product-card {
    background: #fff;
    border: 1px solid #e9ecef;
    border-radius: 12px;
    overflow: hidden;
    transition: all .25s ease;
    height: 100%;
    display: flex;
    flex-direction: column;
}
.ms-product-card:hover {
    border-color: #e63946;
    transform: translateY(-4px);
    box-shadow: 0 10px 28px rgba(0, 0, 0, 0.08);
}
.ms-product-img {
    background: #f4f5f7;
    height: 200px;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    overflow: hidden;
}
.ms-product-img img {
    max-height: 180px;
    max-width: 90%;
    object-fit: contain;
    transition: transform .3s ease;
}
.ms-product-card:hover .ms-product-img img {
    transform: scale(1.05);
}
.ms-brand-card {
    background: #fff;
    border: 1px solid #e9ecef;
    border-radius: 10px;
    padding: 1.25rem;
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 90px;
    transition: all .25s ease;
    text-decoration: none;
    color: #2d2d2d;
}
.ms-brand-card:hover {
    border-color: #e63946;
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.08);
    color: #e63946;
}
.ms-brand-card img {
    max-height: 48px;
    max-width: 120px;
    object-fit: contain;
}
.ms-newsletter {
    background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
    color: #fff;
}
</style>

</div><!-- Close header's .container for full-width sections -->

<!-- 1. HERO SECTION -->
<section class="ms-hero">
    <i class="fas fa-motorcycle ms-hero-icon d-none d-md-block"></i>
    <div class="container position-relative" style="z-index:2;">
        <div class="row align-items-center">
            <div class="col-lg-8">
                <span class="badge bg-danger text-uppercase px-3 py-2 mb-3" style="letter-spacing:1px;">
                    <i class="fas fa-bolt me-1"></i> #1 Motorcycle Parts &amp; Gear
                </span>
                <h1 class="display-4 fw-bold text-white mb-3" style="line-height:1.12;">
                    Find the Best Motorcycle Parts
                </h1>
                <p class="lead fw-semibold mb-3" style="color:#e63946;">
                    Quality OEM &amp; Aftermarket Parts
                </p>
                <p class="text-white-50 mb-4" style="max-width:560px;">
                    Upgrade, maintain, and protect your ride with genuine helmets, tires, synthetic oils, brake systems, and essential spare parts from trusted global brands.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="<?= SITE_URL ?>/products.php" class="btn btn-danger btn-lg px-4 fw-semibold">
                        <i class="fas fa-shopping-bag me-2"></i>Shop Now
                    </a>
                    <a href="<?= SITE_URL ?>/products.php#categories" class="btn btn-outline-light btn-lg px-4 fw-semibold">
                        <i class="fas fa-th-large me-2"></i>Browse Categories
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 2. STATS BAR -->
<section class="ms-stats-bar py-4">
    <div class="container">
        <div class="row g-3 text-center">
            <div class="col-6 col-md-3">
                <div class="fs-3 fw-bold text-danger"><?= number_format($totalProducts) ?>+</div>
                <div class="small text-white-50 text-uppercase" style="letter-spacing:.5px;">Products</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="fs-3 fw-bold text-danger"><?= number_format($totalBrands) ?>+</div>
                <div class="small text-white-50 text-uppercase" style="letter-spacing:.5px;">Brands</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="fs-3 fw-bold text-danger"><?= number_format(max($totalCustomers, 500)) ?>+</div>
                <div class="small text-white-50 text-uppercase" style="letter-spacing:.5px;">Happy Customers</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="fs-3 fw-bold text-danger"><i class="fas fa-truck-fast me-1"></i>Free</div>
                <div class="small text-white-50 text-uppercase" style="letter-spacing:.5px;">Delivery Over ₱5,000</div>
            </div>
        </div>
    </div>
</section>

<!-- 3. CATEGORIES SECTION -->
<section class="py-5" id="categories">
    <div class="container">
        <div class="d-flex justify-content-between align-items-end mb-4">
            <div>
                <h2 class="ms-section-title">Shop by Category</h2>
                <p class="text-muted mb-0">Explore parts and accessories tailored for your motorcycle</p>
            </div>
            <a href="<?= SITE_URL ?>/categories.php" class="btn btn-outline-danger btn-sm">
                View All <i class="fas fa-arrow-right ms-1"></i>
            </a>
        </div>

        <div class="row g-3">
            <?php foreach ($categories as $cat): ?>
            <div class="col-6 col-md-4 col-lg-2">
                <a href="<?= SITE_URL ?>/products.php?category_id=<?= (int)$cat['id'] ?>" class="ms-cat-card">
                    <div class="cat-icon">
                        <i class="fas <?= getCategoryIcon($cat['slug']) ?>"></i>
                    </div>
                    <div class="fw-bold small mb-1"><?= htmlspecialchars($cat['name']) ?></div>
                    <span class="text-muted" style="font-size:.75rem;"><?= (int)$cat['product_count'] ?> items</span>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- 4. FEATURED PRODUCTS -->
<section class="py-5 bg-white border-top border-bottom">
    <div class="container">
        <div class="d-flex justify-content-between align-items-end mb-4">
            <div>
                <h2 class="ms-section-title">Featured Products</h2>
                <p class="text-muted mb-0">Top-rated parts and rider favorites</p>
            </div>
            <a href="<?= SITE_URL ?>/products.php" class="btn btn-outline-danger btn-sm">
                All Products <i class="fas fa-arrow-right ms-1"></i>
            </a>
        </div>

        <div class="row g-4">
            <?php foreach ($featuredProducts as $p):
                $hasSale = !empty($p['sale_price']) && (float)$p['sale_price'] > 0 && (float)$p['sale_price'] < (float)$p['price'];
                $displayPrice = $hasSale ? (float)$p['sale_price'] : (float)$p['price'];
            ?>
            <div class="col-sm-6 col-lg-3">
                <div class="ms-product-card">
                    <div class="ms-product-img">
                        <?php if ($hasSale): ?>
                            <?php $pct = round((($p['price'] - $p['sale_price']) / $p['price']) * 100); ?>
                            <span class="badge bg-danger position-absolute top-0 start-0 m-2">-<?= $pct ?>%</span>
                        <?php endif; ?>
                        <?php if (!empty($p['image'])): ?>
                            <img src="<?= UPLOAD_URL ?>products/<?= htmlspecialchars($p['image']) ?>" alt="<?= htmlspecialchars($p['name']) ?>">
                        <?php else: ?>
                            <i class="fas fa-motorcycle fa-4x text-secondary opacity-25"></i>
                        <?php endif; ?>
                    </div>
                    <div class="p-3 d-flex flex-column flex-grow-1">
                        <div class="text-danger fw-bold text-uppercase" style="font-size:.72rem; letter-spacing:.5px;">
                            <?= htmlspecialchars($p['brand_name'] ?? 'MotoShop') ?>
                        </div>
                        <h6 class="fw-bold text-dark mt-1 mb-2 text-truncate" title="<?= htmlspecialchars($p['name']) ?>">
                            <?= htmlspecialchars($p['name']) ?>
                        </h6>
                        <div class="mb-3">
                            <span class="fs-5 fw-bold text-danger"><?= formatPrice($displayPrice) ?></span>
                            <?php if ($hasSale): ?>
                                <small class="text-muted text-decoration-line-through ms-1"><?= formatPrice((float)$p['price']) ?></small>
                            <?php endif; ?>
                        </div>
                        <div class="mt-auto d-grid gap-2">
                            <button type="button" class="btn btn-danger btn-sm fw-semibold"
                                    onclick="addToCart(<?= (int)$p['id'] ?>, 1)"
                                    <?= (int)$p['stock'] <= 0 ? 'disabled' : '' ?>>
                                <i class="fas fa-cart-plus me-1"></i>
                                <?= (int)$p['stock'] <= 0 ? 'Out of Stock' : 'Add to Cart' ?>
                            </button>
                            <a href="<?= SITE_URL ?>/product-detail.php?id=<?= (int)$p['id'] ?>" class="btn btn-outline-secondary btn-sm">
                                View Details
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- 5. SPECIAL OFFERS -->
<?php if (!empty($specialOffers)): ?>
<section class="py-5">
    <div class="container">
        <div class="d-flex justify-content-between align-items-end mb-4">
            <div>
                <h2 class="ms-section-title">Special Offers</h2>
                <p class="text-muted mb-0">Limited-time deals on quality motorcycle gear and parts</p>
            </div>
            <a href="<?= SITE_URL ?>/products.php" class="btn btn-outline-danger btn-sm">
                Shop Deals <i class="fas fa-tags ms-1"></i>
            </a>
        </div>

        <div class="row g-4">
            <?php foreach ($specialOffers as $p):
                $pct = round((($p['price'] - $p['sale_price']) / $p['price']) * 100);
            ?>
            <div class="col-sm-6 col-lg-3">
                <div class="ms-product-card border-danger">
                    <div class="ms-product-img">
                        <span class="badge bg-danger position-absolute top-0 start-0 m-2 px-2 py-1">
                            SAVE <?= $pct ?>%
                        </span>
                        <?php if (!empty($p['image'])): ?>
                            <img src="<?= UPLOAD_URL ?>products/<?= htmlspecialchars($p['image']) ?>" alt="<?= htmlspecialchars($p['name']) ?>">
                        <?php else: ?>
                            <i class="fas fa-tags fa-4x text-danger opacity-25"></i>
                        <?php endif; ?>
                    </div>
                    <div class="p-3 d-flex flex-column flex-grow-1">
                        <div class="text-danger fw-bold text-uppercase" style="font-size:.72rem;">
                            <?= htmlspecialchars($p['brand_name'] ?? 'MotoShop') ?>
                        </div>
                        <h6 class="fw-bold text-dark mt-1 mb-2 text-truncate"><?= htmlspecialchars($p['name']) ?></h6>
                        <div class="mb-3">
                            <span class="fs-5 fw-bold text-danger"><?= formatPrice((float)$p['sale_price']) ?></span>
                            <small class="text-muted text-decoration-line-through ms-1"><?= formatPrice((float)$p['price']) ?></small>
                        </div>
                        <div class="mt-auto d-grid gap-2">
                            <button type="button" class="btn btn-danger btn-sm fw-semibold" onclick="addToCart(<?= (int)$p['id'] ?>, 1)">
                                <i class="fas fa-cart-plus me-1"></i>Add to Cart
                            </button>
                            <a href="<?= SITE_URL ?>/product-detail.php?id=<?= (int)$p['id'] ?>" class="btn btn-outline-secondary btn-sm">
                                View Details
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- 6. BRANDS SECTION -->
<section class="py-5 bg-white border-top">
    <div class="container">
        <div class="text-center mb-4">
            <h2 class="ms-section-title">Our Trusted Brands</h2>
            <p class="text-muted">Authorized dealer of genuine OEM and leading aftermarket brands</p>
        </div>

        <div class="row g-3 justify-content-center">
            <?php foreach ($brands as $b): ?>
            <div class="col-6 col-sm-4 col-md-3 col-lg-2">
                <a href="<?= SITE_URL ?>/products.php?brand_id=<?= (int)$b['id'] ?>" class="ms-brand-card">
                    <?php if (!empty($b['logo'])): ?>
                        <img src="<?= UPLOAD_URL ?>brands/<?= htmlspecialchars($b['logo']) ?>" alt="<?= htmlspecialchars($b['name']) ?>">
                    <?php else: ?>
                        <span class="fw-bold text-uppercase" style="letter-spacing:.5px;"><?= htmlspecialchars($b['name']) ?></span>
                    <?php endif; ?>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- 7. WHY CHOOSE US -->
<section class="py-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-4">
                <div class="bg-white border rounded-3 p-4 text-center h-100 shadow-sm">
                    <div class="mb-3 text-danger"><i class="fas fa-shield-halved fa-3x"></i></div>
                    <h5 class="fw-bold">Genuine Parts</h5>
                    <p class="text-muted small mb-0">100% authentic OEM and certified aftermarket motorcycle parts backed by manufacturer warranty.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="bg-white border rounded-3 p-4 text-center h-100 shadow-sm">
                    <div class="mb-3 text-danger"><i class="fas fa-truck-fast fa-3x"></i></div>
                    <h5 class="fw-bold">Fast Delivery</h5>
                    <p class="text-muted small mb-0">Quick nationwide shipping with free delivery on orders over ₱5,000, or convenient store pickup.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="bg-white border rounded-3 p-4 text-center h-100 shadow-sm">
                    <div class="mb-3 text-danger"><i class="fas fa-headset fa-3x"></i></div>
                    <h5 class="fw-bold">Expert Support</h5>
                    <p class="text-muted small mb-0">Knowledgeable riders and mechanics ready to help you find the exact fit for your bike.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 8. NEWSLETTER SECTION -->
<section class="ms-newsletter py-5">
    <div class="container">
        <div class="row align-items-center justify-content-between g-4">
            <div class="col-lg-6">
                <h3 class="fw-bold mb-1">Stay Updated</h3>
                <p class="text-white-50 mb-0">Subscribe for exclusive rider promos, new part arrivals, and maintenance tips.</p>
            </div>
            <div class="col-lg-5">
                <form class="d-flex gap-2" onsubmit="event.preventDefault(); showToast('Thank you for subscribing!', 'success'); this.reset();">
                    <input type="email" class="form-control form-control-lg" placeholder="Enter your email address" required>
                    <button type="submit" class="btn btn-danger btn-lg px-4 fw-semibold">Subscribe</button>
                </form>
            </div>
        </div>
    </div>
</section>

<script>
const SITE_URL = <?= json_encode(SITE_URL) ?>;
const CSRF_TOKEN = <?= json_encode(generateCSRFToken()) ?>;
</script>

<div class="container"><!-- Reopen container for footer.php -->
<?php require_once __DIR__ . '/includes/footer.php'; ?>
