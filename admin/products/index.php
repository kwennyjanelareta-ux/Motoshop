<?php
require_once '../../config/config.php';
requireRole(['admin']);

$pageTitle      = 'Products';
$pageIcon       = 'fas fa-box-open';
$pageBreadcrumb = ['Products' => null];

$search     = trim($_GET['search'] ?? '');
$catFilter  = (int)($_GET['category_id'] ?? 0);
$brandFilter= (int)($_GET['brand_id'] ?? 0);
$statusFilter = trim($_GET['status'] ?? '');

$categories = [];
$brands     = [];
$products   = [];

try {
    $categories = $pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY name ASC")->fetchAll();
    $brands     = $pdo->query("SELECT id, name FROM brands WHERE status = 'active' ORDER BY name ASC")->fetchAll();

    $where  = ["p.status != 'deleted'"];
    $params = [];

    if ($search !== '') {
        $where[] = "(p.name LIKE :search OR p.product_code LIKE :search2)";
        $params[':search']  = '%' . $search . '%';
        $params[':search2'] = '%' . $search . '%';
    }
    if ($catFilter > 0) {
        $where[] = "p.category_id = :cat_id";
        $params[':cat_id'] = $catFilter;
    }
    if ($brandFilter > 0) {
        $where[] = "p.brand_id = :brand_id";
        $params[':brand_id'] = $brandFilter;
    }
    if (in_array($statusFilter, ['active', 'inactive'], true)) {
        $where[] = "p.status = :status";
        $params[':status'] = $statusFilter;
    }

    $sql = "SELECT p.*, c.name AS category_name, b.name AS brand_name
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            LEFT JOIN brands b ON b.id = p.brand_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY p.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();
} catch (PDOException $e) {
    flash('Error loading products: ' . safeErrorMessage($e), 'error');
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted mb-0">Manage your motorcycle parts &amp; accessories catalog.</p>
    <a href="<?= SITE_URL ?>/admin/products/add.php" class="btn btn-danger">
        <i class="fas fa-plus me-1"></i> Add Product
    </a>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Search</label>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Name or Code..." value="<?= sanitize($search) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Category</label>
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= $catFilter === (int)$cat['id'] ? 'selected' : '' ?>>
                            <?= sanitize($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Brand</label>
                <select name="brand_id" class="form-select form-select-sm">
                    <option value="">All Brands</option>
                    <?php foreach ($brands as $br): ?>
                        <option value="<?= (int)$br['id'] ?>" <?= $brandFilter === (int)$br['id'] ? 'selected' : '' ?>>
                            <?= sanitize($br['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-dark btn-sm w-100"><i class="fas fa-filter me-1"></i>Filter</button>
                <a href="<?= SITE_URL ?>/admin/products/index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Products Table -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="small text-muted">Selected: <strong id="selectedProductsCount">0</strong></span>
            <button type="button" class="btn btn-sm btn-danger bulk-action-btn" data-action="delete" disabled>
                <i class="fas fa-trash me-1"></i>Delete Selected
            </button>
            <button type="button" class="btn btn-sm btn-outline-success bulk-action-btn" data-action="activate" disabled>
                <i class="fas fa-check me-1"></i>Activate
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary bulk-action-btn" data-action="deactivate" disabled>
                <i class="fas fa-ban me-1"></i>Deactivate
            </button>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle datatable">
                <thead class="table-light">
                    <tr>
                        <th style="width: 36px;" class="no-sort">
                            <input type="checkbox" class="form-check-input border-danger" id="selectAllProducts" title="Select All">
                        </th>
                        <th>Image</th>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Category</th>
                        <th>Brand</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Status</th>
                        <th width="140">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $prod): ?>
                        <tr>
                            <td>
                                <input type="checkbox" class="form-check-input border-danger prod-checkbox" value="<?= (int)$prod['id'] ?>">
                            </td>
                            <td>
                                <?php if (!empty($prod['image'])): ?>
                                    <img src="<?= UPLOAD_URL . 'products/' . urlencode($prod['image']) ?>"
                                         alt="<?= sanitize($prod['name']) ?>"
                                         class="rounded border" style="width:50px;height:50px;object-fit:cover;">
                                <?php else: ?>
                                    <div class="bg-light border rounded d-flex align-items-center justify-content-center text-muted" style="width:50px;height:50px;">
                                        <i class="fas fa-image"></i>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><code><?= sanitize($prod['product_code']) ?></code></td>
                            <td>
                                <div class="fw-semibold"><?= sanitize($prod['name']) ?></div>
                                <?php if (!empty($prod['featured'])): ?>
                                    <span class="badge bg-warning text-dark" style="font-size:.65rem;"><i class="fas fa-star me-1"></i>Featured</span>
                                <?php endif; ?>
                            </td>
                            <td><?= sanitize($prod['category_name'] ?? '—') ?></td>
                            <td><?= sanitize($prod['brand_name'] ?? '—') ?></td>
                            <td>
                                <?php if (!empty($prod['sale_price']) && (float)$prod['sale_price'] > 0): ?>
                                    <div class="fw-bold text-danger"><?= formatPrice((float)$prod['sale_price']) ?></div>
                                    <small class="text-muted text-decoration-line-through"><?= formatPrice((float)$prod['price']) ?></small>
                                <?php else: ?>
                                    <span class="fw-semibold"><?= formatPrice((float)$prod['price']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int)$prod['stock'] <= 0): ?>
                                    <span class="badge bg-danger">0 (Out)</span>
                                <?php elseif ((int)$prod['stock'] <= 5): ?>
                                    <span class="badge bg-warning text-dark"><?= (int)$prod['stock'] ?> (Low)</span>
                                <?php else: ?>
                                    <span class="fw-semibold"><?= (int)$prod['stock'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($prod['status'] === 'active'): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= SITE_URL ?>/product.php?slug=<?= urlencode($prod['slug']) ?>" target="_blank" class="btn btn-outline-secondary" title="View on Store">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="<?= SITE_URL ?>/admin/products/edit.php?id=<?= (int)$prod['id'] ?>" class="btn btn-outline-primary" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form method="POST" action="<?= SITE_URL ?>/admin/products/delete.php" class="d-inline">
                                        <?php csrfField(); ?>
                                        <input type="hidden" name="id" value="<?= (int)$prod['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-delete" data-confirm="Delete product '<?= sanitize($prod['name']) ?>'?" title="Delete">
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

<form id="bulkActionForm" method="POST" action="<?= SITE_URL ?>/admin/products/bulk-action.php" class="d-none">
    <?php csrfField(); ?>
    <input type="hidden" name="bulk_action" id="bulkActionInput" value="">
    <div id="bulkIdsContainer"></div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const selectAll = document.getElementById('selectAllProducts');
    const countEl   = document.getElementById('selectedProductsCount');
    const bulkBtns  = document.querySelectorAll('.bulk-action-btn');

    function getCheckedBoxes() {
        return Array.from(document.querySelectorAll('.prod-checkbox:checked'));
    }

    function updateBulkUI() {
        const checked = getCheckedBoxes();
        const allBoxes = document.querySelectorAll('.prod-checkbox');
        if (countEl) countEl.textContent = checked.length;
        bulkBtns.forEach(btn => btn.disabled = checked.length === 0);
        if (selectAll && allBoxes.length > 0) {
            selectAll.checked = checked.length === allBoxes.length;
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            document.querySelectorAll('.prod-checkbox').forEach(cb => {
                cb.checked = selectAll.checked;
            });
            updateBulkUI();
        });
    }

    document.addEventListener('change', function (e) {
        if (e.target.classList.contains('prod-checkbox')) {
            updateBulkUI();
        }
    });

    bulkBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            const action  = this.dataset.action;
            const checked = getCheckedBoxes();
            if (checked.length === 0) return;

            if (action === 'delete' && !confirm('Delete ' + checked.length + ' selected product(s)?')) {
                return;
            }
            if (action !== 'delete' && !confirm('Apply "' + action + '" to ' + checked.length + ' selected product(s)?')) {
                return;
            }

            document.getElementById('bulkActionInput').value = action;
            const container = document.getElementById('bulkIdsContainer');
            container.innerHTML = '';
            checked.forEach(cb => {
                const inp = document.createElement('input');
                inp.type  = 'hidden';
                inp.name  = 'ids[]';
                inp.value = cb.value;
                container.appendChild(inp);
            });
            document.getElementById('bulkActionForm').submit();
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
