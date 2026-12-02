<?php
/**
 * Cashier Dashboard
 * cashier/index.php
 */
require_once __DIR__ . '/../config/config.php';
requireRole(['admin', 'cashier']);

$cashier_id = (int)$_SESSION['user_id'];
$today      = date('Y-m-d');

// ─── Stats & Tables ───────────────────────────────────────────────────────
try {
    // Today's transactions count by this cashier
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE cashier_id = :cid AND DATE(created_at) = :today AND status = 'completed'");
    $stmt->execute([':cid' => $cashier_id, ':today' => $today]);
    $txn_count = (int)$stmt->fetchColumn();

    // Today's total sales by this cashier
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(total), 0) FROM transactions WHERE cashier_id = :cid AND DATE(created_at) = :today AND status = 'completed'");
    $stmt->execute([':cid' => $cashier_id, ':today' => $today]);
    $total_sales = (float)$stmt->fetchColumn();

    // Pending online orders (all cashiers can see)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE order_status IN ('pending', 'confirmed', 'processing')");
    $stmt->execute();
    $pending_orders = (int)$stmt->fetchColumn();

    // Products running low (stock <= 5)
    $low_stock_products = getLowStockProducts($pdo, 5);
    $low_stock_count    = count($low_stock_products);

    // Recent 10 transactions by this cashier with item counts
    $stmt = $pdo->prepare(
        "SELECT t.*, u.name AS cashier_name,
                (SELECT COALESCE(SUM(ti.quantity), 0) FROM transaction_items ti WHERE ti.transaction_id = t.id) AS item_count
           FROM transactions t
           LEFT JOIN users u ON u.id = t.cashier_id
          WHERE t.cashier_id = :cid
          ORDER BY t.created_at DESC
          LIMIT 10"
    );
    $stmt->execute([':cid' => $cashier_id]);
    $recent_txns = $stmt->fetchAll();

    // Last 5 pending online orders
    $stmt = $pdo->prepare(
        "SELECT id, order_number, shipping_name, total, order_status, payment_method, created_at
           FROM orders
          WHERE order_status IN ('pending', 'confirmed', 'processing')
          ORDER BY created_at DESC
          LIMIT 5"
    );
    $stmt->execute();
    $recent_orders = $stmt->fetchAll();

} catch (PDOException $e) {
    $txn_count = $total_sales = $pending_orders = $low_stock_count = 0;
    $recent_txns = $recent_orders = $low_stock_products = [];
}

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Stats Row -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="icon red"><i class="fas fa-receipt"></i></div>
            <div>
                <div class="label">Today's Transactions</div>
                <div class="value"><?= number_format($txn_count) ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="icon green"><i class="fas fa-peso-sign"></i></div>
            <div>
                <div class="label">Today's Sales</div>
                <div class="value"><?= formatPrice($total_sales) ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="icon amber"><i class="fas fa-box-open"></i></div>
            <div>
                <div class="label">Pending Orders</div>
                <div class="value"><?= number_format($pending_orders) ?></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="icon blue"><i class="fas fa-exclamation-triangle"></i></div>
            <div>
                <div class="label">Low Stock</div>
                <div class="value"><?= number_format($low_stock_count) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card-dark p-3 d-flex flex-wrap gap-2 align-items-center">
            <span style="color:var(--text-muted-custom); font-size:.85rem;" class="me-2">Quick Actions:</span>
            <a href="<?= SITE_URL ?>/cashier/transaction.php" class="btn btn-accent btn-sm">
                <i class="fas fa-cash-register me-1"></i>New Transaction
            </a>
            <a href="<?= SITE_URL ?>/cashier/orders.php" class="btn btn-sm btn-outline-warning">
                <i class="fas fa-box-open me-1"></i>Customer Orders
                <?php if ($pending_orders > 0): ?>
                    <span class="badge bg-danger ms-1"><?= $pending_orders ?></span>
                <?php endif; ?>
            </a>
            <a href="<?= SITE_URL ?>/cashier/transactions.php" class="btn btn-sm btn-outline-info">
                <i class="fas fa-list-alt me-1"></i>Transaction History
            </a>
            <a href="<?= SITE_URL ?>/cashier/products.php" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-search me-1"></i>Product Lookup
            </a>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Recent Transactions -->
    <div class="col-lg-7">
        <div class="card-dark h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-history me-2" style="color:var(--accent)"></i>Recent Transactions</span>
                <a href="<?= SITE_URL ?>/cashier/transactions.php" class="btn btn-sm btn-outline-secondary">View All</a>
            </div>
            <div class="p-0">
                <?php if (empty($recent_txns)): ?>
                    <div class="text-center py-5" style="color:var(--text-muted-custom)">
                        <i class="fas fa-receipt fa-3x mb-3 d-block"></i>No transactions yet.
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
                                <th>Payment</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_txns as $t): ?>
                            <tr>
                                <td><code style="color:#90e0ff"><?= htmlspecialchars($t['transaction_number']) ?></code></td>
                                <td><?= htmlspecialchars($t['customer_name'] ?: 'Walk-in Customer') ?></td>
                                <td><span class="badge bg-secondary"><?= (int)$t['item_count'] ?></span></td>
                                <td><strong style="color:#5cb85c"><?= formatPrice((float)$t['total']) ?></strong></td>
                                <td>
                                    <span class="badge" style="background:rgba(40,167,69,.2); color:#5cb85c;">
                                        <i class="fas fa-money-bill-wave me-1"></i><?= htmlspecialchars(ucfirst($t['payment_method'])) ?>
                                    </span>
                                </td>
                                <td style="color:var(--text-muted-custom); font-size:.82rem"><?= date('M d, h:i A', strtotime($t['created_at'])) ?></td>
                                <td>
                                    <a href="<?= SITE_URL ?>/cashier/transaction-detail.php?id=<?= (int)$t['id'] ?>" class="btn btn-sm btn-outline-info" title="View">
                                        <i class="fas fa-eye"></i>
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
        </div>
    </div>

    <!-- Pending Online Orders -->
    <div class="col-lg-5">
        <div class="card-dark h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-box-open me-2" style="color:#ffc107"></i>Pending Online Orders</span>
                <a href="<?= SITE_URL ?>/cashier/orders.php" class="btn btn-sm btn-outline-secondary">View All</a>
            </div>
            <div class="p-0">
                <?php if (empty($recent_orders)): ?>
                    <div class="text-center py-5" style="color:var(--text-muted-custom)">
                        <i class="fas fa-check-circle fa-3x mb-3 d-block"></i>No pending online orders.
                    </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-dark-custom table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Order #</th>
                                <th>Customer</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_orders as $o):
                                $statusBadge = match ($o['order_status']) {
                                    'pending'    => 'bg-warning text-dark',
                                    'confirmed'  => 'bg-info text-dark',
                                    'processing' => 'bg-primary',
                                    default      => 'bg-secondary',
                                };
                            ?>
                            <tr>
                                <td><code style="color:#ffd166"><?= htmlspecialchars($o['order_number']) ?></code></td>
                                <td><?= htmlspecialchars($o['shipping_name']) ?></td>
                                <td><strong><?= formatPrice((float)$o['total']) ?></strong></td>
                                <td><span class="badge <?= $statusBadge ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $o['order_status']))) ?></span></td>
                                <td>
                                    <a href="<?= SITE_URL ?>/cashier/order-detail.php?id=<?= (int)$o['id'] ?>" class="btn btn-sm btn-outline-info">
                                        <i class="fas fa-eye me-1"></i>View
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
