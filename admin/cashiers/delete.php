<?php
require_once '../../config/config.php';
requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(SITE_URL . '/admin/cashiers/index.php');
}

if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    flash('Invalid CSRF token.', 'error');
    redirect(SITE_URL . '/admin/cashiers/index.php');
}

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    flash('Invalid cashier ID.', 'error');
    redirect(SITE_URL . '/admin/cashiers/index.php');
}

try {
    $stmt = $pdo->prepare("SELECT id, name FROM users WHERE id = :id AND role = 'cashier' LIMIT 1");
    $stmt->execute([':id' => $id]);
    $cashier = $stmt->fetch();

    if (!$cashier) {
        flash('Cashier not found.', 'error');
        redirect(SITE_URL . '/admin/cashiers/index.php');
    }

    $txnChk = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE cashier_id = :id");
    $txnChk->execute([':id' => $id]);
    $hasTxns = (int)$txnChk->fetchColumn() > 0;

    if ($hasTxns) {
        $pdo->prepare("UPDATE users SET status = 'inactive', updated_at = NOW() WHERE id = :id")
            ->execute([':id' => $id]);
        flash("Cashier '{$cashier['name']}' has POS transactions and was deactivated.", 'warning');
    } else {
        $pdo->prepare("DELETE FROM users WHERE id = :id")->execute([':id' => $id]);
        flash("Cashier '{$cashier['name']}' deleted.", 'success');
    }

    logActivity($pdo, (int)$_SESSION['user_id'], 'delete_cashier', "Deleted/deactivated cashier #{$id} ({$cashier['name']})");
} catch (PDOException $e) {
    flash('Error removing cashier: ' . safeErrorMessage($e), 'error');
}

redirect(SITE_URL . '/admin/cashiers/index.php');
