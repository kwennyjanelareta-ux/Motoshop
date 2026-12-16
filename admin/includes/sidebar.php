<?php
/**
 * Admin Sidebar Navigation
 * admin/includes/sidebar.php
 */
$currentUri = $_SERVER['REQUEST_URI'] ?? '';
function sideActive(string $segment): string {
    global $currentUri;
    return str_contains($currentUri, $segment) ? 'active' : '';
}
$productsOpen = str_contains($currentUri, '/admin/products')
    || str_contains($currentUri, '/admin/categories')
    || str_contains($currentUri, '/admin/brands');
$reportsOpen = str_contains($currentUri, '/admin/reports');
?>
<aside class="admin-sidebar" id="adminSidebar" style="background:#1a1a1a;">
    <style>
        /* Sidebar styles */
        .sidebar-section { padding: 10px 16px 4px; font-size: .68rem; letter-spacing: 1.5px; text-transform: uppercase; color: #6c757d; margin-top: 6px; }
        .sidebar-link {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 20px; color: #adb5bd; text-decoration: none;
            font-size: .88rem; transition: background .2s, color .2s;
            border-left: 3px solid transparent;
            cursor: pointer;
        }
        .sidebar-link:hover { background: rgba(255,255,255,.07); color: #fff; }
        .sidebar-link.active { background: rgba(230,57,70,.15); color: #e63946; border-left-color: #e63946; font-weight: 600; }
        .sidebar-link i { width: 18px; text-align: center; font-size: .95rem; }
        .sidebar-link .chevron { margin-left: auto; font-size: .7rem; transition: transform .2s; }
        .sidebar-link[aria-expanded="true"] .chevron { transform: rotate(90deg); }
        .sidebar-submenu { background: rgba(0,0,0,.25); }
        .sidebar-submenu .sidebar-link { padding: 8px 20px 8px 46px; font-size: .83rem; }
        .sidebar-badge { margin-left: auto; font-size: .6rem; padding: 2px 7px; }
        .sidebar-divider { border-color: #333; margin: .3rem 0; }
        .admin-sidebar .sidebar-bottom { padding: 1rem; border-top: 1px solid #333; margin-top: auto; }
    </style>

    <div style="padding: 12px 16px; border-bottom: 1px solid #333;">
        <div style="color:#6c757d;font-size:.75rem;">Logged in as</div>
        <div style="color:#fff;font-weight:600;font-size:.9rem;"><?php echo sanitize($currentUser['name'] ?? 'Administrator'); ?></div>
        <div><span class="badge" style="background:#e63946;font-size:.6rem;">ADMIN</span></div>
    </div>

    <!-- Main navigation -->
    <div class="sidebar-section">Main</div>

    <a class="sidebar-link <?php echo sideActive('/admin/index.php'); ?>" href="<?php echo SITE_URL; ?>/admin/index.php">
        <i class="fas fa-tachometer-alt"></i> Dashboard
    </a>

    <div class="sidebar-section">Catalog</div>

    <a class="sidebar-link <?php echo $productsOpen ? 'active' : ''; ?>"
       data-bs-toggle="collapse" href="#productsSubmenu" role="button"
       aria-expanded="<?php echo $productsOpen ? 'true' : 'false'; ?>" aria-controls="productsSubmenu">
        <i class="fas fa-box-open"></i> Products
        <i class="fas fa-chevron-right chevron"></i>
    </a>
    <div class="collapse sidebar-submenu <?php echo $productsOpen ? 'show' : ''; ?>" id="productsSubmenu">
        <a class="sidebar-link <?php echo sideActive('/admin/products/index.php'); ?>" href="<?php echo SITE_URL; ?>/admin/products/index.php">
            <i class="fas fa-list"></i> All Products
        </a>
        <a class="sidebar-link <?php echo sideActive('/admin/products/add.php'); ?>" href="<?php echo SITE_URL; ?>/admin/products/add.php">
            <i class="fas fa-plus-circle"></i> Add Product
        </a>
        <a class="sidebar-link <?php echo sideActive('/admin/categories'); ?>" href="<?php echo SITE_URL; ?>/admin/categories/index.php">
            <i class="fas fa-tags"></i> Categories
        </a>
        <a class="sidebar-link <?php echo sideActive('/admin/brands'); ?>" href="<?php echo SITE_URL; ?>/admin/brands/index.php">
            <i class="fas fa-trademark"></i> Brands
        </a>
    </div>

    <div class="sidebar-section">Sales</div>

    <a class="sidebar-link <?php echo sideActive('/admin/orders'); ?>" href="<?php echo SITE_URL; ?>/admin/orders/index.php">
        <i class="fas fa-shopping-bag"></i> Orders
        <?php
        try {
            $pendingOrders = $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status='pending'")->fetchColumn();
            if ($pendingOrders > 0) echo "<span class='badge rounded-pill sidebar-badge' style='background:#e63946;'>$pendingOrders</span>";
        } catch (Exception $e) {}
        ?>
    </a>

    <div class="sidebar-section">Users</div>

    <a class="sidebar-link <?php echo sideActive('/admin/customers'); ?>" href="<?php echo SITE_URL; ?>/admin/customers/index.php">
        <i class="fas fa-users"></i> Customers
    </a>
    <a class="sidebar-link <?php echo sideActive('/admin/cashiers'); ?>" href="<?php echo SITE_URL; ?>/admin/cashiers/index.php">
        <i class="fas fa-cash-register"></i> Cashiers
    </a>
    <a class="sidebar-link <?php echo sideActive('/admin/riders'); ?>" href="<?php echo SITE_URL; ?>/admin/riders/index.php">
        <i class="fas fa-motorcycle"></i> Riders
    </a>

    <div class="sidebar-section">Analytics</div>

    <a class="sidebar-link <?php echo $reportsOpen ? 'active' : ''; ?>"
       data-bs-toggle="collapse" href="#reportsSubmenu" role="button"
       aria-expanded="<?php echo $reportsOpen ? 'true' : 'false'; ?>" aria-controls="reportsSubmenu">
        <i class="fas fa-chart-bar"></i> Reports
        <i class="fas fa-chevron-right chevron"></i>
    </a>
    <div class="collapse sidebar-submenu <?php echo $reportsOpen ? 'show' : ''; ?>" id="reportsSubmenu">
        <a class="sidebar-link <?php echo sideActive('/admin/reports/sales'); ?>" href="<?php echo SITE_URL; ?>/admin/reports/sales.php">
            <i class="fas fa-peso-sign"></i> Sales
        </a>
        <a class="sidebar-link <?php echo sideActive('/admin/reports/products'); ?>" href="<?php echo SITE_URL; ?>/admin/reports/products.php">
            <i class="fas fa-boxes"></i> Products
        </a>
        <a class="sidebar-link <?php echo sideActive('/admin/reports/inventory'); ?>" href="<?php echo SITE_URL; ?>/admin/reports/inventory.php">
            <i class="fas fa-warehouse"></i> Inventory
        </a>
    </div>

    <div class="sidebar-section">System</div>

    <a class="sidebar-link <?php echo sideActive('/admin/settings'); ?>" href="<?php echo SITE_URL; ?>/admin/settings/index.php">
        <i class="fas fa-cog"></i> Settings
    </a>
    <a class="sidebar-link <?php echo sideActive('/admin/logs'); ?>" href="<?php echo SITE_URL; ?>/admin/logs/index.php">
        <i class="fas fa-history"></i> Activity Logs
    </a>

    <hr class="sidebar-divider mx-3">

    <a class="sidebar-link text-danger" href="<?php echo SITE_URL; ?>/logout.php">
        <i class="fas fa-sign-out-alt"></i> Logout
    </a>
</aside>
