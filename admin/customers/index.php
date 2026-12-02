<?php
require_once '../../config/config.php';
requireRole(['admin']);

$pageTitle      = 'Customers';
$pageIcon       = 'fas fa-users';
$pageBreadcrumb = ['Customers' => null];

$customers = [];
try {
    $customers = $pdo->query("
        SELECT u.*,
               COUNT(o.id) AS orders_count,
               COALESCE(SUM(CASE WHEN o.order_status != 'cancelled' THEN o.total ELSE 0 END), 0) AS total_spent
        FROM users u
        LEFT JOIN orders o ON o.user_id = u.id
        WHERE u.role = 'customer'
        GROUP BY u.id
        ORDER BY u.created_at DESC
    ")->fetchAll();
} catch (PDOException $e) {
    flash('Error loading customers: ' . safeErrorMessage($e), 'error');
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle datatable">
                <thead class="table-light">
                    <tr>
                        <th>Avatar</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Orders</th>
                        <th>Total Spent</th>
                        <th>Status</th>
                        <th width="140">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($customers as $cust): ?>
                        <tr>
                            <td>
                                <?php if (!empty($cust['avatar'])): ?>
                                    <img src="<?= UPLOAD_URL . 'avatars/' . urlencode($cust['avatar']) ?>"
                                         alt="" class="rounded-circle border" style="width:40px;height:40px;object-fit:cover;">
                                <?php else: ?>
                                    <div class="rounded-circle bg-secondary bg-opacity-10 text-secondary d-flex align-items-center justify-content-center" style="width:40px;height:40px;">
                                        <i class="fas fa-user"></i>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold"><?= sanitize($cust['name']) ?></td>
                            <td><?= sanitize($cust['email']) ?></td>
                            <td><?= sanitize($cust['phone'] ?? '—') ?></td>
                            <td><span class="badge bg-info text-dark"><?= (int)$cust['orders_count'] ?></span></td>
                            <td class="fw-semibold"><?= formatPrice((float)$cust['total_spent']) ?></td>
                            <td>
                                <?php if ($cust['status'] === 'active'): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <a href="<?= SITE_URL ?>/admin/customers/view.php?id=<?= (int)$cust['id'] ?>" class="btn btn-outline-primary" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <form method="POST" action="<?= SITE_URL ?>/admin/customers/toggle-status.php" class="d-inline">
                                        <?php csrfField(); ?>
                                        <input type="hidden" name="id" value="<?= (int)$cust['id'] ?>">
                                        <button type="submit" class="btn btn-outline-<?= $cust['status'] === 'active' ? 'warning' : 'success' ?>"
                                                title="<?= $cust['status'] === 'active' ? 'Deactivate' : 'Activate' ?>">
                                            <i class="fas fa-<?= $cust['status'] === 'active' ? 'user-slash' : 'user-check' ?>"></i>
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
