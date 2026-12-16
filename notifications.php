<?php
require_once __DIR__ . '/config/config.php';
requireLogin();
ensureAuthAndNotifSchema($pdo);

$userId = (int)$_SESSION['user_id'];
$filter = ($_GET['filter'] ?? 'all') === 'unread' ? 'unread' : 'all';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $nid    = (int)($_POST['id'] ?? 0);

    if ($action === 'mark_read' && $nid > 0) {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")->execute([$nid, $userId]);
    } elseif ($action === 'mark_all_read') {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0")->execute([$userId]);
        flash('All notifications marked as read.', 'success');
    } elseif ($action === 'delete' && $nid > 0) {
        $pdo->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?")->execute([$nid, $userId]);
        flash('Notification deleted.', 'info');
    } elseif ($action === 'delete_all') {
        $pdo->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$userId]);
        flash('All notifications cleared.', 'info');
    }
    redirect(SITE_URL . '/notifications.php' . ($filter === 'unread' ? '?filter=unread' : ''));
}

$where = $filter === 'unread' ? 'user_id = ? AND is_read = 0' : 'user_id = ?';
$stmt  = $pdo->prepare("SELECT * FROM notifications WHERE {$where} ORDER BY created_at DESC LIMIT 100");
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();

$unreadStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$unreadStmt->execute([$userId]);
$unreadCount = (int)$unreadStmt->fetchColumn();

$pageTitle = 'My Notifications';
if (hasRole(ROLE_ADMIN)) {
    include __DIR__ . '/admin/includes/header.php';
} elseif (hasRole(ROLE_CASHIER)) {
    include __DIR__ . '/cashier/includes/header.php';
} elseif (hasRole(ROLE_RIDER)) {
    include __DIR__ . '/rider/includes/header.php';
} else {
    include __DIR__ . '/includes/header.php';
}
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-0"><i class="fas fa-bell text-danger me-2"></i>Notifications
            <?php if ($unreadCount > 0): ?>
                <span class="badge bg-danger ms-1"><?php echo $unreadCount; ?> Unread</span>
            <?php endif; ?>
        </h3>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="?filter=all" class="btn btn-sm <?php echo $filter === 'all' ? 'btn-dark' : 'btn-outline-dark'; ?>">All</a>
        <a href="?filter=unread" class="btn btn-sm <?php echo $filter === 'unread' ? 'btn-danger' : 'btn-outline-danger'; ?>">Unread</a>
        <?php if ($unreadCount > 0): ?>
            <form method="POST" class="d-inline">
                <?php csrfField(); ?>
                <input type="hidden" name="action" value="mark_all_read">
                <button type="submit" class="btn btn-sm btn-success"><i class="fas fa-check-double me-1"></i>Mark All Read</button>
            </form>
        <?php endif; ?>
        <?php if (!empty($notifications)): ?>
            <form method="POST" class="d-inline" onsubmit="return confirm('Delete all notifications?');">
                <?php csrfField(); ?>
                <input type="hidden" name="action" value="delete_all">
                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash me-1"></i>Clear All</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="list-group list-group-flush">
        <?php if (empty($notifications)): ?>
            <div class="p-5 text-center text-muted">
                <i class="fas fa-bell-slash fa-3x mb-3 opacity-50"></i>
                <h6 class="fw-bold">No notifications</h6>
                <p class="small mb-0">You're all caught up!</p>
            </div>
        <?php else: ?>
            <?php foreach ($notifications as $n): ?>
                <?php
                    $link = !empty($n['link']) ? $n['link'] : (match ($n['type'] ?? '') {
                        'order', 'payment' => hasRole(ROLE_ADMIN)
                            ? SITE_URL . '/admin/orders/index.php'
                            : (hasRole(ROLE_RIDER) ? SITE_URL . '/rider/deliveries.php' : SITE_URL . '/customer/orders.php'),
                        default => '#',
                    });
                ?>
                <div class="list-group-item py-3 d-flex justify-content-between align-items-start gap-3 <?php echo empty($n['is_read']) ? 'bg-light border-start border-4 border-danger' : ''; ?>">
                    <div class="flex-grow-1">
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <?php if (empty($n['is_read'])): ?>
                                <span class="badge bg-danger">NEW</span>
                            <?php endif; ?>
                            <a href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>" class="fw-bold text-dark text-decoration-none">
                                <?php echo sanitize($n['title']); ?>
                            </a>
                            <small class="text-muted ms-auto"><?php echo formatDate($n['created_at'], 'M d, Y h:i A'); ?></small>
                        </div>
                        <p class="mb-1 small text-muted"><?php echo sanitize($n['message']); ?></p>
                        <?php if ($link !== '#'): ?>
                            <a href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>" class="small text-danger text-decoration-none fw-semibold">
                                View Details <i class="fas fa-arrow-right ms-1"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex gap-1">
                        <?php if (empty($n['is_read'])): ?>
                            <form method="POST" class="d-inline">
                                <?php csrfField(); ?>
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="id" value="<?php echo (int)$n['id']; ?>">
                                <button type="submit" class="btn btn-sm btn-outline-success" title="Mark as read"><i class="fas fa-check"></i></button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" class="d-inline">
                            <?php csrfField(); ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?php echo (int)$n['id']; ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete"><i class="fas fa-trash-alt"></i></button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php
if (hasRole(ROLE_ADMIN)) {
    include __DIR__ . '/admin/includes/footer.php';
} elseif (hasRole(ROLE_CASHIER)) {
    include __DIR__ . '/cashier/includes/footer.php';
} elseif (hasRole(ROLE_RIDER)) {
    include __DIR__ . '/rider/includes/footer.php';
} else {
    include __DIR__ . '/includes/footer.php';
}
?>
