<?php
require_once __DIR__ . '/../../config/config.php';
requireRole([ROLE_ADMIN]);
$currentUser = getCurrentUser($pdo);
$currentUri  = $_SERVER['REQUEST_URI'] ?? '';

// Fetch notifications for logged-in admin
$adminNotifications = [];
$unreadNotifCount   = 0;
try {
    $nStmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 8");
    $nStmt->execute([(int)($_SESSION['user_id'] ?? 0)]);
    $adminNotifications = $nStmt->fetchAll();

    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $cStmt->execute([(int)($_SESSION['user_id'] ?? 0)]);
    $unreadNotifCount = (int)$cStmt->fetchColumn();
} catch (PDOException $e) {
    $adminNotifications = [];
    $unreadNotifCount   = 0;
}

function adminNavActive(string $segment): string {
    global $currentUri;
    return str_contains($currentUri, $segment) ? 'active' : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? sanitize($pageTitle) . ' — ' : ''; ?>Admin | <?php echo SITE_NAME; ?></title>

    <!-- Bootstrap 5 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- Admin CSS -->
    <link rel="stylesheet" href="<?php echo SITE_URL; ?>/assets/css/admin.css">

    <style>
        :root {
            --ms-black:   #1a1a1a;
            --ms-dark:    #2d2d2d;
            --ms-sidebar: #212529;
            --ms-red:     #e63946;
            --ms-red-dk:  #c1121f;
            --ms-white:   #ffffff;
        }

        body { background: #f0f2f5; overflow-x: hidden; }

        /* ── Topbar ── */
        .admin-topbar {
            height: 60px;
            background: var(--ms-dark);
            position: fixed; top: 0; left: 0; right: 0; z-index: 1040;
            display: flex; align-items: center; padding: 0 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,.4);
        }
        .admin-topbar .brand {
            width: 240px; display: flex; align-items: center; gap: 10px;
            text-decoration: none;
        }
        .admin-topbar .brand i  { color: var(--ms-red); font-size: 1.5rem; }
        .admin-topbar .brand span { color: var(--ms-white); font-weight: 700; font-size: 1rem; }
        .topbar-actions { margin-left: auto; display: flex; align-items: center; gap: .5rem; }
        .topbar-btn {
            color: #ccc; background: transparent; border: none;
            width: 40px; height: 40px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer; position: relative; transition: background .2s;
        }
        .topbar-btn:hover { background: rgba(255,255,255,.1); color: #fff; }
        .topbar-btn .badge {
            position: absolute; top: 4px; right: 4px;
            font-size: .55rem; background: var(--ms-red);
        }
        .topbar-avatar { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; border: 2px solid var(--ms-red); }

        /* ── Sidebar ── */
        .admin-sidebar {
            width: 240px; position: fixed;
            top: 60px; left: 0; bottom: 0; z-index: 1030;
            background: var(--ms-sidebar);
            overflow-y: auto; overflow-x: hidden;
            transition: transform .3s;
        }
        .admin-sidebar::-webkit-scrollbar { width: 4px; }
        .admin-sidebar::-webkit-scrollbar-thumb { background: #444; border-radius: 2px; }

        /* ── Main ── */
        .admin-main {
            margin-left: 240px;
            margin-top: 60px;
            padding: 1.5rem;
            min-height: calc(100vh - 60px);
        }

        @media (max-width: 991.98px) {
            .admin-sidebar { transform: translateX(-100%); }
            .admin-sidebar.show { transform: translateX(0); }
            .admin-main { margin-left: 0; }
        }
    </style>
</head>
<body>

<!-- ── Top Bar ── -->
<div class="admin-topbar">
    <a href="<?php echo SITE_URL; ?>/admin/index.php" class="brand">
        <i class="fas fa-motorcycle"></i>
        <span><?php echo SITE_NAME; ?> Admin</span>
    </a>

    <button class="topbar-btn d-lg-none ms-2" id="sidebarToggle" onclick="document.querySelector('.admin-sidebar').classList.toggle('show')">
        <i class="fas fa-bars"></i>
    </button>

    <div class="topbar-actions">
        <!-- Notifications -->
        <?php include __DIR__ . '/../../includes/notification-bell.php'; ?>

        <!-- View site -->
        <a href="<?php echo SITE_URL; ?>/index.php" target="_blank" class="topbar-btn" title="View Site">
            <i class="fas fa-external-link-alt"></i>
        </a>

        <!-- Account dropdown -->
        <div class="dropdown">
            <button class="topbar-btn d-flex align-items-center gap-2 px-2 w-auto rounded-pill"
                    data-bs-toggle="dropdown" style="width:auto!important;">
                <?php if (!empty($currentUser['avatar'])): ?>
                    <img src="<?php echo UPLOAD_URL . 'avatars/' . htmlspecialchars($currentUser['avatar']); ?>"
                         class="topbar-avatar" alt="Avatar">
                <?php else: ?>
                    <i class="fas fa-user-circle fa-lg" style="color:#ccc;"></i>
                <?php endif; ?>
                <span class="text-white small d-none d-md-inline"><?php echo sanitize($currentUser['name'] ?? 'Admin'); ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow" style="background:#2d2d2d;border:1px solid #444;">
                <li><a class="dropdown-item text-light" href="<?php echo SITE_URL; ?>/admin/settings/profile.php"><i class="fas fa-user-cog me-2"></i>Profile</a></li>
                <li><a class="dropdown-item text-light" href="<?php echo SITE_URL; ?>/admin/settings/index.php"><i class="fas fa-cog me-2"></i>Settings</a></li>
                <li><hr class="dropdown-divider" style="border-color:#444;"></li>
                <li><a class="dropdown-item text-danger" href="<?php echo SITE_URL; ?>/logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
            </ul>
        </div>
    </div>
</div>

<!-- ── Sidebar ── -->
<?php require_once __DIR__ . '/sidebar.php'; ?>

<!-- ── Main Content ── -->
<div class="admin-main">
    <?php renderFlash(); ?>
    <?php if (isset($pageTitle)): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="fw-bold mb-0"><i class="<?php echo $pageIcon ?? 'fas fa-circle'; ?> me-2 text-danger"></i><?php echo sanitize($pageTitle); ?></h4>
        <?php if (isset($pageBreadcrumb)): ?>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 small">
                <li class="breadcrumb-item"><a href="<?php echo SITE_URL; ?>/admin/index.php">Dashboard</a></li>
                <?php foreach ($pageBreadcrumb as $label => $url): ?>
                    <?php if ($url): ?>
                        <li class="breadcrumb-item"><a href="<?php echo $url; ?>"><?php echo sanitize($label); ?></a></li>
                    <?php else: ?>
                        <li class="breadcrumb-item active"><?php echo sanitize($label); ?></li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ol>
        </nav>
        <?php endif; ?>
    </div>
    <?php endif; ?>
