<?php
require_once __DIR__ . '/config/config.php';

$pageTitle = 'About Us';
$settings = getSettings($pdo);
$shopName = $settings['shop_name'] ?? SITE_NAME;
$shopTagline = $settings['shop_tagline'] ?? 'Your #1 Motorcycle Parts & Accessories Store';

$totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
$totalBrands   = (int)$pdo->query("SELECT COUNT(*) FROM brands WHERE status = 'active'")->fetchColumn();
$totalCategories = (int)$pdo->query("SELECT COUNT(*) FROM categories WHERE status = 'active'")->fetchColumn();

include __DIR__ . '/includes/header.php';
?>

<div class="rounded-3 p-5 mb-4 text-white" style="background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 65%, #dc3545 100%);">
    <div class="row align-items-center">
        <div class="col-lg-8">
            <span class="badge bg-danger mb-2 px-3 py-2">ABOUT US</span>
            <h1 class="fw-bold display-6 mb-2"><?php echo sanitize($shopName); ?></h1>
            <p class="lead text-light opacity-75 mb-0"><?php echo sanitize($shopTagline); ?></p>
        </div>
        <div class="col-lg-4 text-lg-end mt-3 mt-lg-0">
            <i class="fas fa-motorcycle fa-5x text-danger opacity-75"></i>
        </div>
    </div>
</div>

<div class="row g-4 mb-5">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100 text-center p-4">
            <i class="fas fa-boxes fa-2x text-danger mb-2"></i>
            <h3 class="fw-bold mb-0"><?php echo $totalProducts; ?>+</h3>
            <small class="text-muted">Active Motorcycle Parts</small>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100 text-center p-4">
            <i class="fas fa-tags fa-2x text-danger mb-2"></i>
            <h3 class="fw-bold mb-0"><?php echo $totalBrands; ?>+</h3>
            <small class="text-muted">Trusted Global Brands</small>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100 text-center p-4">
            <i class="fas fa-th-large fa-2x text-danger mb-2"></i>
            <h3 class="fw-bold mb-0"><?php echo $totalCategories; ?>+</h3>
            <small class="text-muted">Part Categories</small>
        </div>
    </div>
</div>

<div class="row g-4 mb-5">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100 p-4">
            <h4 class="fw-bold mb-3"><i class="fas fa-flag-checkered text-danger me-2"></i>Who We Are</h4>
            <p class="text-muted">
                <?php echo sanitize($shopName); ?> is dedicated to keeping riders safe, fast, and road-ready. We supply genuine OEM replacement parts, high-performance aftermarket upgrades, helmets, tires, lubricants, and riding accessories for everyday commuters and sportbike enthusiasts alike.
            </p>
            <p class="text-muted mb-0">
                Whether you shop online with GCash or Cash on Delivery, or visit our counter for walk-in service, our team ensures every part is verified, stocked, and priced fairly.
            </p>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100 p-4">
            <h4 class="fw-bold mb-3"><i class="fas fa-shield-alt text-danger me-2"></i>Why Riders Trust Us</h4>
            <ul class="list-unstyled mb-0">
                <li class="mb-3 d-flex align-items-start gap-2">
                    <i class="fas fa-check-circle text-danger mt-1"></i>
                    <div><strong>100% Genuine &amp; Tested Parts:</strong> Sourced directly from authorized distributors and top brands.</div>
                </li>
                <li class="mb-3 d-flex align-items-start gap-2">
                    <i class="fas fa-check-circle text-danger mt-1"></i>
                    <div><strong>Flexible Payment Options:</strong> Pay securely via GCash (with verified proof) or Cash on Delivery.</div>
                </li>
                <li class="mb-3 d-flex align-items-start gap-2">
                    <i class="fas fa-check-circle text-danger mt-1"></i>
                    <div><strong>Real-Time Order Tracking:</strong> Follow your order from confirmation to pickup or doorstep delivery.</div>
                </li>
                <li class="d-flex align-items-start gap-2">
                    <i class="fas fa-check-circle text-danger mt-1"></i>
                    <div><strong>Walk-In &amp; Online Support:</strong> Integrated POS and e-commerce inventory so stock is always accurate.</div>
                </li>
            </ul>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm p-4 text-center bg-dark text-white">
    <h4 class="fw-bold mb-2">Ready to Upgrade Your Ride?</h4>
    <p class="text-light opacity-75 mb-3">Create an account to browse our full catalog, add parts to your cart, and place orders online.</p>
    <div class="d-flex justify-content-center gap-2 flex-wrap">
        <?php if (isLoggedIn()): ?>
            <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-danger px-4">Browse Products</a>
        <?php else: ?>
            <a href="<?php echo SITE_URL; ?>/register.php" class="btn btn-danger px-4">Register Now</a>
            <a href="<?php echo SITE_URL; ?>/login.php" class="btn btn-outline-light px-4">Login</a>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
