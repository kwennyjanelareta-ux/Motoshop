<?php
require_once __DIR__ . '/../config/config.php';

requireRole([ROLE_CUSTOMER]);

$pageTitle = 'My Orders';
$userId    = (int)$_SESSION['user_id'];
$status    = $_GET['status'] ?? 'all';
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 10;

$allowedStatuses = ['pending', 'confirmed', 'processing', 'ready_for_pickup', 'out_for_delivery', 'completed', 'cancelled'];

$where  = ['o.user_id = :uid'];
$params = [':uid' => $userId];

if (in_array($status, $allowedStatuses, true)) {
    $where[]           = 'o.order_status = :status';
    $params[':status'] = $status;
}

$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE $whereSql");
$countStmt->execute($params);
$totalOrders = (int)$countStmt->fetchColumn();

$pagination = paginate($totalOrders, $perPage, $page);

$sql = "SELECT o.*,
               (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.id) AS items_count
        FROM orders o
        WHERE $whereSql
        ORDER BY o.created_at DESC
        LIMIT :limit OFFSET :offset";

$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
$stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
$stmt->execute();
$orders = $stmt->fetchAll();

function orderStatusBadge(string $st): string {
    $map = [
        'pending'          => ['bg-warning text-dark', 'Pending'],
        'confirmed'        => ['bg-info text-dark', 'Confirmed'],
        'processing'       => ['bg-primary', 'Processing'],
        'ready_for_pickup' => ['bg-secondary', 'Ready for Pickup'],
        'out_for_delivery' => ['bg-dark', 'Out for Delivery'],
        'completed'        => ['bg-success', 'Completed'],
        'cancelled'        => ['bg-danger', 'Cancelled'],
    ];
    [$cls, $label] = $map[$st] ?? ['bg-secondary', ucfirst($st)];
    return '<span class="badge ' . $cls . '">' . $label . '</span>';
}

include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="<?php echo SITE_URL; ?>/index.php" class="text-decoration-none text-danger">Home</a></li>
                <li class="breadcrumb-item active">My Orders</li>
            </ol>
        </nav>
        <h2 class="fw-bold mb-0"><i class="fas fa-box me-2 text-danger"></i>My Orders</h2>
    </div>

    <form method="GET" action="<?php echo SITE_URL; ?>/customer/orders.php" class="d-flex align-items-center gap-2 mt-2 mt-md-0">
        <label for="statusFilter" class="small text-muted mb-0">Filter:</label>
        <select name="status" id="statusFilter" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
            <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All Statuses</option>
            <?php foreach ($allowedStatuses as $st): ?>
                <option value="<?php echo $st; ?>" <?php echo $status === $st ? 'selected' : ''; ?>>
                    <?php echo ucwords(str_replace('_', ' ', $st)); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<?php if (empty($orders)): ?>
    <div class="card border-0 shadow-sm p-5 text-center">
        <i class="fas fa-box-open fa-4x text-muted mb-3"></i>
        <h5 class="fw-bold">No orders found</h5>
        <p class="text-muted">You haven't placed any orders matching this filter yet.</p>
        <div>
            <a href="<?php echo SITE_URL; ?>/products.php" class="btn btn-danger">Shop Now</a>
        </div>
    </div>
<?php else: ?>
    <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Order #</th>
                        <th>Date</th>
                        <th>Items</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $o): ?>
                        <tr>
                            <td class="fw-bold"><?php echo sanitize($o['order_number']); ?></td>
                            <td class="small text-muted"><?php echo formatDate($o['created_at'], 'M d, Y h:i A'); ?></td>
                            <td><?php echo (int)$o['items_count']; ?> item<?php echo (int)$o['items_count'] === 1 ? '' : 's'; ?></td>
                            <td class="fw-bold text-danger"><?php echo formatPrice((float)$o['total']); ?></td>
                            <td><span class="badge bg-light text-dark border text-uppercase"><?php echo sanitize($o['payment_method']); ?></span></td>
                            <td><?php echo orderStatusBadge($o['order_status']); ?></td>
                            <td class="text-end">
                                <a href="<?php echo SITE_URL; ?>/customer/order-detail.php?id=<?php echo (int)$o['id']; ?>" class="btn btn-sm btn-outline-danger">
                                    <i class="fas fa-eye me-1"></i>View
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($pagination['total_pages'] > 1): ?>
        <nav class="mt-4" aria-label="Orders pagination">
            <ul class="pagination justify-content-center">
                <li class="page-item <?php echo !$pagination['has_prev'] ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?status=<?php echo urlencode($status); ?>&page=<?php echo $pagination['prev_page']; ?>">Previous</a>
                </li>
                <?php for ($i = 1; $i <= $pagination['total_pages']; $i++): ?>
                    <li class="page-item <?php echo $i === $pagination['current_page'] ? 'active' : ''; ?>">
                        <a class="page-link" href="?status=<?php echo urlencode($status); ?>&page=<?php echo $i; ?>"><?php echo $i; ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?php echo !$pagination['has_next'] ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?status=<?php echo urlencode($status); ?>&page=<?php echo $pagination['next_page']; ?>">Next</a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
