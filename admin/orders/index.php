<?php
require_once '../../config/config.php';
requireRole(['admin']);

$pageTitle      = 'Orders';
$pageIcon       = 'fas fa-shopping-bag';
$pageBreadcrumb = ['Orders' => null];

$statusFilter  = trim($_GET['status'] ?? '');
$paymentFilter = trim($_GET['payment_method'] ?? '');
$dateFrom      = trim($_GET['date_from'] ?? '');
$dateTo        = trim($_GET['date_to'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));

$where  = ['1=1'];
$params = [];

$validStatuses = ['pending', 'confirmed', 'processing', 'ready_for_pickup', 'out_for_delivery', 'completed', 'cancelled'];
if (in_array($statusFilter, $validStatuses, true)) {
    $where[]           = 'o.order_status = :status';
    $params[':status'] = $statusFilter;
}
if (in_array($paymentFilter, ['gcash', 'cod'], true)) {
    $where[]           = 'o.payment_method = :pm';
    $params[':pm']     = $paymentFilter;
}
if ($dateFrom !== '') {
    $where[]             = 'DATE(o.created_at) >= :dfrom';
    $params[':dfrom']    = $dateFrom;
}
if ($dateTo !== '') {
    $where[]           = 'DATE(o.created_at) <= :dto';
    $params[':dto']    = $dateTo;
}

$whereSql = implode(' AND ', $where);
$orders   = [];
$pag      = paginate(0, RECORDS_PER_PAGE, 1);

try {
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE {$whereSql}");
    $cntStmt->execute($params);
    $total = (int)$cntStmt->fetchColumn();

    $pag = paginate($total, RECORDS_PER_PAGE, $page);

    $sql = "SELECT o.*, COALESCE(u.name, o.shipping_name) AS customer_name,
                   (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.id) AS items_count
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            WHERE {$whereSql}
            ORDER BY o.created_at DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $pag['per_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pag['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $orders = $stmt->fetchAll();
} catch (PDOException $e) {
    flash('Error loading orders: ' . safeErrorMessage($e), 'error');
}

require_once __DIR__ . '/../includes/header.php';

function renderOrderBadge(string $status): string {
    $map = [
        'pending'          => 'warning text-dark',
        'confirmed'        => 'info text-dark',
        'processing'       => 'primary',
        'ready_for_pickup' => 'secondary',
        'out_for_delivery' => 'primary',
        'completed'        => 'success',
        'cancelled'        => 'danger',
    ];
    return '<span class="badge bg-' . ($map[$status] ?? 'secondary') . '">' . sanitize(ucwords(str_replace('_', ' ', $status))) . '</span>';
}

function renderPaymentBadge(string $status): string {
    $map = ['pending' => 'warning text-dark', 'paid' => 'success', 'failed' => 'danger'];
    return '<span class="badge bg-' . ($map[$status] ?? 'secondary') . '">' . sanitize(ucfirst($status)) . '</span>';
}
?>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Order Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <?php foreach ($validStatuses as $st): ?>
                        <option value="<?= $st ?>" <?= $statusFilter === $st ? 'selected' : '' ?>>
                            <?= ucwords(str_replace('_', ' ', $st)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Payment Method</label>
                <select name="payment_method" class="form-select form-select-sm">
                    <option value="">All Methods</option>
                    <option value="gcash" <?= $paymentFilter === 'gcash' ? 'selected' : '' ?>>GCash</option>
                    <option value="cod" <?= $paymentFilter === 'cod' ? 'selected' : '' ?>>COD</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Date From</label>
                <input type="date" name="date_from" class="form-control form-control-sm" value="<?= sanitize($dateFrom) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Date To</label>
                <input type="date" name="date_to" class="form-control form-control-sm" value="<?= sanitize($dateTo) ?>">
            </div>
            <div class="col-md-3 d-flex gap-1">
                <button type="submit" class="btn btn-dark btn-sm w-100"><i class="fas fa-filter me-1"></i>Filter</button>
                <a href="<?= SITE_URL ?>/admin/orders/index.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Orders Table -->
<div class="card border-0 shadow-sm">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Items</th>
                        <th>Total</th>
                        <th>Method</th>
                        <th>Payment</th>
                        <th>Order Status</th>
                        <th>Date</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">No orders found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($orders as $ord): ?>
                            <tr>
                                <td class="fw-semibold"><?= sanitize($ord['order_number']) ?></td>
                                <td><?= sanitize($ord['customer_name']) ?></td>
                                <td><span class="badge bg-light text-dark border"><?= (int)$ord['items_count'] ?></span></td>
                                <td class="fw-bold"><?= formatPrice((float)$ord['total']) ?></td>
                                <td><span class="text-uppercase small fw-semibold"><?= sanitize($ord['payment_method']) ?></span></td>
                                <td><?= renderPaymentBadge($ord['payment_status']) ?></td>
                                <td><?= renderOrderBadge($ord['order_status']) ?></td>
                                <td class="small text-muted"><?= formatDate($ord['created_at'], 'M d, Y h:i A') ?></td>
                                <td>
                                    <a href="<?= SITE_URL ?>/admin/orders/view.php?id=<?= (int)$ord['id'] ?>" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-eye me-1"></i>View
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pag['total_pages'] > 1): ?>
            <?php
            $qs = http_build_query(array_filter([
                'status'         => $statusFilter,
                'payment_method' => $paymentFilter,
                'date_from'      => $dateFrom,
                'date_to'        => $dateTo,
            ]));
            $prefix = $qs ? '?' . $qs . '&page=' : '?page=';
            ?>
            <nav class="mt-3">
                <ul class="pagination pagination-sm justify-content-end mb-0">
                    <li class="page-item <?= !$pag['has_prev'] ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $prefix . $pag['prev_page'] ?>">Previous</a>
                    </li>
                    <?php for ($p = 1; $p <= $pag['total_pages']; $p++): ?>
                        <li class="page-item <?= $p === $pag['current_page'] ? 'active' : '' ?>">
                            <a class="page-link" href="<?= $prefix . $p ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= !$pag['has_next'] ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= $prefix . $pag['next_page'] ?>">Next</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    </div>
</div>

<div class="d-flex justify-content-end align-items-center gap-2 mt-3">
    <div class="form-check form-switch mb-0">
        <input class="form-check-input" type="checkbox" id="autoRefreshToggle" checked>
        <label class="form-check-label small text-muted" for="autoRefreshToggle">
            Auto-refresh orders (<span id="autoRefreshCountdown">20</span>s)
        </label>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const toggle = document.getElementById('autoRefreshToggle');
    const cdEl   = document.getElementById('autoRefreshCountdown');
    let sec = 20;
    setInterval(function () {
        if (!toggle || !toggle.checked) return;
        sec--;
        if (cdEl) cdEl.textContent = sec;
        if (sec <= 0) location.reload();
    }, 1000);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
