<?php
/**
 * Cashier Transaction History
 * cashier/transactions.php
 */
require_once __DIR__ . '/../config/config.php';
requireRole(['admin', 'cashier']);

$cashier_id = (int)$_SESSION['user_id'];
$is_admin   = hasRole(ROLE_ADMIN);

$date_from = sanitize($_GET['date_from'] ?? '');
$date_to   = sanitize($_GET['date_to'] ?? '');
$search    = sanitize($_GET['q'] ?? '');
$page      = max(1, (int)($_GET['page'] ?? 1));

$where  = ['1=1'];
$params = [];

if (!$is_admin) {
    $where[]        = 't.cashier_id = :cid';
    $params[':cid'] = $cashier_id;
}
if ($date_from !== '') {
    $where[]          = 'DATE(t.created_at) >= :dfrom';
    $params[':dfrom'] = $date_from;
}
if ($date_to !== '') {
    $where[]        = 'DATE(t.created_at) <= :dto';
    $params[':dto'] = $date_to;
}
if ($search !== '') {
    $where[]      = '(t.transaction_number LIKE :q1 OR t.customer_name LIKE :q2)';
    $params[':q1'] = '%' . $search . '%';
    $params[':q2'] = '%' . $search . '%';
}

$whereSql = implode(' AND ', $where);

try {
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM transactions t WHERE {$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $pag = paginate($total, RECORDS_PER_PAGE, $page);

    $sql = "SELECT t.*, u.name AS cashier_name,
                   (SELECT COALESCE(SUM(ti.quantity), 0) FROM transaction_items ti WHERE ti.transaction_id = t.id) AS item_count
              FROM transactions t
              LEFT JOIN users u ON u.id = t.cashier_id
             WHERE {$whereSql}
             ORDER BY t.created_at DESC
             LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $pag['per_page'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $pag['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $transactions = $stmt->fetchAll();

    // Summary total for filtered set
    $sumStmt = $pdo->prepare("SELECT COALESCE(SUM(t.total), 0) FROM transactions t WHERE {$whereSql} AND t.status = 'completed'");
    $sumStmt->execute($params);
    $filtered_total = (float)$sumStmt->fetchColumn();
} catch (PDOException $e) {
    $transactions   = [];
    $pag            = paginate(0, RECORDS_PER_PAGE, 1);
    $filtered_total = 0;
}

$pageTitle = 'Transaction History';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Filter Bar -->
<div class="card-dark p-3 mb-4">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label">Search TXN # / Customer</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= htmlspecialchars($search) ?>" placeholder="TXN- or customer name...">
        </div>
        <div class="col-md-3">
            <label class="form-label">From Date</label>
            <input type="date" name="date_from" class="form-control form-control-sm" value="<?= htmlspecialchars($date_from) ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">To Date</label>
            <input type="date" name="date_to" class="form-control form-control-sm" value="<?= htmlspecialchars($date_to) ?>">
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-accent btn-sm flex-fill">
                <i class="fas fa-filter me-1"></i>Filter
            </button>
            <a href="<?= SITE_URL ?>/cashier/transactions.php" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </form>
</div>

<!-- Transactions Table -->
<div class="card-dark">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="fas fa-list-alt me-2" style="color:var(--accent)"></i>Transactions (<?= number_format($pag['total']) ?>)</span>
        <span style="font-size:.85rem; color:var(--text-muted-custom)">
            Filtered Completed Total: <strong style="color:#5cb85c"><?= formatPrice($filtered_total) ?></strong>
        </span>
    </div>
    <div class="p-0">
        <?php if (empty($transactions)): ?>
            <div class="text-center py-5" style="color:var(--text-muted-custom)">
                <i class="fas fa-receipt fa-3x mb-3 d-block"></i>No transactions found.
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-dark-custom table-hover mb-0">
                <thead>
                    <tr>
                        <th>TXN #</th>
                        <th>Customer</th>
                        <th>Items</th>
                        <th>Total</th>
                        <th>Payment Method</th>
                        <th>Cashier</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $t): ?>
                    <tr>
                        <td><code style="color:#90e0ff"><?= htmlspecialchars($t['transaction_number']) ?></code></td>
                        <td><?= htmlspecialchars($t['customer_name'] ?: 'Walk-in Customer') ?></td>
                        <td><span class="badge bg-secondary"><?= (int)$t['item_count'] ?></span></td>
                        <td><strong style="color:#5cb85c"><?= formatPrice((float)$t['total']) ?></strong></td>
                        <td>
                            <span class="badge" style="background:rgba(40,167,69,.2); color:#5cb85c;">
                                <?= htmlspecialchars(ucfirst($t['payment_method'])) ?>
                            </span>
                        </td>
                        <td><?= htmlspecialchars($t['cashier_name'] ?? '—') ?></td>
                        <td style="color:var(--text-muted-custom); font-size:.82rem"><?= date('M d, Y h:i A', strtotime($t['created_at'])) ?></td>
                        <td>
                            <a href="<?= SITE_URL ?>/cashier/transaction-detail.php?id=<?= (int)$t['id'] ?>" class="btn btn-sm btn-outline-info" title="View Details">
                                <i class="fas fa-eye me-1"></i>View
                            </a>
                            <a href="<?= SITE_URL ?>/cashier/receipt.php?id=<?= (int)$t['id'] ?>" class="btn btn-sm btn-outline-secondary" target="_blank" title="Print Receipt">
                                <i class="fas fa-print"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($pag['total_pages'] > 1):
        $qs = http_build_query(array_filter(['q' => $search, 'date_from' => $date_from, 'date_to' => $date_to]));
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
