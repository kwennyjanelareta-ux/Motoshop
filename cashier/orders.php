<?php
/**
 * Cashier Online Customer Orders
 * cashier/orders.php
 */
require_once __DIR__ . '/../config/config.php';
requireRole(['admin', 'cashier']);

$cashier_id = (int)$_SESSION['user_id'];

// ─── Handle Status Update ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_id'], $_POST['new_status'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash('Invalid security token.', 'error');
        redirect(SITE_URL . '/cashier/orders.php');
    }

    $order_id   = (int)$_POST['order_id'];
    $new_status = sanitize($_POST['new_status']);
    $allowed_transitions = [
        'pending'          => ['confirmed'],
        'confirmed'        => ['processing'],
        'processing'       => ['ready_for_pickup', 'out_for_delivery'],
        'ready_for_pickup' => ['completed'],
        'out_for_delivery' => ['completed'],
    ];

    try {
        $stmt = $pdo->prepare("SELECT id, order_number, order_status, user_id FROM orders WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $order_id]);
        $order = $stmt->fetch();

        if ($order && isset($allowed_transitions[$order['order_status']]) && in_array($new_status, $allowed_transitions[$order['order_status']], true)) {
            $pdo->prepare("UPDATE orders SET order_status = :status, updated_at = NOW() WHERE id = :id")
                ->execute([':status' => $new_status, ':id' => $order_id]);

            logActivity($pdo, $cashier_id, 'order_status', "Updated order #{$order['order_number']} from {$order['order_status']} to {$new_status}");
            if (!empty($order['user_id'])) {
                $label = ucwords(str_replace('_', ' ', $new_status));
                sendNotification($pdo, (int)$order['user_id'], "Order #{$order['order_number']} Updated", "Your order status is now: {$label}.", 'order');
            }
            sendOrderStatusEmail($pdo, $order_id, $new_status);
            flash("Order #{$order['order_number']} updated to " . ucwords(str_replace('_', ' ', $new_status)) . ".");
        } else {
            flash('Invalid order status transition.', 'error');
        }
    } catch (PDOException $e) {
        flash('Failed to update order status.', 'error');
    }
    redirect(SITE_URL . '/cashier/orders.php' . (!empty($_GET['status']) ? '?status=' . urlencode($_GET['status']) : ''));
}

// ─── Filters & Pagination ─────────────────────────────────────────────────
$status_filter = sanitize($_GET['status'] ?? '');
$search        = sanitize($_GET['q'] ?? '');
$page          = max(1, (int)($_GET['page'] ?? 1));

$where  = ['1=1'];
$params = [];

if ($status_filter !== '') {
    $where[]           = 'o.order_status = :status';
    $params[':status'] = $status_filter;
}
if ($search !== '') {
    $where[]      = '(o.order_number LIKE :q1 OR o.shipping_name LIKE :q2)';
    $params[':q1'] = '%' . $search . '%';
    $params[':q2'] = '%' . $search . '%';
}

$whereSql = implode(' AND ', $where);

try {
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $pag = paginate($total, RECORDS_PER_PAGE, $page);

    $stmt = $pdo->prepare(
        "SELECT o.*, u.name AS account_name
           FROM orders o
           LEFT JOIN users u ON u.id = o.user_id
          WHERE {$whereSql}
          ORDER BY o.created_at DESC
          LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $pag['per_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pag['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $orders = $stmt->fetchAll();
} catch (PDOException $e) {
    $orders = [];
    $pag    = paginate(0, RECORDS_PER_PAGE, 1);
}

$pageTitle = 'Customer Orders';
require_once __DIR__ . '/includes/header.php';
renderFlash();
?>

<div class="alert alert-dark-info d-flex align-items-center gap-2 mb-3">
    <i class="fas fa-info-circle"></i>
    <small>Note: Cashiers can confirm and prepare orders. GCash payment verification is restricted to Administrators.</small>
</div>

<!-- Filter Bar -->
<div class="card-dark p-3 mb-4">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label">Search Order # / Customer</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= htmlspecialchars($search) ?>" placeholder="ORD- or customer name...">
        </div>
        <div class="col-md-4">
            <label class="form-label">Order Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">All Statuses</option>
                <?php
                $statuses = ['pending', 'confirmed', 'processing', 'ready_for_pickup', 'out_for_delivery', 'completed', 'cancelled'];
                foreach ($statuses as $st):
                ?>
                <option value="<?= $st ?>" <?= $status_filter === $st ? 'selected' : '' ?>>
                    <?= ucwords(str_replace('_', ' ', $st)) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-accent btn-sm flex-fill">
                <i class="fas fa-filter me-1"></i>Filter
            </button>
            <a href="<?= SITE_URL ?>/cashier/orders.php" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>
</div>

<!-- Orders Table -->
<div class="card-dark">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-box-open me-2" style="color:var(--accent)"></i>Online Customer Orders (<?= number_format($pag['total']) ?>)</span>
    </div>
    <div class="p-0">
        <?php if (empty($orders)): ?>
            <div class="text-center py-5" style="color:var(--text-muted-custom)">
                <i class="fas fa-box-open fa-3x mb-3 d-block"></i>No customer orders found.
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Payment Status</th>
                        <th>Order Status</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $o):
                        $payBadge = match ($o['payment_status']) {
                            'paid'   => 'bg-success',
                            'failed' => 'bg-danger',
                            default  => 'bg-warning text-dark',
                        };
                        $ordBadge = match ($o['order_status']) {
                            'pending'          => 'bg-warning text-dark',
                            'confirmed'        => 'bg-info text-dark',
                            'processing'       => 'bg-primary',
                            'ready_for_pickup' => 'bg-success',
                            'out_for_delivery' => 'bg-info text-dark',
                            'completed'        => 'bg-success',
                            'cancelled'        => 'bg-danger',
                            default            => 'bg-secondary',
                        };
                    ?>
                    <tr>
                        <td><code style="color:#ffd166"><?= htmlspecialchars($o['order_number']) ?></code></td>
                        <td>
                            <div class="fw-semibold"><?= htmlspecialchars($o['shipping_name']) ?></div>
                            <small style="color:var(--text-muted-custom)"><?= htmlspecialchars($o['shipping_phone']) ?></small>
                        </td>
                        <td><strong style="color:#5cb85c"><?= formatPrice((float)$o['total']) ?></strong></td>
                        <td>
                            <span class="badge bg-secondary text-uppercase"><?= htmlspecialchars($o['payment_method']) ?></span>
                        </td>
                        <td><span class="badge <?= $payBadge ?>"><?= htmlspecialchars(ucfirst($o['payment_status'])) ?></span></td>
                        <td><span class="badge <?= $ordBadge ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $o['order_status']))) ?></span></td>
                        <td style="color:var(--text-muted-custom); font-size:.82rem"><?= date('M d, Y h:i A', strtotime($o['created_at'])) ?></td>
                        <td>
                            <div class="d-flex gap-1 flex-wrap">
                                <a href="<?= SITE_URL ?>/cashier/order-detail.php?id=<?= (int)$o['id'] ?>" class="btn btn-sm btn-outline-info" title="View Order">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <?php if ($o['order_status'] === 'pending'): ?>
                                <form method="POST" class="d-inline">
                                    <?php csrfField(); ?>
                                    <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                    <input type="hidden" name="new_status" value="confirmed">
                                    <button type="submit" class="btn btn-sm btn-success" title="Confirm Order">
                                        <i class="fas fa-check me-1"></i>Confirm
                                    </button>
                                </form>
                                <?php elseif ($o['order_status'] === 'confirmed'): ?>
                                <form method="POST" class="d-inline">
                                    <?php csrfField(); ?>
                                    <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                    <input type="hidden" name="new_status" value="processing">
                                    <button type="submit" class="btn btn-sm btn-primary" title="Start Processing">
                                        <i class="fas fa-cog me-1"></i>Process
                                    </button>
                                </form>
                                <?php elseif ($o['order_status'] === 'processing'): ?>
                                <form method="POST" class="d-inline">
                                    <?php csrfField(); ?>
                                    <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                    <input type="hidden" name="new_status" value="ready_for_pickup">
                                    <button type="submit" class="btn btn-sm btn-warning text-dark" title="Mark Ready for Pickup">
                                        <i class="fas fa-box me-1"></i>Mark Ready
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($pag['total_pages'] > 1):
        $qs = http_build_query(array_filter(['q' => $search, 'status' => $status_filter]));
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

<div class="d-flex justify-content-end align-items-center mt-2">
    <div class="form-check form-switch mb-0">
        <input class="form-check-input" type="checkbox" id="cashierAutoRefresh" checked>
        <label class="form-check-label small text-light opacity-75" for="cashierAutoRefresh">
            Auto-refresh orders (<span id="cashierRefreshSec">20</span>s)
        </label>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const toggle = document.getElementById('cashierAutoRefresh');
    const cdEl   = document.getElementById('cashierRefreshSec');
    let sec = 20;
    setInterval(function () {
        if (!toggle || !toggle.checked) return;
        sec--;
        if (cdEl) cdEl.textContent = sec;
        if (sec <= 0) location.reload();
    }, 1000);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
