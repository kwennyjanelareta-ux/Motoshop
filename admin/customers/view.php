<?php
require_once '../../config/config.php';
requireRole(['admin']);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    flash('Invalid customer ID.', 'error');
    redirect(SITE_URL . '/admin/customers/index.php');
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id AND role = 'customer' LIMIT 1");
$stmt->execute([':id' => $id]);
$customer = $stmt->fetch();

if (!$customer) {
    flash('Customer not found.', 'error');
    redirect(SITE_URL . '/admin/customers/index.php');
}

$ordStmt = $pdo->prepare("
    SELECT o.*,
           (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.id) AS items_count
    FROM orders o
    WHERE o.user_id = :uid
    ORDER BY o.created_at DESC
");
$ordStmt->execute([':uid' => $id]);
$orders = $ordStmt->fetchAll();

$totalSpent = 0.0;
foreach ($orders as $o) {
    if ($o['order_status'] !== 'cancelled') {
        $totalSpent += (float)$o['total'];
    }
}

$pageTitle      = 'Customer: ' . $customer['name'];
$pageIcon       = 'fas fa-user';
$pageBreadcrumb = ['Customers' => SITE_URL . '/admin/customers/index.php', $customer['name'] => null];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-md-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-bold"><i class="fas fa-id-card text-danger me-2"></i>Profile</span>
                <span class="badge bg-<?= $customer['status'] === 'active' ? 'success' : 'secondary' ?>">
                    <?= sanitize(ucfirst($customer['status'])) ?>
                </span>
            </div>
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <?php if (!empty($customer['avatar'])): ?>
                        <img src="<?= UPLOAD_URL . 'avatars/' . urlencode($customer['avatar']) ?>"
                             alt="" class="rounded-circle border" style="width:64px;height:64px;object-fit:cover;">
                    <?php else: ?>
                        <div class="rounded-circle bg-secondary bg-opacity-10 text-secondary d-flex align-items-center justify-content-center" style="width:64px;height:64px;font-size:1.5rem;">
                            <i class="fas fa-user"></i>
                        </div>
                    <?php endif; ?>
                    <div>
                        <h5 class="fw-bold mb-0"><?= sanitize($customer['name']) ?></h5>
                        <div class="text-muted small">Joined <?= formatDate($customer['created_at']) ?></div>
                    </div>
                </div>
                <table class="table table-sm table-borderless mb-3">
                    <tr><th width="30%">Email:</th><td><?= sanitize($customer['email']) ?></td></tr>
                    <tr><th>Phone:</th><td><?= sanitize($customer['phone'] ?? '—') ?></td></tr>
                    <tr><th>Address:</th><td><?= sanitize($customer['address'] ?? '—') ?></td></tr>
                    <tr><th>Orders:</th><td class="fw-bold"><?= count($orders) ?></td></tr>
                    <tr><th>Total Spent:</th><td class="fw-bold text-success"><?= formatPrice($totalSpent) ?></td></tr>
                </table>
                <form method="POST" action="<?= SITE_URL ?>/admin/customers/toggle-status.php">
                    <?php csrfField(); ?>
                    <input type="hidden" name="id" value="<?= (int)$customer['id'] ?>">
                    <input type="hidden" name="redirect" value="view">
                    <button type="submit" class="btn btn-sm btn-outline-<?= $customer['status'] === 'active' ? 'warning' : 'success' ?>">
                        <i class="fas fa-<?= $customer['status'] === 'active' ? 'user-slash' : 'user-check' ?> me-1"></i>
                        <?= $customer['status'] === 'active' ? 'Deactivate Account' : 'Activate Account' ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-md-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold"><i class="fas fa-shopping-bag text-danger me-2"></i>Order History</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Order #</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($orders)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No orders placed yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($orders as $ord): ?>
                                <tr>
                                    <td class="fw-semibold"><?= sanitize($ord['order_number']) ?></td>
                                    <td><?= (int)$ord['items_count'] ?></td>
                                    <td class="fw-semibold"><?= formatPrice((float)$ord['total']) ?></td>
                                    <td><span class="badge bg-dark"><?= sanitize(ucwords(str_replace('_', ' ', $ord['order_status']))) ?></span></td>
                                    <td class="small text-muted"><?= formatDate($ord['created_at']) ?></td>
                                    <td>
                                        <a href="<?= SITE_URL ?>/admin/orders/view.php?id=<?= (int)$ord['id'] ?>" class="btn btn-sm btn-outline-danger">View</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
