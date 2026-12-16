<?php
require_once __DIR__ . '/../../config/config.php';
requireRole([ROLE_ADMIN, ROLE_RIDER]);
$currentUser = getCurrentUser($pdo);
$currentUri  = $_SERVER['REQUEST_URI'] ?? '';

function riderNavActive(string $segment): string {
    global $currentUri;
    return str_contains($currentUri, $segment) ? 'active' : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? sanitize($pageTitle) . ' — ' : ''; ?>Rider | <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --ms-black: #1a1a1a;
            --ms-dark: #2d2d2d;
            --ms-red: #dc3545;
        }
        body { background: #f4f6f9; font-family: system-ui, -apple-system, sans-serif; }
        .rider-topbar {
            background: var(--ms-black);
            color: #fff;
            height: 60px;
            padding: 0 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: fixed;
            top: 0; left: 0; right: 0;
            z-index: 1030;
            border-bottom: 2px solid var(--ms-red);
        }
        .rider-topbar .brand {
            color: #fff;
            text-decoration: none;
            font-weight: 700;
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .rider-topbar .brand i { color: var(--ms-red); }
        .rider-sidebar {
            width: 240px;
            background: var(--ms-black);
            position: fixed;
            top: 60px; left: 0; bottom: 0;
            z-index: 1020;
            overflow-y: auto;
            transition: transform .25s ease;
        }
        .rider-main {
            margin-left: 240px;
            margin-top: 60px;
            padding: 1.5rem;
            min-height: calc(100vh - 60px);
        }
        .rider-link {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 20px;
            color: #adb5bd;
            text-decoration: none;
            font-size: .9rem;
            border-left: 3px solid transparent;
            transition: background .2s, color .2s;
        }
        .rider-link:hover { background: rgba(255,255,255,.07); color: #fff; }
        .rider-link.active { background: rgba(220,53,69,.15); color: #dc3545; border-left-color: #dc3545; font-weight: 600; }
        .rider-link i { width: 18px; text-align: center; }
        @media (max-width: 991.98px) {
            .rider-sidebar { transform: translateX(-100%); }
            .rider-sidebar.show { transform: translateX(0); }
            .rider-main { margin-left: 0; padding: 1rem; }
        }
    </style>
</head>
<body>

<div class="rider-topbar">
    <div class="d-flex align-items-center gap-2">
        <button class="btn btn-sm btn-outline-light d-lg-none" type="button"
                onclick="document.getElementById('riderSidebar').classList.toggle('show')">
            <i class="fas fa-bars"></i>
        </button>
        <a href="<?php echo SITE_URL; ?>/rider/index.php" class="brand">
            <i class="fas fa-motorcycle"></i>
            <span><?php echo SITE_NAME; ?> Rider</span>
        </a>
    </div>
    <div class="d-flex align-items-center gap-3">
        <?php include __DIR__ . '/../../includes/notification-bell.php'; ?>
        <span class="small text-light d-none d-sm-inline">
            <i class="fas fa-id-badge text-danger me-1"></i>
            <?php echo sanitize($currentUser['name'] ?? 'Rider'); ?>
        </span>
        <a href="<?php echo SITE_URL; ?>/logout.php" class="btn btn-sm btn-danger">
            <i class="fas fa-sign-out-alt me-1"></i>Logout
        </a>
    </div>
</div>

<?php require_once __DIR__ . '/sidebar.php'; ?>

<div class="rider-main">
    <?php renderFlash(); ?>
    <?php if (isset($pageTitle)): ?>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-bold mb-0">
            <i class="<?php echo $pageIcon ?? 'fas fa-motorcycle'; ?> me-2 text-danger"></i><?php echo sanitize($pageTitle); ?>
        </h4>
    </div>
    <?php endif; ?>
