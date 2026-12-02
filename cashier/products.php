<?php
/**
 * Cashier Product Browser (Read-Only)
 * cashier/products.php
 */
require_once __DIR__ . '/../config/config.php';
requireRole(['admin', 'cashier']);

$search      = sanitize($_GET['q'] ?? '');
$category_id = (int)($_GET['category_id'] ?? 0);
$brand_id    = (int)($_GET['brand_id'] ?? 0);
$stock_filter = sanitize($_GET['stock'] ?? '');
$page        = max(1, (int)($_GET['page'] ?? 1));

$where  = ['1=1'];
$params = [];

if ($search !== '') {
    $where[]      = '(p.name LIKE :q1 OR p.product_code LIKE :q2)';
    $params[':q1'] = '%' . $search . '%';
    $params[':q2'] = '%' . $search . '%';
}
if ($category_id > 0) {
    $where[]        = 'p.category_id = :cid';
    $params[':cid'] = $category_id;
}
if ($brand_id > 0) {
    $where[]        = 'p.brand_id = :bid';
    $params[':bid'] = $brand_id;
}
if ($stock_filter === 'low') {
    $where[] = 'p.stock > 0 AND p.stock <= 5';
} elseif ($stock_filter === 'out') {
    $where[] = 'p.stock <= 0';
} elseif ($stock_filter === 'in') {
    $where[] = 'p.stock > 0';
}

$whereSql = implode(' AND ', $where);

try {
    $categories = $pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY name ASC")->fetchAll();
    $brands     = $pdo->query("SELECT id, name FROM brands WHERE status = 'active' ORDER BY name ASC")->fetchAll();

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $pag = paginate($total, RECORDS_PER_PAGE, $page);

    $stmt = $pdo->prepare(
        "SELECT p.*, c.name AS category_name, b.name AS brand_name
           FROM products p
           LEFT JOIN categories c ON c.id = p.category_id
           LEFT JOIN brands b ON b.id = p.brand_id
          WHERE {$whereSql}
          ORDER BY p.name ASC
          LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $pag['per_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pag['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $products = $stmt->fetchAll();
} catch (PDOException $e) {
    $categories = $brands = $products = [];
    $pag        = paginate(0, RECORDS_PER_PAGE, 1);
}

$pageTitle = 'Products (View Only)';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Filter Bar -->
<div class="card-dark p-3 mb-4">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label">Search Name / Code</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= htmlspecialchars($search) ?>" placeholder="Product name or code...">
        </div>
        <div class="col-md-3">
            <label class="form-label">Category</label>
            <select name="category_id" class="form-select form-select-sm">
                <option value="0">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>" <?= $category_id === (int)$cat['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cat['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">Brand</label>
            <select name="brand_id" class="form-select form-select-sm">
                <option value="0">All Brands</option>
                <?php foreach ($brands as $br): ?>
                <option value="<?= (int)$br['id'] ?>" <?= $brand_id === (int)$br['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($br['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">Stock</label>
            <select name="stock" class="form-select form-select-sm">
                <option value="">All Stock</option>
                <option value="in" <?= $stock_filter === 'in' ? 'selected' : '' ?>>In Stock</option>
                <option value="low" <?= $stock_filter === 'low' ? 'selected' : '' ?>>Low Stock (&le;5)</option>
                <option value="out" <?= $stock_filter === 'out' ? 'selected' : '' ?>>Out of Stock</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-accent btn-sm flex-fill">
                <i class="fas fa-search me-1"></i>Filter
            </button>
            <a href="<?= SITE_URL ?>/cashier/products.php" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>
</div>

<!-- Products Table (Read-Only) -->
<div class="card-dark">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-boxes me-2" style="color:var(--accent)"></i>Product Catalog (<?= number_format($pag['total']) ?>)</span>
        <span class="badge bg-secondary">Read-Only</span>
    </div>
    <div class="p-0">
        <?php if (empty($products)): ?>
            <div class="text-center py-5" style="color:var(--text-muted-custom)">
                <i class="fas fa-search fa-3x mb-3 d-block"></i>No products match your filter.
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th style="width:60px">Image</th>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Category</th>
                        <th>Brand</th>
                        <th class="text-end">Price</th>
                        <th class="text-center">Stock</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $p):
                        $stock = (int)$p['stock'];
                        $stockBadge = $stock <= 0 ? 'bg-danger' : ($stock <= 5 ? 'bg-warning text-dark' : 'bg-success');
                    ?>
                    <tr>
                        <td>
                            <?php if (!empty($p['image'])): ?>
                                <img src="<?= UPLOAD_URL ?>products/<?= htmlspecialchars($p['image']) ?>" alt="" style="width:42px; height:42px; object-fit:cover; border-radius:6px;">
                            <?php else: ?>
                                <div style="width:42px; height:42px; background:#2a3f5f; border-radius:6px; display:flex; align-items:center; justify-content:center; color:#5a7090;">
                                    <i class="fas fa-image"></i>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td><code style="color:#90e0ff"><?= htmlspecialchars($p['product_code']) ?></code></td>
                        <td class="fw-semibold"><?= htmlspecialchars($p['name']) ?></td>
                        <td><?= htmlspecialchars($p['category_name'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($p['brand_name'] ?? '—') ?></td>
                        <td class="text-end">
                            <?php if (!empty($p['sale_price']) && (float)$p['sale_price'] > 0 && (float)$p['sale_price'] < (float)$p['price']): ?>
                                <div class="fw-bold" style="color:#5cb85c"><?= formatPrice((float)$p['sale_price']) ?></div>
                                <small class="text-decoration-line-through" style="color:var(--text-muted-custom)"><?= formatPrice((float)$p['price']) ?></small>
                            <?php else: ?>
                                <span class="fw-bold"><?= formatPrice((float)$p['price']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><span class="badge <?= $stockBadge ?>"><?= $stock ?></span></td>
                        <td>
                            <span class="badge <?= $p['status'] === 'active' ? 'bg-success' : 'bg-secondary' ?>">
                                <?= htmlspecialchars(ucfirst($p['status'])) ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($pag['total_pages'] > 1):
        $qs = http_build_query(array_filter([
            'q'           => $search,
            'category_id' => $category_id ?: null,
            'brand_id'    => $brand_id ?: null,
            'stock'       => $stock_filter,
        ]));
        $prefix = $qs ? '?' . $qs . '&page=' : '?page=';
    ?>
    <div class="p-3 border-top d-flex justify-content-between align-items-center" style="border-color:var(--border-color)!important;">
        <small style="color:var(--text-muted-custom)">Page <?= $pag['current_page'] ?> of <?= $pag['total_pages'] ?></small>
        <nav>
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= !$pag['has_prev'] ? 'disabled' : '' ?>">
                    <a class="page-link bg-dark border-secondary text-light" href="<?= $prefix . $pag['prev_page'] ?>">Prev</a>
                </li>
                <?php for ($p = max(1, $pag['current_page'] - 2); $p <= min($pag['total_pages'], $pag['current_page'] + 2); $p++): ?>
                <li class="page-item <?= $p === $pag['current_page'] ? 'active' : '' ?>">
                    <a class="page-link <?= $p === $pag['current_page'] ? 'bg-danger border-danger' : 'bg-dark border-secondary text-light' ?>" href="<?= $prefix . $p ?>"><?= $p ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item <?= !$pag['has_next'] ? 'disabled' : '' ?>">
                    <a class="page-link bg-dark border-secondary text-light" href="<?= $prefix . $pag['next_page'] ?>">Next</a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
