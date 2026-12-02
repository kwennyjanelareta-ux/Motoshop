<?php
/**
 * Cashier Panel – Sidebar Navigation
 * cashier/includes/sidebar.php
 */
if (!function_exists('navActive')) {
    function navActive(string $file): string {
        return basename($_SERVER['PHP_SELF']) === $file ? 'active' : '';
    }
}
$shopName = $shopName ?? SITE_NAME;
?>
<!-- Sidebar -->
<nav id="sidebar">
    <div class="brand">
        <i class="fas fa-motorcycle"></i><?= htmlspecialchars($shopName) ?>
    </div>

    <div class="nav-label">Main</div>
    <a href="<?= SITE_URL ?>/cashier/index.php" class="nav-link <?= navActive('index.php') ?>">
        <i class="fas fa-tachometer-alt"></i> Dashboard
    </a>
    <a href="<?= SITE_URL ?>/cashier/transaction.php" class="nav-link <?= navActive('transaction.php') ?>">
        <i class="fas fa-cash-register"></i> New Transaction
    </a>

    <div class="nav-label">Records</div>
    <a href="<?= SITE_URL ?>/cashier/transactions.php" class="nav-link <?= navActive('transactions.php') ?>">
        <i class="fas fa-list-alt"></i> Transaction History
    </a>
    <a href="<?= SITE_URL ?>/cashier/orders.php" class="nav-link <?= navActive('orders.php') ?>">
        <i class="fas fa-box-open"></i> Customer Orders
    </a>
    <a href="<?= SITE_URL ?>/cashier/products.php" class="nav-link <?= navActive('products.php') ?>">
        <i class="fas fa-search"></i> Products
    </a>

    <div class="sidebar-footer">
        <div class="d-flex align-items-center gap-2 mb-2">
            <i class="fas fa-user-circle fa-lg" style="color:var(--accent)"></i>
            <div>
                <div style="color:#fff; font-size:.85rem; font-weight:600;"><?= htmlspecialchars($_SESSION['user_name'] ?? 'Cashier') ?></div>
                <div style="font-size:.72rem;"><?= htmlspecialchars(ucfirst($_SESSION['user_role'] ?? 'cashier')) ?></div>
            </div>
        </div>
        <a href="<?= SITE_URL ?>/logout.php" class="btn btn-sm btn-outline-danger w-100">
            <i class="fas fa-sign-out-alt me-1"></i>Logout
        </a>
    </div>
</nav>
