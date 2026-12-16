<?php
require_once '../../config/config.php';
requireRole(['admin']);

$pageTitle      = 'Riders';
$pageIcon       = 'fas fa-motorcycle';
$pageBreadcrumb = ['Riders' => null];

$riders = [];
try {
    $riders = $pdo->query("
        SELECT u.*,
               COUNT(o.id) AS delivery_count,
               COALESCE(SUM(CASE WHEN o.order_status = 'completed' AND o.payment_method = 'cod' AND o.payment_status = 'paid' THEN o.total ELSE 0 END), 0) AS cod_collected
        FROM users u
        LEFT JOIN orders o ON o.rider_id = u.id
        WHERE u.role = 'rider'
        GROUP BY u.id
        ORDER BY u.created_at DESC
    ")->fetchAll();
} catch (PDOException $e) {
    flash('Error loading riders: ' . $e->getMessage(), 'error');
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted mb-0">Manage delivery rider accounts for COD &amp; order deliveries.</p>
    <a href="<?= SITE_URL ?>/admin/riders/add.php" class="btn btn-danger">
        <i class="fas fa-plus me-1"></i> Add Rider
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
                        <th>Deliveries</th>
                        <th>COD Collected</th>
                        <th>Status</th>
                        <th width="130">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($riders as $r): ?>
                        <tr>
                            <td class="fw-semibold"><?= sanitize($r['name']) ?></td>
                            <td><?= sanitize($r['email']) ?></td>
                            <td><?= sanitize($r['phone'] ?? '-') ?></td>
                            <td><?= (int)$r['delivery_count'] ?></td>
                            <td class="fw-bold text-danger"><?= formatPrice((float)$r['cod_collected']) ?></td>
                            <td>
                                <span class="badge bg-<?= $r['status'] === 'active' ? 'success' : 'secondary' ?>">
                                    <?= ucfirst($r['status']) ?>
                                </span>
                            </td>
                            <td>
                                <a href="<?= SITE_URL ?>/admin/riders/edit.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-edit"></i></a>
                                <form method="POST" action="<?= SITE_URL ?>/admin/riders/delete.php" class="d-inline" onsubmit="return confirm('Delete this rider account?');">
                                    <?php csrfField(); ?>
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
