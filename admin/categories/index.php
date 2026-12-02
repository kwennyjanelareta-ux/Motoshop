<?php
require_once '../../config/config.php';
requireRole(['admin']);

$pageTitle      = 'Categories';
$pageIcon       = 'fas fa-tags';
$pageBreadcrumb = ['Categories' => null];

$categories = [];
try {
    $categories = $pdo->query("
        SELECT c.*, COUNT(p.id) AS product_count
        FROM categories c
        LEFT JOIN products p ON p.category_id = c.id AND p.status != 'deleted'
        GROUP BY c.id
        ORDER BY c.name ASC
    ")->fetchAll();
} catch (PDOException $e) {
    flash('Error loading categories: ' . safeErrorMessage($e), 'error');
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted mb-0">Manage motorcycle parts categories.</p>
    <a href="<?= SITE_URL ?>/admin/categories/add.php" class="btn btn-danger">
        <i class="fas fa-plus me-1"></i> Add Category
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle datatable">
                <thead class="table-light">
                    <tr>
                        <th>Image</th>
                        <th>Name</th>
                        <th>Slug</th>
                        <th>Products</th>
                        <th>Status</th>
                        <th width="120">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td>
                                <?php if (!empty($cat['image'])): ?>
                                    <img src="<?= UPLOAD_URL . 'categories/' . urlencode($cat['image']) ?>"
                                         alt="<?= sanitize($cat['name']) ?>"
                                         class="rounded border" style="width:48px;height:48px;object-fit:cover;">
                                <?php else: ?>
                                    <div class="bg-light border rounded d-flex align-items-center justify-content-center text-muted" style="width:48px;height:48px;">
                                        <i class="fas fa-tags"></i>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold"><?= sanitize($cat['name']) ?></td>
                            <td><code><?= sanitize($cat['slug']) ?></code></td>
                            <td><span class="badge bg-info text-dark"><?= (int)$cat['product_count'] ?></span></td>
                            <td>
                                <?php if ($cat['status'] === 'active'): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= SITE_URL ?>/admin/categories/edit.php?id=<?= (int)$cat['id'] ?>" class="btn btn-outline-primary" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form method="POST" action="<?= SITE_URL ?>/admin/categories/delete.php" class="d-inline">
                                        <?php csrfField(); ?>
                                        <input type="hidden" name="id" value="<?= (int)$cat['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-delete"
                                                data-confirm="Delete category '<?= sanitize($cat['name']) ?>'?" title="Delete">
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
