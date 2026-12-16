<?php
$riderId = (int)($_SESSION['user_id'] ?? 0);
$activeCount = 0;
try {
    $st = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE order_status IN ('confirmed','processing','ready_for_pickup','out_for_delivery') AND (rider_id IS NULL OR rider_id = ?)");
    $st->execute([$riderId]);
    $activeCount = (int)$st->fetchColumn();
} catch (PDOException $e) {}
?>
<aside class="rider-sidebar" id="riderSidebar">
    <div style="padding: 14px 18px; border-bottom: 1px solid #333;">
        <div class="text-muted" style="font-size:.75rem;">Logged in as</div>
        <div class="text-white fw-semibold" style="font-size:.9rem;"><?php echo sanitize($currentUser['name'] ?? 'Rider'); ?></div>
        <span class="badge bg-danger mt-1" style="font-size:.65rem;">DELIVERY RIDER</span>
    </div>

    <div class="py-2">
        <a class="rider-link <?php echo riderNavActive('/rider/index.php'); ?>" href="<?php echo SITE_URL; ?>/rider/index.php">
            <i class="fas fa-tachometer-alt"></i> Dashboard
        </a>
        <a class="rider-link <?php echo riderNavActive('/rider/deliveries.php'); ?>" href="<?php echo SITE_URL; ?>/rider/deliveries.php">
            <i class="fas fa-shipping-fast"></i> Active Deliveries
            <?php if ($activeCount > 0): ?>
                <span class="badge bg-danger rounded-pill ms-auto"><?php echo $activeCount; ?></span>
            <?php endif; ?>
        </a>
        <a class="rider-link <?php echo riderNavActive('/rider/history.php'); ?>" href="<?php echo SITE_URL; ?>/rider/history.php">
            <i class="fas fa-history"></i> COD &amp; Delivery History
        </a>
        <?php if (hasRole(ROLE_ADMIN)): ?>
            <hr class="border-secondary my-2">
            <a class="rider-link" href="<?php echo SITE_URL; ?>/admin/index.php">
                <i class="fas fa-user-shield"></i> Back to Admin
            </a>
        <?php endif; ?>
    </div>
</aside>
