<?php
/**
 * Cashier Panel – Shared Header
 * cashier/includes/header.php
 */
require_once __DIR__ . '/../../config/config.php';
requireRole([ROLE_ADMIN, ROLE_CASHIER]);

$pageTitle = $pageTitle ?? 'Cashier Panel';
$settings  = getSettings($pdo);
$shopName  = $settings['shop_name'] ?? SITE_NAME;

// Active nav helper
if (!function_exists('navActive')) {
    function navActive(string $file): string {
        return basename($_SERVER['PHP_SELF']) === $file ? 'active' : '';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> – <?= htmlspecialchars($shopName) ?></title>
    <!-- Bootstrap 5 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <!-- Cashier CSS -->
    <link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/cashier.css">
    <style>
        :root {
            --bs-body-bg: #1a1a2e;
            --sidebar-bg: #16213e;
            --topbar-bg: #0f3460;
            --accent: #e94560;
            --accent-hover: #c73652;
            --card-bg: #1e2a45;
            --text-muted-custom: #8899aa;
            --border-color: #2a3f5f;
        }
        body { background: var(--bs-body-bg); color: #e0e6f0; font-family: 'Segoe UI', sans-serif; }
        /* Sidebar */
        #sidebar {
            width: 240px; min-height: 100vh; background: var(--sidebar-bg);
            border-right: 1px solid var(--border-color); position: fixed; top: 0; left: 0; z-index: 1000;
            display: flex; flex-direction: column;
        }
        #sidebar .brand {
            padding: 1.2rem 1.5rem; background: var(--topbar-bg);
            font-size: 1.1rem; font-weight: 700; letter-spacing: .5px; color: #fff;
            border-bottom: 2px solid var(--accent);
        }
        #sidebar .brand i { color: var(--accent); margin-right: .5rem; }
        #sidebar .nav-label {
            font-size: .65rem; font-weight: 700; text-transform: uppercase; letter-spacing: 1.5px;
            color: var(--text-muted-custom); padding: .9rem 1.5rem .3rem;
        }
        #sidebar .nav-link {
            color: #c0cfe0; padding: .6rem 1.5rem; border-radius: 0;
            display: flex; align-items: center; gap: .7rem; font-size: .9rem;
            transition: background .2s, color .2s, border-left .2s;
            border-left: 3px solid transparent;
        }
        #sidebar .nav-link:hover, #sidebar .nav-link.active {
            background: rgba(233,69,96,.12); color: #fff;
            border-left-color: var(--accent);
        }
        #sidebar .nav-link i { width: 20px; text-align: center; }
        #sidebar .sidebar-footer {
            margin-top: auto; padding: 1rem 1.5rem;
            border-top: 1px solid var(--border-color); font-size: .82rem; color: var(--text-muted-custom);
        }
        /* Main */
        #main { margin-left: 240px; min-height: 100vh; display: flex; flex-direction: column; }
        /* Topbar */
        #topbar {
            background: var(--topbar-bg); padding: .7rem 1.5rem;
            display: flex; align-items: center; justify-content: space-between;
            border-bottom: 1px solid var(--border-color); position: sticky; top: 0; z-index: 900;
        }
        #topbar .page-title { font-size: 1rem; font-weight: 600; color: #fff; }
        #topbar .topbar-actions { display: flex; align-items: center; gap: 1rem; }
        #topbar .topbar-actions .btn-accent {
            background: var(--accent); border: none; color: #fff; padding: .35rem .9rem;
            border-radius: 6px; font-size: .85rem; font-weight: 600; text-decoration: none;
            transition: background .2s;
        }
        #topbar .topbar-actions .btn-accent:hover { background: var(--accent-hover); }
        /* Cards */
        .card-dark {
            background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 10px;
        }
        .card-dark .card-header {
            background: rgba(255,255,255,.04); border-bottom: 1px solid var(--border-color);
            padding: .85rem 1.2rem; font-weight: 600; font-size: .9rem;
        }
        /* Stat cards */
        .stat-card {
            background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 10px;
            padding: 1.3rem; display: flex; align-items: center; gap: 1rem;
        }
        .stat-card .icon {
            width: 54px; height: 54px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center; font-size: 1.5rem; flex-shrink: 0;
        }
        .stat-card .icon.red   { background: rgba(233,69,96,.18); color: var(--accent); }
        .stat-card .icon.blue  { background: rgba(0,123,255,.18); color: #4da6ff; }
        .stat-card .icon.green { background: rgba(40,167,69,.18); color: #5cb85c; }
        .stat-card .icon.amber { background: rgba(255,193,7,.18); color: #ffc107; }
        .stat-card .label { font-size: .78rem; color: var(--text-muted-custom); text-transform: uppercase; letter-spacing: .8px; }
        .stat-card .value { font-size: 1.5rem; font-weight: 700; color: #fff; }
        /* Tables */
        .table-dark-custom {
            --bs-table-color: #e2e8f0;
            --bs-table-bg: transparent;
            --bs-table-border-color: var(--border-color);
            --bs-table-hover-color: #ffffff;
            --bs-table-hover-bg: rgba(255,255,255,.05);
            color: #e2e8f0 !important;
        }
        .table-dark-custom thead th { background: rgba(255,255,255,.05); border-color: var(--border-color); font-size: .78rem; text-transform: uppercase; letter-spacing: .8px; color: #cbd5e1 !important; }
        .table-dark-custom tbody td { border-color: var(--border-color); vertical-align: middle; color: #e2e8f0 !important; }
        .table-dark-custom tbody tr:hover { background: rgba(255,255,255,.05); }
        /* Badges */
        .badge-status { font-size: .72rem; padding: .3em .7em; border-radius: 4px; font-weight: 600; }
        /* Content area */
        .content { padding: 1.5rem; flex: 1; }
        /* Buttons */
        .btn-accent { background: var(--accent); border: none; color: #fff; }
        .btn-accent:hover { background: var(--accent-hover); color: #fff; }
        /* Forms */
        .form-control, .form-select {
            background: #1a2840; border: 1px solid var(--border-color); color: #e0e6f0;
        }
        .form-control:focus, .form-select:focus {
            background: #1e3050; border-color: var(--accent); color: #fff; box-shadow: 0 0 0 .2rem rgba(233,69,96,.25);
        }
        .form-control::placeholder { color: #5a7090; }
        .form-label { font-size: .85rem; color: #9aafc4; font-weight: 500; }
        /* Alerts */
        .alert-dark-info { background: rgba(13,110,253,.15); border: 1px solid rgba(13,110,253,.3); color: #90c8ff; }
        /* Scrollbar */
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: var(--sidebar-bg); }
        ::-webkit-scrollbar-thumb { background: #3a5070; border-radius: 3px; }
    </style>
    <?= $extraHead ?? '' ?>
</head>
<body>

<?php require_once __DIR__ . '/sidebar.php'; ?>

<!-- Main Wrapper -->
<div id="main">
    <!-- Topbar -->
    <div id="topbar">
        <span class="page-title">
            <i class="fas fa-circle me-2" style="color:var(--accent); font-size:.5rem; vertical-align: middle;"></i>
            MotoShop Cashier &mdash; <?= htmlspecialchars($pageTitle) ?>
        </span>
        <div class="topbar-actions">
            <?php include __DIR__ . '/../../includes/notification-bell.php'; ?>
            <a href="<?= SITE_URL ?>/cashier/transaction.php" class="btn-accent">
                <i class="fas fa-plus me-1"></i>New Transaction
            </a>
            <span class="text-light small d-none d-md-inline">
                <i class="fas fa-user-circle me-1" style="color:var(--accent);"></i>
                <?= htmlspecialchars($_SESSION['user_name'] ?? 'Cashier') ?>
            </span>
            <a href="<?= SITE_URL ?>/logout.php" class="btn btn-sm btn-outline-danger">
                <i class="fas fa-sign-out-alt me-1"></i>Logout
            </a>
        </div>
    </div>

    <!-- Content -->
    <div class="content">
        <?php renderFlash(); ?>
