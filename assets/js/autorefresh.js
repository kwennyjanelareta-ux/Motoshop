/* ==========================================================================
   MotoShop – Global Smart Auto-Refresh (30s)
   Refreshes dashboards, stock views, orders, and listings automatically
   while pausing when the user is typing, in a modal, or on form/POS pages.
   ========================================================================== */
(function () {
    const path = window.location.pathname.toLowerCase();

    // Skip pages where reloading would discard unsaved form/POS work
    const skipPatterns = [
        '/add.php',
        '/edit.php',
        '/settings/',
        '/checkout.php',
        '/login.php',
        '/register.php',
        '/contact.php',
        '/profile.php',
        '/transaction.php'
    ];
    if (skipPatterns.some(p => path.includes(p))) {
        return;
    }

    // Skip if page already manages its own auto-refresh countdown
    if (document.getElementById('autoRefreshToggle') ||
        document.getElementById('cashierAutoRefresh') ||
        document.getElementById('riderAutoRefresh') ||
        document.getElementById('autoRefreshNote')) {
        return;
    }

    const INTERVAL_MS = 30000;
    let remaining = 30;

    setInterval(function () {
        if (document.hidden) return;

        const active = document.activeElement;
        if (active && ['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName)) {
            return;
        }
        if (document.querySelector('.modal.show')) {
            return;
        }
        if (document.querySelector('.prod-checkbox:checked')) {
            return;
        }

        remaining--;
        if (remaining <= 0) {
            window.location.reload();
        }
    }, 1000);
})();
