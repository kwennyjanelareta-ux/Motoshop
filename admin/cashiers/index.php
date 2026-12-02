<?php
require_once '../../config/config.php';
requireRole(['admin']);

$pageTitle      = 'Cashiers';
$pageIcon       = 'fas fa-cash-register';
$pageBreadcrumb = ['Cashiers' => null];

$cashiers = [];
try {
    $cashiers = $pdo->query("
        SELECT u.*,
               COUNT(t.id) AS txn_count,
               COALESCE(SUM(CASE WHEN t.status = 'completed' THEN t.total ELSE 0 END), 0) AS total_sales
        FROM users u
        LEFT JOIN transactions t ON t.cashier_id = u.id
        WHERE u.role = 'cashier'
        GROUP BY u.id
        ORDER BY u.created_at DESC
    ")->fetchAll();
} catch (PDOException $e) {
    flash('Error loading cashiers: ' . safeErrorMessage($e), 'error');
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted mb-0">Manage POS cashier accounts.</p>
    <a href="<?= SITE_URL ?>/admin/cashiers/add.php" class="btn btn-danger">
        <i class="fas fa-plus me-1"></i> Add Cashier
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle datatable">
                <thead class="table-light">
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Transactions</th>
                        <th>Total Sales</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th width="120">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cashiers as $cashier): ?>
                        <tr>
                            <td class="fw-semibold"><?= sanitize($cashier['name']) ?></td>
                            <td><?= sanitize($cashier['email']) ?></td>
                            <td><?= sanitize($cashier['phone'] ?? '—') ?></td>
                            <td><span class="badge bg-info text-dark"><?= (int)$cashier['txn_count'] ?></span></td>
                            <td class="fw-semibold"><?= formatPrice((float)$cashier['total_sales']) ?></td>
                            <td>
                                <?php if ($cashier['status'] === 'active'): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= formatDate($cashier['created_at']) ?></td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= SITE_URL ?>/admin/cashiers/edit.php?id=<?= (int)$cashier['id'] ?>" class="btn btn-outline-primary" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form method="POST" action="<?= SITE_URL ?>/admin/cashiers/delete.php" class="d-inline">
                                        <?php csrfField(); ?>
                                        <input type="hidden" name="id" value="<?= (int)$cashier['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-delete"
                                                data-confirm="Delete/deactivate cashier '<?= sanitize($cashier['name']) ?>'?" title="Delete">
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
