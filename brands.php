<?php
require_once __DIR__ . '/config/config.php';

if (!isLoggedIn()) {
    flash('Please register or log in first to browse brands.', 'warning');
    requireLogin();
}

$pageTitle = 'Brands';

// Fetch all active brands with active product counts
$stmt = $pdo->query("
    SELECT b.*,
           (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id AND p.status = 'active') AS product_count
    FROM brands b
    WHERE b.status = 'active'
    ORDER BY b.name ASC
");
$brands = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 pb-3 border-bottom">
    <div>
        <h2 class="fw-bold mb-1"><i class="fas fa-tags text-danger me-2"></i>Trusted Brands</h2>
        <p class="text-muted mb-0">Explore genuine OEM &amp; aftermarket parts from top motorcycle brands.</p>
    </div>
    <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-outline-dark btn-sm">
        <i class="fas fa-boxes me-1"></i>View All Products
    </a>
</div>

<?php if (empty($brands)): ?>
    <div class="card border-0 shadow-sm p-5 text-center">
        <i class="fas fa-tags fa-3x text-muted mb-3"></i>
        <h5 class="fw-bold">No brands found</h5>
        <p class="text-muted mb-0">Please check back later for updated motorcycle brands.</p>
    </div>
<?php else: ?>
    <div class="row g-4">
        <?php foreach ($brands as $brand): ?>
            <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                <a href="<?php echo SITE_URL; ?>/products.php?brand_id=<?php echo (int)$brand['id']; ?>" class="text-decoration-none">
                    <div class="card h-100 border-0 shadow-sm brand-card-item">
                        <div class="card-body text-center p-4 d-flex flex-column justify-content-between">
                            <div>
                                <?php if (!empty($brand['logo']) && file_exists(UPLOAD_PATH . 'brands/' . $brand['logo'])): ?>
                                    <img src="<?php echo UPLOAD_URL . 'brands/' . htmlspecialchars($brand['logo']); ?>"
                                         alt="<?php echo sanitize($brand['name']); ?>"
                                         class="mb-3"
                                         style="max-height:64px;max-width:140px;object-fit:contain;">
                                <?php else: ?>
                                    <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded"
                                         style="width:72px;height:72px;background:#1a1a1a;color:#dc3545;">
                                        <span class="fw-bold fs-4"><?php echo strtoupper(substr($brand['name'], 0, 2)); ?></span>
                                    </div>
                                <?php endif; ?>
                                <h5 class="fw-bold text-dark mb-2"><?php echo sanitize($brand['name']); ?></h5>
                                <?php if (!empty($brand['description'])): ?>
                                    <p class="small text-muted mb-3">
                                        <?php echo sanitize(mb_strimwidth($brand['description'], 0, 85, '...')); ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <div class="pt-2">
                                <span class="badge bg-danger px-3 py-2">
                                    <?php echo (int)$brand['product_count']; ?> <?php echo ((int)$brand['product_count'] === 1) ? 'Product' : 'Products'; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<style>
.brand-card-item {
    transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
    border-bottom: 3px solid transparent !important;
}
.brand-card-item:hover {
    transform: translateY(-4px);
    box-shadow: 0 .75rem 1.5rem rgba(0,0,0,.1) !important;
    border-bottom-color: #dc3545 !important;
}
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
