<?php
require_once __DIR__ . '/config/config.php';

if (!isLoggedIn()) {
    flash('Please register or log in first to browse categories.', 'warning');
    requireLogin();
}

$pageTitle = 'Categories';

// Fetch all active categories with active product counts
$stmt = $pdo->query("
    SELECT c.*,
           (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.status = 'active') AS product_count
    FROM categories c
    WHERE c.status = 'active'
    ORDER BY c.name ASC
");
$categories = $stmt->fetchAll();

// Map category slugs/names to Font Awesome icons
function getCategoryIcon(string $name): string {
    $lower = strtolower($name);
    if (str_contains($lower, 'helmet')) return 'fa-hard-hat';
    if (str_contains($lower, 'tire') || str_contains($lower, 'tyre')) return 'fa-circle-notch';
    if (str_contains($lower, 'oil') || str_contains($lower, 'fluid')) return 'fa-oil-can';
    if (str_contains($lower, 'brake')) return 'fa-compact-disc';
    if (str_contains($lower, 'chain') || str_contains($lower, 'sprocket')) return 'fa-cogs';
    if (str_contains($lower, 'batter')) return 'fa-car-battery';
    if (str_contains($lower, 'mirror')) return 'fa-eye';
    if (str_contains($lower, 'light') || str_contains($lower, 'lamp')) return 'fa-lightbulb';
    if (str_contains($lower, 'accessor')) return 'fa-tools';
    return 'fa-motorcycle';
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 pb-3 border-bottom">
    <div>
        <h2 class="fw-bold mb-1"><i class="fas fa-th-large text-danger me-2"></i>Product Categories</h2>
        <p class="text-muted mb-0">Browse our complete selection of motorcycle parts &amp; accessories by category.</p>
    </div>
    <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-outline-dark btn-sm">
        <i class="fas fa-boxes me-1"></i>View All Products
    </a>
</div>

<?php if (empty($categories)): ?>
    <div class="card border-0 shadow-sm p-5 text-center">
        <i class="fas fa-folder-open fa-3x text-muted mb-3"></i>
        <h5 class="fw-bold">No categories found</h5>
        <p class="text-muted mb-0">Please check back later for updated product categories.</p>
    </div>
<?php else: ?>
    <div class="row g-4">
        <?php foreach ($categories as $cat): ?>
            <div class="col-12 col-sm-6 col-md-4 col-lg-3">
                <a href="<?php echo SITE_URL; ?>/products.php?category_id=<?php echo (int)$cat['id']; ?>" class="text-decoration-none">
                    <div class="card h-100 border-0 shadow-sm category-card-item">
                        <div class="card-body text-center p-4 d-flex flex-column justify-content-between">
                            <div>
                                <?php if (!empty($cat['image']) && file_exists(UPLOAD_PATH . 'categories/' . $cat['image'])): ?>
                                    <img src="<?php echo UPLOAD_URL . 'categories/' . htmlspecialchars($cat['image']); ?>"
                                         alt="<?php echo sanitize($cat['name']); ?>"
                                         class="rounded mb-3"
                                         style="width:72px;height:72px;object-fit:cover;">
                                <?php else: ?>
                                    <div class="mx-auto mb-3 d-flex align-items-center justify-content-center rounded-circle"
                                         style="width:72px;height:72px;background:#fff1f2;color:#dc3545;">
                                        <i class="fas <?php echo getCategoryIcon($cat['name']); ?> fa-2x"></i>
                                    </div>
                                <?php endif; ?>
                                <h5 class="fw-bold text-dark mb-2"><?php echo sanitize($cat['name']); ?></h5>
                                <?php if (!empty($cat['description'])): ?>
                                    <p class="small text-muted mb-3">
                                        <?php echo sanitize(mb_strimwidth($cat['description'], 0, 85, '...')); ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                            <div class="pt-2">
                                <span class="badge bg-dark px-3 py-2">
                                    <?php echo (int)$cat['product_count']; ?> <?php echo ((int)$cat['product_count'] === 1) ? 'Product' : 'Products'; ?>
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
.category-card-item {
    transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
    border-top: 3px solid transparent !important;
}
.category-card-item:hover {
    transform: translateY(-4px);
    box-shadow: 0 .75rem 1.5rem rgba(0,0,0,.1) !important;
    border-top-color: #dc3545 !important;
}
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
