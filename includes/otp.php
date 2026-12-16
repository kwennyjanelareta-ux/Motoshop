<?php
/**
 * MotoShop – Cryptographic OTP & Password Reset Service
 * includes/otp.php
 */

const OTP_EXPIRY_MINUTES   = 5;
const OTP_MAX_ATTEMPTS     = 5;
const OTP_RESEND_COOLDOWN  = 60; // seconds

/**
 * Ensure OTP, password reset, email log, and notification link schema exist.
 */
function ensureAuthAndNotifSchema(PDO $pdo): void {
    if (!empty($_SESSION['_schema_checked_v2'])) {
        return;
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `email_otps` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` INT UNSIGNED NOT NULL,
            `email` VARCHAR(150) NOT NULL,
            `otp_hash` VARCHAR(255) NOT NULL,
            `purpose` ENUM('login','register','password_reset') NOT NULL DEFAULT 'login',
            `attempts` INT NOT NULL DEFAULT 0,
            `max_attempts` INT NOT NULL DEFAULT 5,
            `expires_at` DATETIME NOT NULL,
            `used_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_email_otps_user` (`user_id`),
            KEY `idx_email_otps_email_purpose` (`email`, `purpose`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `password_resets` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` INT UNSIGNED NOT NULL,
            `email` VARCHAR(150) NOT NULL,
            `otp_hash` VARCHAR(255) NOT NULL,
            `reset_token` VARCHAR(128) DEFAULT NULL,
            `attempts` INT NOT NULL DEFAULT 0,
            `max_attempts` INT NOT NULL DEFAULT 5,
            `expires_at` DATETIME NOT NULL,
            `used_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_password_resets_user` (`user_id`),
            KEY `idx_password_resets_email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS `email_logs` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` INT UNSIGNED DEFAULT NULL,
            `recipient_email` VARCHAR(150) NOT NULL,
            `subject` VARCHAR(255) NOT NULL,
            `type` VARCHAR(60) NOT NULL DEFAULT 'general',
            `status` ENUM('sent','failed') NOT NULL DEFAULT 'sent',
            `error_message` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_email_logs_user` (`user_id`),
            KEY `idx_email_logs_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $colChk = $pdo->query("SHOW COLUMNS FROM `notifications` LIKE 'link'")->fetch();
        if (!$colChk) {
            $pdo->exec("ALTER TABLE `notifications` ADD COLUMN `link` VARCHAR(255) DEFAULT NULL AFTER `type`");
        }

        // Auto-attach generated seed product images if products have NULL image
        $seedImgMap = [
            'HLM-001' => 'hlm-001.png', 'HLM-002' => 'hlm-002.png',
            'TIR-001' => 'tir-001.png', 'TIR-002' => 'tir-002.png',
            'OIL-001' => 'oil-001.png', 'OIL-002' => 'oil-002.png',
            'BRK-001' => 'brk-001.png', 'BRK-002' => 'brk-002.png',
            'CHN-001' => 'chn-001.png', 'CHN-002' => 'chn-002.png',
            'BAT-001' => 'bat-001.png', 'BAT-002' => 'bat-002.png',
            'MIR-001' => 'mir-001.png', 'MIR-002' => 'mir-002.png',
            'HDL-001' => 'hdl-001.png', 'HDL-002' => 'hdl-002.png',
            'ACC-001' => 'acc-001.png', 'ACC-002' => 'acc-002.png',
            'SPR-001' => 'spr-001.png', 'SPR-002' => 'spr-002.png',
        ];
        $updImg = $pdo->prepare("UPDATE products SET image = ? WHERE product_code = ? AND (image IS NULL OR image = '')");
        foreach ($seedImgMap as $code => $imgFile) {
            if (is_file(UPLOAD_PATH . 'products/' . $imgFile)) {
                $updImg->execute([$imgFile, $code]);
            }
        }

        $_SESSION['_schema_checked_v2'] = true;
    } catch (PDOException $e) {
        // Non-fatal
    }
}

/**
 * Generate a cryptographically secure 6-digit OTP.
 */
function generateSecureOtp(): string {
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

/**
 * Check resend cooldown (returns remaining seconds, or 0 if allowed).
 */
function getOtpResendWaitSeconds(PDO $pdo, string $email, string $purpose, string $table = 'email_otps'): int {
    $email = strtolower(trim($email));
    if ($table === 'password_resets') {
        $stmt = $pdo->prepare("SELECT created_at FROM password_resets WHERE email = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$email]);
    } else {
        $stmt = $pdo->prepare("SELECT created_at FROM email_otps WHERE email = ? AND purpose = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$email, $purpose]);
    }
    $last = $stmt->fetchColumn();
    if (!$last) {
        return 0;
    }
    $elapsed = time() - strtotime($last);
    return $elapsed < OTP_RESEND_COOLDOWN ? (OTP_RESEND_COOLDOWN - $elapsed) : 0;
}

/**
 * Create & store a hashed OTP in email_otps (invalidating previous unused OTPs for same purpose).
 */
function createEmailOtp(PDO $pdo, int $userId, string $email, string $purpose = 'login'): array {
    ensureAuthAndNotifSchema($pdo);
    $email = strtolower(trim($email));
    $wait  = getOtpResendWaitSeconds($pdo, $email, $purpose, 'email_otps');
    if ($wait > 0) {
        return ['success' => false, 'wait' => $wait, 'error' => "Please wait {$wait} seconds before requesting a new OTP."];
    }

    // Invalidate any prior unused OTPs for this user & purpose
    $pdo->prepare("UPDATE email_otps SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL")
        ->execute([$userId, $purpose]);

    $otp     = generateSecureOtp();
    $otpHash = password_hash($otp, PASSWORD_DEFAULT);
    $expires = date('Y-m-d H:i:s', time() + (OTP_EXPIRY_MINUTES * 60));

    $stmt = $pdo->prepare("
        INSERT INTO email_otps (user_id, email, otp_hash, purpose, attempts, max_attempts, expires_at, created_at)
        VALUES (?, ?, ?, ?, 0, ?, ?, NOW())
    ");
    $stmt->execute([$userId, $email, $otpHash, $purpose, OTP_MAX_ATTEMPTS, $expires]);

    return ['success' => true, 'otp' => $otp, 'expires_at' => $expires];
}

/**
 * Verify an OTP from email_otps. Enforces expiry, max attempts, and single-use invalidation.
 */
function verifyEmailOtp(PDO $pdo, int $userId, string $otpInput, string $purpose = 'login'): array {
    ensureAuthAndNotifSchema($pdo);
    $otpInput = preg_replace('/\D/', '', trim($otpInput));
    if (strlen($otpInput) !== 6) {
        return ['success' => false, 'error' => 'Please enter a valid 6-digit OTP code.'];
    }

    $stmt = $pdo->prepare("
        SELECT * FROM email_otps
        WHERE user_id = ? AND purpose = ? AND used_at IS NULL
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->execute([$userId, $purpose]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['success' => false, 'error' => 'No active OTP found. Please request a new OTP.'];
    }

    if (strtotime($row['expires_at']) < time()) {
        $pdo->prepare("UPDATE email_otps SET used_at = NOW() WHERE id = ?")->execute([$row['id']]);
        return ['success' => false, 'expired' => true, 'error' => 'OTP has expired. Please request a new code.'];
    }

    if ((int)$row['attempts'] >= (int)$row['max_attempts']) {
        $pdo->prepare("UPDATE email_otps SET used_at = NOW() WHERE id = ?")->execute([$row['id']]);
        return ['success' => false, 'locked' => true, 'error' => 'Too many incorrect attempts. Please request a new OTP.'];
    }

    if (!password_verify($otpInput, $row['otp_hash'])) {
        $newAttempts = (int)$row['attempts'] + 1;
        $pdo->prepare("UPDATE email_otps SET attempts = ? WHERE id = ?")->execute([$newAttempts, $row['id']]);
        $left = max(0, (int)$row['max_attempts'] - $newAttempts);
        if ($left === 0) {
            $pdo->prepare("UPDATE email_otps SET used_at = NOW() WHERE id = ?")->execute([$row['id']]);
            return ['success' => false, 'locked' => true, 'error' => 'Maximum OTP attempts exceeded. Please request a new code.'];
        }
        return ['success' => false, 'error' => "Incorrect OTP code. {$left} attempt(s) remaining."];
    }

    // Mark OTP as used immediately (prevent reuse)
    $pdo->prepare("UPDATE email_otps SET used_at = NOW() WHERE id = ?")->execute([$row['id']]);
    return ['success' => true];
}

/**
 * Create a password reset OTP in password_resets.
 */
function createPasswordResetOtp(PDO $pdo, int $userId, string $email): array {
    ensureAuthAndNotifSchema($pdo);
    $email = strtolower(trim($email));
    $wait  = getOtpResendWaitSeconds($pdo, $email, 'password_reset', 'password_resets');
    if ($wait > 0) {
        return ['success' => false, 'wait' => $wait, 'error' => "Please wait {$wait} seconds before requesting another reset OTP."];
    }

    $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")
        ->execute([$userId]);

    $otp     = generateSecureOtp();
    $otpHash = password_hash($otp, PASSWORD_DEFAULT);
    $expires = date('Y-m-d H:i:s', time() + (OTP_EXPIRY_MINUTES * 60));

    $stmt = $pdo->prepare("
        INSERT INTO password_resets (user_id, email, otp_hash, attempts, max_attempts, expires_at, created_at)
        VALUES (?, ?, ?, 0, ?, ?, NOW())
    ");
    $stmt->execute([$userId, $email, $otpHash, OTP_MAX_ATTEMPTS, $expires]);

    return ['success' => true, 'otp' => $otp, 'expires_at' => $expires];
}

/**
 * Verify password reset OTP and issue a short-lived single-use reset_token.
 */
function verifyPasswordResetOtp(PDO $pdo, string $email, string $otpInput): array {
    ensureAuthAndNotifSchema($pdo);
    $email    = strtolower(trim($email));
    $otpInput = preg_replace('/\D/', '', trim($otpInput));
    if (strlen($otpInput) !== 6) {
        return ['success' => false, 'error' => 'Please enter a valid 6-digit OTP code.'];
    }

    $stmt = $pdo->prepare("
        SELECT * FROM password_resets
        WHERE email = ? AND used_at IS NULL
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['success' => false, 'error' => 'No active password reset OTP found.'];
    }

    if (strtotime($row['expires_at']) < time()) {
        $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = ?")->execute([$row['id']]);
        return ['success' => false, 'error' => 'Reset OTP has expired. Please request a new one.'];
    }

    if ((int)$row['attempts'] >= (int)$row['max_attempts']) {
        $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = ?")->execute([$row['id']]);
        return ['success' => false, 'error' => 'Too many incorrect attempts. Please request a new reset OTP.'];
    }

    if (!password_verify($otpInput, $row['otp_hash'])) {
        $newAttempts = (int)$row['attempts'] + 1;
        $pdo->prepare("UPDATE password_resets SET attempts = ? WHERE id = ?")->execute([$newAttempts, $row['id']]);
        $left = max(0, (int)$row['max_attempts'] - $newAttempts);
        return ['success' => false, 'error' => "Incorrect OTP code. {$left} attempt(s) remaining."];
    }

    $resetToken = bin2hex(random_bytes(32));
    $pdo->prepare("UPDATE password_resets SET reset_token = ? WHERE id = ?")->execute([$resetToken, $row['id']]);

    return ['success' => true, 'reset_token' => $resetToken, 'user_id' => (int)$row['user_id']];
}
