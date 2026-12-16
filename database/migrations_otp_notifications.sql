-- ============================================================
-- MotoShop Migration: OTP, Password Resets, Email Logs & Notifications Link
-- ============================================================

ALTER TABLE `notifications`
  ADD COLUMN IF NOT EXISTS `link` VARCHAR(255) DEFAULT NULL AFTER `type`;

CREATE TABLE IF NOT EXISTS `email_otps` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED NOT NULL,
  `email`        VARCHAR(150) NOT NULL,
  `otp_hash`     VARCHAR(255) NOT NULL,
  `purpose`      ENUM('login','register','password_reset') NOT NULL DEFAULT 'login',
  `attempts`     INT          NOT NULL DEFAULT 0,
  `max_attempts` INT          NOT NULL DEFAULT 5,
  `expires_at`   DATETIME     NOT NULL,
  `used_at`      DATETIME     DEFAULT NULL,
  `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email_otps_user` (`user_id`),
  KEY `idx_email_otps_email_purpose` (`email`, `purpose`),
  CONSTRAINT `fk_email_otps_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED NOT NULL,
  `email`        VARCHAR(150) NOT NULL,
  `otp_hash`     VARCHAR(255) NOT NULL,
  `reset_token`  VARCHAR(128) DEFAULT NULL,
  `attempts`     INT          NOT NULL DEFAULT 0,
  `max_attempts` INT          NOT NULL DEFAULT 5,
  `expires_at`   DATETIME     NOT NULL,
  `used_at`      DATETIME     DEFAULT NULL,
  `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_password_resets_user` (`user_id`),
  KEY `idx_password_resets_email` (`email`),
  CONSTRAINT `fk_password_resets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_logs` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`         INT UNSIGNED DEFAULT NULL,
  `recipient_email` VARCHAR(150) NOT NULL,
  `subject`         VARCHAR(255) NOT NULL,
  `type`            VARCHAR(60)  NOT NULL DEFAULT 'general',
  `status`          ENUM('sent','failed') NOT NULL DEFAULT 'sent',
  `error_message`   TEXT         DEFAULT NULL,
  `created_at`      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email_logs_user` (`user_id`),
  KEY `idx_email_logs_status` (`status`),
  CONSTRAINT `fk_email_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
