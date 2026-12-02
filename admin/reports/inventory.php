<?php
require_once '../../config/config.php';
requireRole(['admin']);

$pageTitle      = 'Inventory Report';
$pageIcon       = 'fas fa-warehouse';
$pageBreadcrumb = ['Reports' => null, 'Inventory' => null];

$products = [];
try {
    $products = $pdo->query("
        SELECT p.id, p.name, p.product_code, p.stock, p.status,
               c.name AS category_name,
               MAX(il.created_at) AS last_movement
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN inventory_logs il ON il.product_id = p.id
        WHERE p.status != 'deleted'
        GROUP BY p.id
        ORDER BY p.stock ASC, p.name ASC
    ")->fetchAll();
} catch (PDOException $e) {
    flash('Error loading inventory report: ' . safeErrorMessage($e), 'error');
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold"><i class="fas fa-boxes text-danger me-2"></i>Stock Levels Overview</span>
        <span class="small text-muted">Low stock threshold: &le; 5 units</span>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle datatable">
                <thead class="table-light">
                    <tr>
                        <th>Code</th>
                        <th>Product Name</th>
                        <th>Category</th>
                        <th>Current Stock</th>
                        <th>Stock Status</th>
                        <th>Last Movement</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $prod): ?>
                        <?php
                        $stock = (int)$prod['stock'];
                        $isLow = $stock <= 5;
                        $rowClass = $isLow ? 'table-danger' : '';
                        ?>
                        <tr class="<?= $rowClass ?>">
                            <td><code><?= sanitize($prod['product_code']) ?></code></td>
                            <td class="fw-semibold"><?= sanitize($prod['name']) ?></td>
                            <td><?= sanitize($prod['category_name'] ?? '—') ?></td>
                            <td class="fw-bold"><?= $stock ?></td>
                            <td>
                                <?php if ($stock <= 0): ?>
                                    <span class="badge bg-danger">Out</span>
                                <?php elseif ($stock <= 5): ?>
                                    <span class="badge bg-warning text-dark">Low</span>
                                <?php else: ?>
                                    <span class="badge bg-success">OK</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted">
                                <?= !empty($prod['last_movement']) ? formatDate($prod['last_movement'], 'M d, Y h:i A') : 'No movement' ?>
                            </td>
                            <td>
                                <a href="<?= SITE_URL ?>/admin/products/edit.php?id=<?= (int)$prod['id'] ?>" class="btn btn-sm btn-outline-dark">
                                    <i class="fas fa-edit me-1"></i>Adjust
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
