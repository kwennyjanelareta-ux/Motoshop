<?php
require_once __DIR__ . '/config/config.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

ensureAuthAndNotifSchema($pdo);
$userId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare("
        SELECT id, title, message, type, link, is_read, created_at
        FROM notifications
        WHERE user_id = ?
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $r['time_ago'] = timeAgo($r['created_at']);
        if (empty($r['link'])) {
            $r['link'] = match ($r['type'] ?? '') {
                'order', 'payment' => hasRole(ROLE_ADMIN)
                    ? SITE_URL . '/admin/orders/index.php'
                    : (hasRole(ROLE_RIDER) ? SITE_URL . '/rider/deliveries.php' : SITE_URL . '/customer/orders.php'),
                default => SITE_URL . '/notifications.php',
            };
        }
    }
    unset($r);

    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $cStmt->execute([$userId]);
    $unreadCount = (int)$cStmt->fetchColumn();

    echo json_encode([
        'success'      => true,
        'unread_count' => $unreadCount,
        'notifications'=> $rows,
    ]);
    exit;
}

// POST actions
$csrf   = $_POST['csrf_token'] ?? '';
$action = $_POST['action'] ?? '';
$id     = (int)($_POST['id'] ?? 0);

if (!verifyCSRFToken($csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit;
}

try {
    if ($action === 'mark_read' && $id > 0) {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")
            ->execute([$id, $userId]);
    } elseif ($action === 'mark_all_read') {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0")
            ->execute([$userId]);
    } elseif ($action === 'delete' && $id > 0) {
        $pdo->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?")
            ->execute([$id, $userId]);
    } elseif ($action === 'delete_all') {
        $pdo->prepare("DELETE FROM notifications WHERE user_id = ?")
            ->execute([$userId]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Unknown action']);
        exit;
    }

    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $cStmt->execute([$userId]);
    echo json_encode(['success' => true, 'unread_count' => (int)$cStmt->fetchColumn()]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error']);
}
