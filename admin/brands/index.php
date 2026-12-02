<?php
require_once '../../config/config.php';
requireRole(['admin']);

$pageTitle      = 'Brands';
$pageIcon       = 'fas fa-trademark';
$pageBreadcrumb = ['Brands' => null];

$brands = [];
try {
    $brands = $pdo->query("
        SELECT b.*, COUNT(p.id) AS product_count
        FROM brands b
        LEFT JOIN products p ON p.brand_id = b.id AND p.status != 'deleted'
        GROUP BY b.id
        ORDER BY b.name ASC
    ")->fetchAll();
} catch (PDOException $e) {
    flash('Error loading brands: ' . safeErrorMessage($e), 'error');
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted mb-0">Manage motorcycle part &amp; accessory brands.</p>
    <a href="<?= SITE_URL ?>/admin/brands/add.php" class="btn btn-danger">
        <i class="fas fa-plus me-1"></i> Add Brand
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle datatable">
                <thead class="table-light">
                    <tr>
                        <th>Logo</th>
                        <th>Name</th>
                        <th>Slug</th>
                        <th>Products</th>
                        <th>Status</th>
                        <th width="120">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($brands as $br): ?>
                        <tr>
                            <td>
                                <?php if (!empty($br['logo'])): ?>
                                    <img src="<?= UPLOAD_URL . 'brands/' . urlencode($br['logo']) ?>"
                                         alt="<?= sanitize($br['name']) ?>"
                                         class="rounded border" style="width:48px;height:48px;object-fit:contain;">
                                <?php else: ?>
                                    <div class="bg-light border rounded d-flex align-items-center justify-content-center text-muted" style="width:48px;height:48px;">
                                        <i class="fas fa-trademark"></i>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold"><?= sanitize($br['name']) ?></td>
                            <td><code><?= sanitize($br['slug']) ?></code></td>
                            <td><span class="badge bg-info text-dark"><?= (int)$br['product_count'] ?></span></td>
                            <td>
                                <?php if ($br['status'] === 'active'): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= SITE_URL ?>/admin/brands/edit.php?id=<?= (int)$br['id'] ?>" class="btn btn-outline-primary" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form method="POST" action="<?= SITE_URL ?>/admin/brands/delete.php" class="d-inline">
                                        <?php csrfField(); ?>
                                        <input type="hidden" name="id" value="<?= (int)$br['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-delete"
                                                data-confirm="Delete brand '<?= sanitize($br['name']) ?>'?" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
