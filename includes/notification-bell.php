<?php
/**
 * Reusable In-App Notification Bell Dropdown Component
 * Requires logged-in session and $pdo.
 */
if (!isLoggedIn()) {
    return;
}
ensureAuthAndNotifSchema($pdo);
$_notifUid   = (int)$_SESSION['user_id'];
$_notifItems = [];
$_notifUnread = 0;
try {
    $_nStmt = $pdo->prepare("SELECT id, title, message, type, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 8");
    $_nStmt->execute([$_notifUid]);
    $_notifItems = $_nStmt->fetchAll();

    $_cStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $_cStmt->execute([$_notifUid]);
    $_notifUnread = (int)$_cStmt->fetchColumn();
} catch (PDOException $e) {
    $_notifItems  = [];
    $_notifUnread = 0;
}
$_notifCsrf = generateCSRFToken();
?>
<div class="dropdown d-inline-block" id="globalNotifWrapper">
    <button class="btn btn-sm position-relative text-light" id="globalNotifBtn" type="button"
            data-bs-toggle="dropdown" aria-expanded="false" title="Notifications"
            style="background: rgba(255,255,255,.1); border-radius: 50%; width: 38px; height: 38px;">
        <i class="fas fa-bell"></i>
        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger <?php echo $_notifUnread > 0 ? '' : 'd-none'; ?>"
              id="globalNotifBadge" style="font-size: .65rem;">
            <?php echo $_notifUnread; ?>
        </span>
    </button>

    <div class="dropdown-menu dropdown-menu-end shadow p-0" aria-labelledby="globalNotifBtn"
         style="width: 340px; background: #232323; border: 1px solid #444; max-height: 430px; overflow-y: auto; z-index: 1055;">
        <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom" style="border-color:#444!important;">
            <span class="fw-bold text-white small"><i class="fas fa-bell text-danger me-1"></i>Notifications</span>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-link btn-sm text-danger text-decoration-none p-0 small <?php echo $_notifUnread > 0 ? '' : 'd-none'; ?>" id="globalMarkAllReadBtn">
                    Mark all read
                </button>
            </div>
        </div>

        <div id="globalNotifList">
            <?php if (empty($_notifItems)): ?>
                <div class="p-3 text-center text-muted small">
                    <i class="fas fa-bell-slash d-block mb-1"></i>No notifications yet.
                </div>
            <?php else: ?>
                <?php foreach ($_notifItems as $_n): ?>
                    <?php
                        $_nUrl = !empty($_n['link']) ? $_n['link'] : (match ($_n['type'] ?? '') {
                            'order', 'payment' => hasRole(ROLE_ADMIN)
                                ? SITE_URL . '/admin/orders/index.php'
                                : (hasRole(ROLE_RIDER) ? SITE_URL . '/rider/deliveries.php' : SITE_URL . '/customer/orders.php'),
                            default => SITE_URL . '/notifications.php',
                        });
                    ?>
                    <div class="px-3 py-2 border-bottom d-flex align-items-start gap-2 global-notif-row <?php echo empty($_n['is_read']) ? 'bg-dark' : ''; ?>"
                         data-id="<?php echo (int)$_n['id']; ?>" style="border-color:#3a3a3a!important;">
                        <a href="<?php echo htmlspecialchars($_nUrl, ENT_QUOTES, 'UTF-8'); ?>"
                           class="flex-grow-1 text-decoration-none global-notif-link"
                           data-id="<?php echo (int)$_n['id']; ?>">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="small fw-semibold <?php echo empty($_n['is_read']) ? 'text-white' : 'text-secondary'; ?>">
                                    <?php if (empty($_n['is_read'])): ?>
                                        <span class="badge bg-danger me-1" style="font-size:.55rem;">NEW</span>
                                    <?php endif; ?>
                                    <?php echo sanitize($_n['title']); ?>
                                </div>
                                <small class="text-muted text-nowrap" style="font-size:.7rem;"><?php echo timeAgo($_n['created_at']); ?></small>
                            </div>
                            <div class="small text-light opacity-75 mt-1" style="font-size:.78rem;">
                                <?php echo sanitize($_n['message']); ?>
                            </div>
                        </a>
                        <button type="button" class="btn btn-link btn-sm text-muted p-0 ms-1 global-notif-del"
                                data-id="<?php echo (int)$_n['id']; ?>" title="Delete">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="p-2 text-center border-top" style="border-color:#444!important; background:#1a1a1a;">
            <a href="<?php echo SITE_URL; ?>/notifications.php" class="small text-danger text-decoration-none fw-semibold">
                View All Notifications <i class="fas fa-arrow-right ms-1"></i>
            </a>
        </div>
    </div>
</div>

<script>
(function () {
    if (window._motoNotifInit) return;
    window._motoNotifInit = true;

    const apiUrl = <?php echo json_encode(SITE_URL . '/notifications-api.php'); ?>;
    const csrf   = <?php echo json_encode($_notifCsrf); ?>;

    function updateBadge(count) {
        const b = document.getElementById('globalNotifBadge');
        const m = document.getElementById('globalMarkAllReadBtn');
        if (b) {
            b.textContent = count;
            b.classList.toggle('d-none', count <= 0);
        }
        if (m) m.classList.toggle('d-none', count <= 0);
    }

    function escapeHtml(str) {
        const d = document.createElement('div');
        d.textContent = str ?? '';
        return d.innerHTML;
    }

    function refreshNotifs() {
        fetch(apiUrl + '?action=list')
            .then(r => r.json())
            .then(data => {
                if (!data.success) return;
                updateBadge(data.unread_count);
                const listEl = document.getElementById('globalNotifList');
                if (!listEl) return;
                if (!data.notifications || data.notifications.length === 0) {
                    listEl.innerHTML = '<div class="p-3 text-center text-muted small"><i class="fas fa-bell-slash d-block mb-1"></i>No notifications yet.</div>';
                    return;
                }
                listEl.innerHTML = data.notifications.map(n => `
                    <div class="px-3 py-2 border-bottom d-flex align-items-start gap-2 global-notif-row ${n.is_read == 0 ? 'bg-dark' : ''}" data-id="${n.id}" style="border-color:#3a3a3a!important;">
                        <a href="${escapeHtml(n.link)}" class="flex-grow-1 text-decoration-none global-notif-link" data-id="${n.id}">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="small fw-semibold ${n.is_read == 0 ? 'text-white' : 'text-secondary'}">
                                    ${n.is_read == 0 ? '<span class="badge bg-danger me-1" style="font-size:.55rem;">NEW</span>' : ''}
                                    ${escapeHtml(n.title)}
                                </div>
                                <small class="text-muted text-nowrap" style="font-size:.7rem;">${escapeHtml(n.time_ago)}</small>
                            </div>
                            <div class="small text-light opacity-75 mt-1" style="font-size:.78rem;">${escapeHtml(n.message)}</div>
                        </a>
                        <button type="button" class="btn btn-link btn-sm text-muted p-0 ms-1 global-notif-del" data-id="${n.id}" title="Delete">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                `).join('');
            })
            .catch(() => {});
    }

    document.addEventListener('click', function (e) {
        const markAll = e.target.closest('#globalMarkAllReadBtn');
        if (markAll) {
            e.preventDefault();
            e.stopPropagation();
            fetch(apiUrl, {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: new URLSearchParams({action: 'mark_all_read', csrf_token: csrf})
            }).then(r => r.json()).then(d => { if (d.success) refreshNotifs(); });
            return;
        }

        const delBtn = e.target.closest('.global-notif-del');
        if (delBtn) {
            e.preventDefault();
            e.stopPropagation();
            const id = delBtn.dataset.id;
            fetch(apiUrl, {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: new URLSearchParams({action: 'delete', id: id, csrf_token: csrf})
            }).then(r => r.json()).then(d => { if (d.success) refreshNotifs(); });
            return;
        }

        const link = e.target.closest('.global-notif-link');
        if (link) {
            const id = link.dataset.id;
            navigator.sendBeacon(apiUrl, new URLSearchParams({action: 'mark_read', id: id, csrf_token: csrf}));
        }
    });

    // Poll every 15 seconds for live notifications
    setInterval(function () {
        if (!document.hidden) refreshNotifs();
    }, 15000);
})();
</script>
