-- =============================================================================
-- Academic Certificate Distributor & Verification System (@sak.edu.ph)
-- Database Schema (MySQL 8.0+ / MariaDB 10.4+, InnoDB, utf8mb4)
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `sak_cert_distributor`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `sak_cert_distributor`;

-- -----------------------------------------------------------------------------
-- 1. Recipients & Certificate Registry
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `recipients` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `student_id` VARCHAR(64) NOT NULL,
    `full_name` VARCHAR(255) NOT NULL,
    `email` VARCHAR(255) NOT NULL,
    `award_title` VARCHAR(255) NOT NULL,
    `event_date` DATE NOT NULL,
    `certificate_code` VARCHAR(64) NOT NULL,
    `pdf_path` VARCHAR(512) NULL DEFAULT NULL,
    `status` ENUM('pending', 'sent', 'claimed', 'revoked') NOT NULL DEFAULT 'pending',
    `claimed_at` DATETIME NULL DEFAULT NULL,
    `emailed_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_recipients_email` (`email`),
    UNIQUE KEY `uq_recipients_certificate_code` (`certificate_code`),
    KEY `idx_recipients_status` (`status`),
    KEY `idx_recipients_student_id` (`student_id`),
    KEY `idx_recipients_created_at` (`created_at`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. Institutional Email OTP Verifications
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `otp_verifications` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(255) NOT NULL,
    `otp_hash` VARCHAR(255) NOT NULL,
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_otp_email_created_at` (`email`, `created_at`),
    KEY `idx_otp_email_expires_at` (`email`, `expires_at`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. Security & Distribution Audit Logs
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `recipient_id` INT UNSIGNED NULL DEFAULT NULL,
    `action` VARCHAR(100) NOT NULL,
    `details` TEXT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_logs_recipient_id` (`recipient_id`),
    KEY `idx_audit_logs_action_created_at` (`action`, `created_at`),
    CONSTRAINT `fk_audit_logs_recipient`
        FOREIGN KEY (`recipient_id`)
        REFERENCES `recipients` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
