<?php
/**
 * MotoShop – Helper Functions
 * includes/functions.php
 */

// ─── Input sanitization ───────────────────────────────────────────────────
function sanitize(string $input): string {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

// ─── CSRF ─────────────────────────────────────────────────────────────────
function generateCSRFToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCSRFToken(string $token): bool {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// ─── Redirect ─────────────────────────────────────────────────────────────
function redirect(string $url): void {
    if (!headers_sent()) {
        header('Location: ' . $url);
        exit;
    }
    $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    echo '<script>window.location.href=' . json_encode($url) . ';</script>';
    echo '<noscript><meta http-equiv="refresh" content="0;url=' . $safeUrl . '"></noscript>';
    exit;
}

/**
 * Log the real exception and return a safe message for the browser.
 * Development keeps details visible; production never leaks SQL/credentials.
 */
function safeErrorMessage(Throwable $e): string {
    error_log('MotoShop error: ' . $e->getMessage());
    if (defined('APP_ENV') && APP_ENV === 'development') {
        return $e->getMessage();
    }
    return 'Please try again or contact support.';
}

// ─── Flash messages ───────────────────────────────────────────────────────
function flash(string $message, string $type = 'success'): void {
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function getFlash(): ?array {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ─── Formatting ───────────────────────────────────────────────────────────
function formatPrice(float $price, string $symbol = '₱'): string {
    return $symbol . number_format($price, 2);
}

function formatDate(string $date, string $format = 'M d, Y'): string {
    return date($format, strtotime($date));
}

function timeAgo(string $datetime): string {
    $now  = new DateTime();
    $ago  = new DateTime($datetime);
    $diff = $now->diff($ago);

    if ($diff->y > 0) return $diff->y . ' year'    . ($diff->y > 1 ? 's' : '') . ' ago';
    if ($diff->m > 0) return $diff->m . ' month'   . ($diff->m > 1 ? 's' : '') . ' ago';
    if ($diff->d > 0) return $diff->d . ' day'     . ($diff->d > 1 ? 's' : '') . ' ago';
    if ($diff->h > 0) return $diff->h . ' hour'    . ($diff->h > 1 ? 's' : '') . ' ago';
    if ($diff->i > 0) return $diff->i . ' minute'  . ($diff->i > 1 ? 's' : '') . ' ago';
    return 'Just now';
}

// ─── Order / Transaction numbers ──────────────────────────────────────────
function generateOrderNumber(): string {
    return 'ORD-' . strtoupper(date('Ymd')) . '-' . strtoupper(substr(uniqid(), -6));
}

function generateTransactionNumber(): string {
    return 'TXN-' . strtoupper(date('Ymd')) . '-' . strtoupper(substr(uniqid(), -6));
}

// ─── Image upload ─────────────────────────────────────────────────────────
function uploadImage(array $file, string $folder, array $allowed_types = [], int $max_size = 5242880): array {
    $response = ['success' => false, 'filename' => '', 'error' => ''];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $response['error'] = 'Upload error code: ' . $file['error'];
        return $response;
    }
    if ($file['size'] > $max_size) {
        $response['error'] = 'File exceeds maximum size of ' . ($max_size / 1024 / 1024) . ' MB.';
        return $response;
    }

    $finfo    = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $types = empty($allowed_types) ? ALLOWED_IMAGE_TYPES : $allowed_types;
    if (!in_array($mimeType, $types, true)) {
        $response['error'] = 'Invalid file type. Allowed: ' . implode(', ', $types);
        return $response;
    }

    // Derive the extension from the detected MIME type (never trust the
    // client-supplied filename) and require a real, decodable image payload.
    $mimeExtensions = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];
    if (!isset($mimeExtensions[$mimeType]) || @getimagesize($file['tmp_name']) === false) {
        $response['error'] = 'Invalid or unsafe image file.';
        return $response;
    }

    $ext      = $mimeExtensions[$mimeType];
    $filename = uniqid() . '_' . time() . '.' . $ext;
    $destDir  = UPLOAD_PATH . rtrim($folder, '/') . '/';
    $destPath = $destDir . $filename;

    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        $response['error'] = 'Failed to move uploaded file.';
        return $response;
    }

    $response['success']  = true;
    $response['filename'] = $filename;
    return $response;
}

function deleteImage(string $path): bool {
    if (file_exists($path) && is_file($path)) {
        return unlink($path);
    }
    return false;
}

// ─── Activity log ─────────────────────────────────────────────────────────
function logActivity(PDO $pdo, int $user_id, string $action, string $description = ''): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO activity_logs (user_id, action, description, ip_address, user_agent, created_at)
             VALUES (:user_id, :action, :description, :ip, :ua, NOW())"
        );
        $stmt->execute([
            ':user_id'     => $user_id,
            ':action'      => $action,
            ':description' => $description,
            ':ip'          => $_SERVER['REMOTE_ADDR'] ?? 'CLI',
            ':ua'          => $_SERVER['HTTP_USER_AGENT'] ?? 'CLI',
        ]);
    } catch (PDOException $e) {
        // Silently fail – logging must never break the app
    }
}

// ─── Notifications ────────────────────────────────────────────────────────
function sendNotification(PDO $pdo, int $user_id, string $title, string $message, string $type = 'info', ?string $link = null): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO notifications (user_id, title, message, type, link, is_read, created_at)
             VALUES (:user_id, :title, :message, :type, :link, 0, NOW())"
        );
        $stmt->execute([
            ':user_id' => $user_id,
            ':title'   => $title,
            ':message' => $message,
            ':type'    => $type,
            ':link'    => $link,
        ]);
    } catch (PDOException $e) {
        // Fallback if 'link' column does not exist yet
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO notifications (user_id, title, message, type, is_read, created_at)
                 VALUES (:user_id, :title, :message, :type, 0, NOW())"
            );
            $stmt->execute([':user_id' => $user_id, ':title' => $title, ':message' => $message, ':type' => $type]);
        } catch (PDOException $e2) {
            // Silently fail
        }
    }
}

function notifyAdmins(PDO $pdo, string $title, string $message, string $type = 'info', ?string $link = null): void {
    try {
        $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll();
        foreach ($admins as $adm) {
            sendNotification($pdo, (int)$adm['id'], $title, $message, $type, $link);
        }
    } catch (PDOException $e) {
        // Silently fail
    }
}

// ─── Cart count ───────────────────────────────────────────────────────────
function getCartCount(PDO $pdo, $user_id_or_session): int {
    try {
        if (is_int($user_id_or_session) || ctype_digit((string)$user_id_or_session)) {
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(ci.quantity), 0)
                   FROM carts c
                   JOIN cart_items ci ON ci.cart_id = c.id
                  WHERE c.user_id = :uid"
            );
            $stmt->execute([':uid' => (int)$user_id_or_session]);
        } else {
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(ci.quantity), 0)
                   FROM carts c
                   JOIN cart_items ci ON ci.cart_id = c.id
                  WHERE c.session_id = :sid"
            );
            $stmt->execute([':sid' => $user_id_or_session]);
        }
        return (int)$stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

// ─── Low stock ────────────────────────────────────────────────────────────
function getLowStockProducts(PDO $pdo, int $threshold = 5): array {
    try {
        $stmt = $pdo->prepare(
            "SELECT id, product_code, name, stock FROM products
              WHERE stock <= :threshold AND status = 'active'
              ORDER BY stock ASC"
        );
        $stmt->execute([':threshold' => $threshold]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// ─── Inventory update ─────────────────────────────────────────────────────
function updateInventory(
    PDO    $pdo,
    int    $product_id,
    string $type,           // 'in' | 'out' | 'adjustment'
    int    $quantity,
    string $ref_type,
    int    $ref_id,
    string $notes,
    int    $user_id
): bool {
    // If the caller already has a transaction open, participate in it instead
    // of starting (and committing) a nested one.
    $ownsTransaction = !$pdo->inTransaction();
    try {
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }

        $stmt = $pdo->prepare("SELECT stock FROM products WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $product_id]);
        $before = (int)$stmt->fetchColumn();

        // Never silently oversell: an 'out' movement larger than stock fails.
        if ($type === 'out' && $quantity > $before) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return false;
        }

        $after = match ($type) {
            'in'         => $before + $quantity,
            'out'        => $before - $quantity,
            'adjustment' => $quantity,
            default      => $before,
        };
        if ($after < 0) $after = 0;

        $pdo->prepare("UPDATE products SET stock = :stock, updated_at = NOW() WHERE id = :id")
            ->execute([':stock' => $after, ':id' => $product_id]);

        $pdo->prepare(
            "INSERT INTO inventory_logs
                (product_id, type, quantity, before_stock, after_stock, reference_type, reference_id, notes, created_by, created_at)
             VALUES (:pid, :type, :qty, :before, :after, :rtype, :rid, :notes, :uid, NOW())"
        )->execute([
            ':pid'    => $product_id,
            ':type'   => $type,
            ':qty'    => $quantity,
            ':before' => $before,
            ':after'  => $after,
            ':rtype'  => $ref_type,
            ':rid'    => $ref_id,
            ':notes'  => $notes,
            ':uid'    => $user_id,
        ]);

        if ($ownsTransaction) {
            $pdo->commit();
        }
        return true;
    } catch (PDOException $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('updateInventory failed: ' . $e->getMessage());
        return false;
    }
}

// ─── Settings ─────────────────────────────────────────────────────────────
function getSettings(PDO $pdo): array {
    try {
        $rows = $pdo->query("SELECT `key`, `value` FROM settings")->fetchAll();
        $out  = [];
        foreach ($rows as $row) {
            $out[$row['key']] = $row['value'];
        }
        return $out;
    } catch (PDOException $e) {
        return [];
    }
}

function getSetting(PDO $pdo, string $key, string $default = ''): string {
    try {
        $stmt = $pdo->prepare("SELECT `value` FROM settings WHERE `key` = :key LIMIT 1");
        $stmt->execute([':key' => $key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? $val : $default;
    } catch (PDOException $e) {
        return $default;
    }
}

// ─── Pagination ───────────────────────────────────────────────────────────
function paginate(int $total, int $per_page, int $current_page): array {
    $total_pages = max(1, (int)ceil($total / $per_page));
    $current_page = max(1, min($current_page, $total_pages));
    $offset = ($current_page - 1) * $per_page;

    return [
        'total'        => $total,
        'per_page'     => $per_page,
        'current_page' => $current_page,
        'total_pages'  => $total_pages,
        'offset'       => $offset,
        'has_prev'     => $current_page > 1,
        'has_next'     => $current_page < $total_pages,
        'prev_page'    => $current_page - 1,
        'next_page'    => $current_page + 1,
    ];
}

// ─── Slug generator ───────────────────────────────────────────────────────
function slugify(string $text): string {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9\-]/', '-', $text);
    $text = preg_replace('/-+/', '-', $text);
    return trim($text, '-');
}

// ─── Render flash alert (Bootstrap 5) ────────────────────────────────────
function renderFlash(): void {
    $flash = getFlash();
    if (!$flash) return;

    $type = match ($flash['type']) {
        'error'   => 'danger',
        'warning' => 'warning',
        'info'    => 'info',
        default   => 'success',
    };
    echo '<div class="alert alert-' . $type . ' alert-dismissible fade show" role="alert">'
        . htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8')
        . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
        . '</div>';
}

// ─── CSRF hidden input helper ─────────────────────────────────────────────
function csrfField(): void {
    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') . '">';
}
