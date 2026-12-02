<?php
/**
 * Cashier Transaction Detail
 * cashier/transaction-detail.php
 */
require_once __DIR__ . '/../config/config.php';
requireRole(['admin', 'cashier']);

$id         = (int)($_GET['id'] ?? 0);
$cashier_id = (int)$_SESSION['user_id'];
$is_admin   = hasRole(ROLE_ADMIN);

if ($id <= 0) {
    flash('Invalid transaction ID.', 'error');
    redirect(SITE_URL . '/cashier/transactions.php');
}

try {
    $sql = "SELECT t.*, u.name AS cashier_name
              FROM transactions t
              LEFT JOIN users u ON u.id = t.cashier_id
             WHERE t.id = :id";
    if (!$is_admin) {
        $sql .= " AND t.cashier_id = :cid";
    }
    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $params = [':id' => $id];
    if (!$is_admin) {
        $params[':cid'] = $cashier_id;
    }
    $stmt->execute($params);
    $txn = $stmt->fetch();

    if (!$txn) {
        flash('Transaction not found.', 'error');
        redirect(SITE_URL . '/cashier/transactions.php');
    }

    $itemStmt = $pdo->prepare("SELECT * FROM transaction_items WHERE transaction_id = :tid ORDER BY id ASC");
    $itemStmt->execute([':tid' => $id]);
    $items = $itemStmt->fetchAll();

    $settings = getSettings($pdo);
} catch (PDOException $e) {
    flash('Failed to load transaction.', 'error');
    redirect(SITE_URL . '/cashier/transactions.php');
}

$pageTitle = 'Transaction ' . $txn['transaction_number'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <a href="<?= SITE_URL ?>/cashier/transactions.php" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-arrow-left me-1"></i>Back to Transactions
    </a>
    <a href="<?= SITE_URL ?>/cashier/receipt.php?id=<?= (int)$txn['id'] ?>" target="_blank" class="btn btn-sm btn-accent">
        <i class="fas fa-print me-1"></i>Print Receipt
    </a>
</div>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card-dark p-4">
            <!-- Receipt Header -->
            <div class="text-center border-bottom pb-3 mb-3" style="border-color:var(--border-color)!important;">
                <h4 class="mb-1 text-white fw-bold"><?= htmlspecialchars($settings['shop_name'] ?? SITE_NAME) ?></h4>
                <div style="color:var(--text-muted-custom); font-size:.85rem;">
                    <?= htmlspecialchars($settings['shop_address'] ?? '') ?><br>
                    <?= htmlspecialchars($settings['shop_phone'] ?? '') ?>
                </div>
                <div class="mt-2">
                    <span class="badge bg-success text-uppercase"><?= htmlspecialchars($txn['status']) ?></span>
                </div>
            </div>

            <!-- Meta Info -->
            <div class="row g-2 mb-4" style="font-size:.9rem;">
                <div class="col-sm-6">
                    <div><span style="color:var(--text-muted-custom)">Transaction #:</span> <code style="color:#90e0ff"><?= htmlspecialchars($txn['transaction_number']) ?></code></div>
                    <div><span style="color:var(--text-muted-custom)">Customer:</span> <strong><?= htmlspecialchars($txn['customer_name'] ?: 'Walk-in Customer') ?></strong></div>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <div><span style="color:var(--text-muted-custom)">Date:</span> <?= date('M d, Y h:i A', strtotime($txn['created_at'])) ?></div>
                    <div><span style="color:var(--text-muted-custom)">Cashier:</span> <?= htmlspecialchars($txn['cashier_name'] ?? '—') ?></div>
                </div>
            </div>

            <!-- Items Table -->
            <div class="table-responsive mb-4">
                <table class="table table-dark-custom mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Product</th>
                            <th class="text-center">Qty</th>
                            <th class="text-end">Price</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                        <tr>
                            <td><code><?= htmlspecialchars($item['product_code']) ?></code></td>
                            <td><?= htmlspecialchars($item['product_name']) ?></td>
                            <td class="text-center"><?= (int)$item['quantity'] ?></td>
                            <td class="text-end"><?= formatPrice((float)$item['price']) ?></td>
                            <td class="text-end fw-semibold"><?= formatPrice((float)$item['subtotal']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Totals -->
            <div class="row justify-content-end">
                <div class="col-sm-6">
                    <div class="d-flex justify-content-between py-1">
                        <span style="color:var(--text-muted-custom)">Subtotal</span>
                        <span><?= formatPrice((float)$txn['subtotal']) ?></span>
                    </div>
                    <?php if ((float)$txn['discount'] > 0): ?>
                    <div class="d-flex justify-content-between py-1">
                        <span style="color:var(--text-muted-custom)">Discount</span>
                        <span style="color:#ffc107">-<?= formatPrice((float)$txn['discount']) ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ((float)$txn['tax'] > 0): ?>
                    <div class="d-flex justify-content-between py-1">
                        <span style="color:var(--text-muted-custom)">Tax</span>
                        <span><?= formatPrice((float)$txn['tax']) ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="d-flex justify-content-between py-2 mt-2 border-top border-bottom" style="border-color:var(--border-color)!important; font-size:1.15rem; font-weight:700;">
                        <span>Total</span>
                        <span style="color:var(--accent)"><?= formatPrice((float)$txn['total']) ?></span>
                    </div>
                    <div class="d-flex justify-content-between py-1 mt-2">
                        <span style="color:var(--text-muted-custom)">Amount Paid (<?= htmlspecialchars(ucfirst($txn['payment_method'])) ?>)</span>
                        <span><?= formatPrice((float)$txn['amount_paid']) ?></span>
                    </div>
                    <div class="d-flex justify-content-between py-1">
                        <span style="color:var(--text-muted-custom)">Change</span>
                        <strong style="color:#5cb85c"><?= formatPrice((float)$txn['change_amount']) ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
