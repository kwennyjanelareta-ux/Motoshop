<?php
/**
 * MotoShop – Gmail SMTP Mailer & Automatic Email Notifications
 * includes/mailer.php
 * Reads SMTP credentials securely from .env first, falling back to DB settings.
 */

function smtpReadResponse($socket): string {
    $data = '';
    while ($str = fgets($socket, 515)) {
        $data .= $str;
        if (substr($str, 3, 1) === ' ') {
            break;
        }
    }
    return $data;
}

function smtpSendCommand($socket, string $cmd, array $expectedCodes, ?string &$errorMsg = null): bool {
    fwrite($socket, $cmd . "\r\n");
    $resp = smtpReadResponse($socket);
    $code = (int)substr($resp, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        $errorMsg = "SMTP error on command [{$cmd}]: " . trim($resp);
        return false;
    }
    return true;
}

/**
 * Resolve SMTP configuration securely (.env takes precedence over DB settings).
 */
function getSmtpConfig(PDO $pdo): array {
    $settings = getSettings($pdo);
    $placeholders = ['yourgmail@gmail.com', 'your_16_char_app_password', 'xxxx xxxx xxxx xxxx', 'xxxx_xxxx_xxxx_xxxx', ''];

    $envUser = envValue('SMTP_USERNAME', envValue('GMAIL_USERNAME', ''));
    $envPass = envValue('SMTP_PASSWORD', envValue('GMAIL_APP_PASSWORD', ''));
    $hasRealEnvCreds = !in_array($envUser, $placeholders, true) && !in_array($envPass, $placeholders, true);

    $envEnabled = strtolower(envValue('SMTP_ENABLED', envValue('GMAIL_ENABLED', '')));
    if ($hasRealEnvCreds) {
        $enabled = $envEnabled !== ''
            ? in_array($envEnabled, ['1', 'true', 'yes', 'on'], true)
            : true;
    } else {
        $enabled = ($settings['smtp_enabled'] ?? '0') === '1';
    }

    $host       = $hasRealEnvCreds
        ? envValue('SMTP_HOST', envValue('GMAIL_HOST', 'smtp.gmail.com'))
        : trim($settings['smtp_host'] ?? 'smtp.gmail.com');
    $port       = $hasRealEnvCreds
        ? (int)envValue('SMTP_PORT', envValue('GMAIL_PORT', '587'))
        : (int)($settings['smtp_port'] ?? 587);
    $encryption = $hasRealEnvCreds
        ? strtolower(envValue('SMTP_ENCRYPTION', envValue('GMAIL_ENCRYPTION', 'tls')))
        : strtolower(trim($settings['smtp_encryption'] ?? 'tls'));
    $username   = $hasRealEnvCreds ? $envUser : trim($settings['smtp_username'] ?? '');
    $rawPass    = $hasRealEnvCreds ? $envPass : (string)($settings['smtp_password'] ?? '');
    // Strip spaces from copied 16-character Google App Passwords
    $password   = (stripos($host, 'gmail.com') !== false) ? str_replace(' ', '', $rawPass) : $rawPass;
    $fromEmail  = $hasRealEnvCreds
        ? envValue('SMTP_FROM_EMAIL', envValue('MAIL_FROM_EMAIL', $username))
        : trim($settings['smtp_from_email'] ?? $username);
    $fromName   = $hasRealEnvCreds
        ? envValue('SMTP_FROM_NAME', envValue('MAIL_FROM_NAME', $settings['shop_name'] ?? SITE_NAME))
        : trim($settings['smtp_from_name'] ?? ($settings['shop_name'] ?? SITE_NAME));

    return [
        'enabled'    => $enabled,
        'host'       => $host,
        'port'       => $port,
        'encryption' => $encryption,
        'username'   => $username,
        'password'   => $password,
        'from_email' => $fromEmail ?: $username,
        'from_name'  => $fromName ?: SITE_NAME,
    ];
}

function isSmtpConfigured(PDO $pdo): bool {
    $cfg = getSmtpConfig($pdo);
    $placeholders = ['yourgmail@gmail.com', 'your_16_char_app_password', 'xxxx_xxxx_xxxx_xxxx', ''];
    return $cfg['enabled']
        && $cfg['host'] !== ''
        && $cfg['port'] > 0
        && !in_array($cfg['username'], $placeholders, true)
        && !in_array($cfg['password'], $placeholders, true);
}

function logEmailAttempt(
    PDO     $pdo,
    ?int    $userId,
    string  $recipientEmail,
    string  $subject,
    string  $type,
    bool    $sent,
    ?string $errorMessage = null
): void {
    try {
        ensureAuthAndNotifSchema($pdo);
        $stmt = $pdo->prepare("
            INSERT INTO email_logs (user_id, recipient_email, subject, type, status, error_message, created_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $userId,
            $recipientEmail,
            mb_strimwidth($subject, 0, 250, '...'),
            $type,
            $sent ? 'sent' : 'failed',
            $errorMessage,
        ]);
    } catch (PDOException $e) {
        // Never break workflow on logging error
    }
}

/**
 * Send an HTML email via configured Gmail/SMTP server.
 */
function sendSmtpEmail(
    PDO     $pdo,
    string  $toEmail,
    string  $toName,
    string  $subject,
    string  $htmlBody,
    ?string &$errorMsg = null,
    string  $logType = 'general',
    ?int    $userId = null
): bool {
    $toEmail = trim($toEmail);
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        $errorMsg = 'Invalid recipient email address.';
        return false;
    }

    $cfg = getSmtpConfig($pdo);
    if (!$cfg['enabled']) {
        $errorMsg = 'SMTP email notifications are not enabled yet. Create .env with SMTP_ENABLED=true and your Gmail App Password, or enable it in Admin > Settings > SMTP Email.';
        logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, false, $errorMsg);
        return false;
    }
    if ($cfg['host'] === '' || $cfg['port'] <= 0 || $cfg['from_email'] === '') {
        $errorMsg = 'SMTP host, port, or sender email is not configured.';
        logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, false, $errorMsg);
        return false;
    }

    $remote = ($cfg['encryption'] === 'ssl' ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . $cfg['port'];
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ],
    ]);

    $socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$socket) {
        $errorMsg = "Could not connect to SMTP server ({$cfg['host']}:{$cfg['port']}): {$errstr} ({$errno})";
        error_log($errorMsg);
        logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, false, $errorMsg);
        return false;
    }

    stream_set_timeout($socket, 15);
    $greeting = smtpReadResponse($socket);
    if ((int)substr($greeting, 0, 3) !== 220) {
        $errorMsg = 'SMTP greeting failed: ' . trim($greeting);
        fclose($socket);
        error_log($errorMsg);
        logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, false, $errorMsg);
        return false;
    }

    $heloHost = preg_replace('/[^a-zA-Z0-9.\-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
    if (!smtpSendCommand($socket, "EHLO {$heloHost}", [250], $errorMsg)) {
        fclose($socket);
        error_log($errorMsg);
        logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, false, $errorMsg);
        return false;
    }

    if ($cfg['encryption'] === 'tls') {
        if (!smtpSendCommand($socket, 'STARTTLS', [220], $errorMsg)) {
            fclose($socket);
            error_log($errorMsg);
            logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, false, $errorMsg);
            return false;
        }
        $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
            $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
        }
        $cryptoOk = @stream_socket_enable_crypto($socket, true, $cryptoMethod);
        if (!$cryptoOk) {
            $errorMsg = 'Failed to enable STARTTLS encryption.';
            fclose($socket);
            error_log($errorMsg);
            logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, false, $errorMsg);
            return false;
        }
        if (!smtpSendCommand($socket, "EHLO {$heloHost}", [250], $errorMsg)) {
            fclose($socket);
            error_log($errorMsg);
            logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, false, $errorMsg);
            return false;
        }
    }

    if ($cfg['username'] !== '' && $cfg['password'] !== '') {
        if (!smtpSendCommand($socket, 'AUTH LOGIN', [334], $errorMsg)
            || !smtpSendCommand($socket, base64_encode($cfg['username']), [334], $errorMsg)
            || !smtpSendCommand($socket, base64_encode($cfg['password']), [235], $errorMsg)) {
            fclose($socket);
            error_log($errorMsg);
            logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, false, $errorMsg);
            return false;
        }
    }

    if (!smtpSendCommand($socket, "MAIL FROM:<{$cfg['from_email']}>", [250], $errorMsg)
        || !smtpSendCommand($socket, "RCPT TO:<{$toEmail}>", [250, 251], $errorMsg)
        || !smtpSendCommand($socket, 'DATA', [354], $errorMsg)) {
        fclose($socket);
        error_log($errorMsg);
        logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, false, $errorMsg);
        return false;
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $safeFromName   = str_replace(["\r", "\n"], '', $cfg['from_name']);
    $safeToName     = str_replace(["\r", "\n"], '', $toName);

    $headers = [
        'Date: ' . date('r'),
        "From: \"{$safeFromName}\" <{$cfg['from_email']}>",
        "To: \"{$safeToName}\" <{$toEmail}>",
        "Subject: {$encodedSubject}",
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];

    $message = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($htmlBody));
    $message = preg_replace('/^\./m', '..', $message);

    fwrite($socket, $message . "\r\n.\r\n");
    $dataResp = smtpReadResponse($socket);
    if ((int)substr($dataResp, 0, 3) !== 250) {
        $errorMsg = 'SMTP DATA failed: ' . trim($dataResp);
        fclose($socket);
        error_log($errorMsg);
        logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, false, $errorMsg);
        return false;
    }

    fwrite($socket, "QUIT\r\n");
    fclose($socket);
    logEmailAttempt($pdo, $userId, $toEmail, $subject, $logType, true, null);
    return true;
}

/**
 * Build branded MotoShop responsive HTML email wrapper.
 */
function buildEmailTemplate(PDO $pdo, string $title, string $bodyHtml): string {
    $settings  = getSettings($pdo);
    $shopName  = htmlspecialchars($settings['shop_name'] ?? SITE_NAME, ENT_QUOTES, 'UTF-8');
    $shopAddr  = htmlspecialchars($settings['shop_address'] ?? 'Mati, San Miguel, Zamboanga del Sur', ENT_QUOTES, 'UTF-8');
    $shopPhone = htmlspecialchars($settings['shop_phone'] ?? '', ENT_QUOTES, 'UTF-8');
    $timestamp = date('M d, Y h:i A');

    return '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f4f6f9;font-family:Arial,Helvetica,sans-serif;">'
        . '<div style="max-width:600px;margin:24px auto;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e5e7eb;">'
        . '<div style="background:#1a1a1a;padding:20px 24px;border-bottom:4px solid #dc3545;">'
        . '<h2 style="margin:0;color:#ffffff;font-size:20px;">&#127949; ' . $shopName . '</h2>'
        . '<div style="color:#adb5bd;font-size:12px;margin-top:4px;">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . ' &bull; ' . $timestamp . '</div>'
        . '</div>'
        . '<div style="padding:24px;color:#1f2937;font-size:14px;line-height:1.6;">' . $bodyHtml . '</div>'
        . '<div style="background:#f8f9fa;padding:16px 24px;font-size:12px;color:#6c757d;border-top:1px solid #e5e7eb;text-align:center;">'
        . '<strong>' . $shopName . '</strong><br>' . $shopAddr . ($shopPhone !== '' ? ' &bull; ' . $shopPhone : '')
        . '<br><span style="color:#9ca3af;">This is an automated message. Please do not share your OTP with anyone.</span>'
        . '</div></div></body></html>';
}

/**
 * Send 6-digit OTP email (login verification, registration, or password reset).
 */
function sendOtpEmail(PDO $pdo, array $user, string $otp, string $purpose = 'login', ?string &$errorMsg = null): bool {
    $name  = htmlspecialchars($user['name'] ?? 'Customer', ENT_QUOTES, 'UTF-8');
    $email = $user['email'] ?? '';

    [$title, $subject, $intro] = match ($purpose) {
        'password_reset' => [
            'Password Reset OTP',
            'MotoShop Password Reset Code: ' . $otp,
            'We received a request to reset your MotoShop password. Enter the 6-digit code below to continue:',
        ],
        'register' => [
            'Account Verification OTP',
            'Verify Your MotoShop Account: ' . $otp,
            'Welcome to MotoShop! Use this 6-digit code to verify your email address:',
        ],
        default => [
            'Login Verification OTP',
            'Your MotoShop Login OTP: ' . $otp,
            'A login attempt was made on your account. Enter the 6-digit verification code below:',
        ],
    };

    $body = '<p>Hi <strong>' . $name . '</strong>,</p>'
        . '<p>' . $intro . '</p>'
        . '<div style="text-align:center;margin:24px 0;">'
        . '<span style="display:inline-block;background:#1a1a1a;color:#ffffff;font-size:32px;font-weight:bold;letter-spacing:8px;padding:14px 28px;border-radius:8px;border-bottom:4px solid #dc3545;">'
        . htmlspecialchars($otp, ENT_QUOTES, 'UTF-8')
        . '</span></div>'
        . '<p style="color:#dc3545;font-weight:bold;text-align:center;">This code expires in 5 minutes.</p>'
        . '<p style="color:#6c757d;font-size:13px;">If you did not initiate this request, please ignore this email or change your password immediately.</p>';

    $html = buildEmailTemplate($pdo, $title, $body);
    return sendSmtpEmail($pdo, $email, $user['name'] ?? '', $subject, $html, $errorMsg, 'otp_' . $purpose, isset($user['id']) ? (int)$user['id'] : null);
}

/**
 * Send account-related notification email (registration, activation/deactivation, password changed).
 */
function sendAccountNotificationEmail(
    PDO     $pdo,
    array   $user,
    string  $eventTitle,
    string  $eventMessage,
    ?string $ctaUrl = null,
    string  $ctaText = 'Go to MotoShop'
): void {
    try {
        $email = $user['email'] ?? '';
        if ($email === '') return;

        $body = '<p>Hi <strong>' . htmlspecialchars($user['name'] ?? 'Customer', ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
            . '<div style="background:#f8f9fa;padding:14px;border-radius:6px;border-left:4px solid #dc3545;margin:16px 0;">'
            . '<strong>' . htmlspecialchars($eventTitle, ENT_QUOTES, 'UTF-8') . '</strong><br>'
            . nl2br(htmlspecialchars($eventMessage, ENT_QUOTES, 'UTF-8'))
            . '</div>';

        if ($ctaUrl) {
            $body .= '<p style="text-align:center;margin-top:20px;">'
                . '<a href="' . htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8') . '" style="background:#dc3545;color:#fff;padding:10px 22px;text-decoration:none;border-radius:6px;font-weight:bold;">'
                . htmlspecialchars($ctaText, ENT_QUOTES, 'UTF-8') . '</a></p>';
        }

        $html = buildEmailTemplate($pdo, $eventTitle, $body);
        $err  = null;
        sendSmtpEmail($pdo, $email, $user['name'] ?? '', $eventTitle . ' — ' . SITE_NAME, $html, $err, 'account', isset($user['id']) ? (int)$user['id'] : null);
    } catch (Throwable $e) {
        error_log('Account email error: ' . $e->getMessage());
    }
}

/**
 * Send order confirmation email to customer and alert to shop/admin email.
 */
function sendOrderConfirmationEmail(PDO $pdo, int $orderId): void {
    try {
        $stmt = $pdo->prepare("
            SELECT o.*, u.name AS user_name, u.email AS user_email
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            WHERE o.id = ?
            LIMIT 1
        ");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) return;

        $itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
        $itemsStmt->execute([$orderId]);
        $items = $itemsStmt->fetchAll();

        $rowsHtml = '';
        foreach ($items as $it) {
            $rowsHtml .= '<tr>'
                . '<td style="padding:8px;border-bottom:1px solid #eee;">' . htmlspecialchars($it['product_name'], ENT_QUOTES, 'UTF-8') . '</td>'
                . '<td style="padding:8px;border-bottom:1px solid #eee;text-align:center;">' . (int)$it['quantity'] . '</td>'
                . '<td style="padding:8px;border-bottom:1px solid #eee;text-align:right;">' . formatPrice((float)$it['subtotal']) . '</td>'
                . '</tr>';
        }

        $trackUrl = SITE_URL . '/customer/order-detail.php?id=' . (int)$order['id'];
        $adminUrl = SITE_URL . '/admin/orders/view.php?id=' . (int)$order['id'];
        $pmLabel  = $order['payment_method'] === 'gcash' ? 'GCash (Pending Verification)' : 'Cash on Delivery (COD)';

        $body = '<p>Hi <strong>' . htmlspecialchars($order['shipping_name'], ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
            . '<p>Thank you for ordering from <strong>' . htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8') . '</strong>! Your order has been received.</p>'
            . '<p style="background:#f8f9fa;padding:12px;border-radius:6px;border-left:4px solid #dc3545;">'
            . '<strong>Order Number:</strong> ' . htmlspecialchars($order['order_number'], ENT_QUOTES, 'UTF-8') . '<br>'
            . '<strong>Date &amp; Time:</strong> ' . date('M d, Y h:i A', strtotime($order['created_at'])) . '<br>'
            . '<strong>Payment Method:</strong> ' . $pmLabel . '<br>'
            . '<strong>Status:</strong> ' . ucwords(str_replace('_', ' ', $order['order_status']))
            . '</p>'
            . '<table style="width:100%;border-collapse:collapse;margin:16px 0;">'
            . '<thead><tr style="background:#1a1a1a;color:#fff;">'
            . '<th style="padding:8px;text-align:left;">Item</th>'
            . '<th style="padding:8px;text-align:center;">Qty</th>'
            . '<th style="padding:8px;text-align:right;">Subtotal</th>'
            . '</tr></thead><tbody>' . $rowsHtml . '</tbody></table>'
            . '<p style="text-align:right;font-size:16px;"><strong>Total: <span style="color:#dc3545;">' . formatPrice((float)$order['total']) . '</span></strong></p>'
            . '<p style="text-align:center;margin-top:20px;">'
            . '<a href="' . htmlspecialchars($trackUrl, ENT_QUOTES, 'UTF-8') . '" style="background:#dc3545;color:#fff;padding:10px 22px;text-decoration:none;border-radius:6px;font-weight:bold;">Track My Order</a>'
            . '</p>';

        $subject = 'Order Confirmation #' . $order['order_number'];
        $html    = buildEmailTemplate($pdo, 'Order Confirmation', $body);
        $err     = null;

        if (!empty($order['user_email'])) {
            sendSmtpEmail($pdo, $order['user_email'], $order['user_name'] ?? $order['shipping_name'], $subject, $html, $err, 'order_placed', isset($order['user_id']) ? (int)$order['user_id'] : null);
        }

        // Notify Admin emails (shop_email + active admins) without duplicates
        $sentAdminEmails = [];
        $shopEmail = strtolower(trim(getSetting($pdo, 'shop_email', '')));
        if ($shopEmail !== '' && $shopEmail !== strtolower($order['user_email'] ?? '')) {
            $sentAdminEmails[] = $shopEmail;
        }
        $admins = $pdo->query("SELECT id, name, email FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll();
        foreach ($admins as $adm) {
            $ae = strtolower(trim($adm['email']));
            if ($ae !== '' && $ae !== strtolower($order['user_email'] ?? '') && !in_array($ae, $sentAdminEmails, true)) {
                $sentAdminEmails[] = $ae;
            }
        }

        if (!empty($sentAdminEmails)) {
            $adminBody = '<p>A new order <strong>#' . htmlspecialchars($order['order_number'], ENT_QUOTES, 'UTF-8') . '</strong> was placed by <strong>' . htmlspecialchars($order['shipping_name'], ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
                . '<p><strong>Total:</strong> ' . formatPrice((float)$order['total']) . ' (' . $pmLabel . ')</p>'
                . '<p style="text-align:center;margin-top:20px;"><a href="' . htmlspecialchars($adminUrl, ENT_QUOTES, 'UTF-8') . '" style="background:#1a1a1a;color:#fff;padding:10px 22px;text-decoration:none;border-radius:6px;font-weight:bold;">Review Order in Admin</a></p>';
            $adminHtml = buildEmailTemplate($pdo, 'New Customer Order', $adminBody);
            foreach ($sentAdminEmails as $ae) {
                sendSmtpEmail($pdo, $ae, 'Shop Admin', 'New Order #' . $order['order_number'], $adminHtml, $err, 'admin_new_order');
            }
        }
    } catch (Throwable $e) {
        error_log('Order confirmation email error: ' . $e->getMessage());
    }
}

/**
 * Send order status / payment verification email to customer.
 */
function sendOrderStatusEmail(PDO $pdo, int $orderId, string $newStatus, string $extraNote = ''): void {
    try {
        $stmt = $pdo->prepare("
            SELECT o.*, u.name AS user_name, u.email AS user_email
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            WHERE o.id = ?
            LIMIT 1
        ");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order || empty($order['user_email'])) return;

        $statusLabel = ucwords(str_replace('_', ' ', $newStatus));
        $trackUrl    = SITE_URL . '/customer/order-detail.php?id=' . (int)$order['id'];

        $body = '<p>Hi <strong>' . htmlspecialchars($order['user_name'] ?? $order['shipping_name'], ENT_QUOTES, 'UTF-8') . '</strong>,</p>'
            . '<p>There is an update on your order <strong>#' . htmlspecialchars($order['order_number'], ENT_QUOTES, 'UTF-8') . '</strong>:</p>'
            . '<p style="background:#f8f9fa;padding:14px;border-radius:6px;border-left:4px solid #dc3545;font-size:15px;">'
            . '<strong>Current Status:</strong> <span style="color:#dc3545;">' . htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') . '</span>'
            . ($extraNote !== '' ? '<br><span style="font-size:13px;color:#4b5563;">' . htmlspecialchars($extraNote, ENT_QUOTES, 'UTF-8') . '</span>' : '')
            . '</p>'
            . '<p><strong>Order Total:</strong> ' . formatPrice((float)$order['total']) . ' (' . strtoupper($order['payment_method']) . ')</p>'
            . '<p style="text-align:center;margin-top:20px;">'
            . '<a href="' . htmlspecialchars($trackUrl, ENT_QUOTES, 'UTF-8') . '" style="background:#1a1a1a;color:#fff;padding:10px 22px;text-decoration:none;border-radius:6px;font-weight:bold;">View Order Details</a>'
            . '</p>';

        $subject = 'Order #' . $order['order_number'] . ' Update: ' . $statusLabel;
        $html    = buildEmailTemplate($pdo, 'Order Status Notification', $body);
        $err     = null;

        sendSmtpEmail($pdo, $order['user_email'], $order['user_name'] ?? $order['shipping_name'], $subject, $html, $err, 'order_status', isset($order['user_id']) ? (int)$order['user_id'] : null);
    } catch (Throwable $e) {
        error_log('Order status email error: ' . $e->getMessage());
    }
}
