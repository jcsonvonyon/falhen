-- Falhen Productions Relational Database Schema (InnoDB / utf8mb4_unicode_ci)
-- Safe for idempotent execution against any pre-selected database (cPanel / local).

-- 1. Client Inquiries & Discovery Call Requests
CREATE TABLE IF NOT EXISTS `inquiries` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `phone` VARCHAR(50) DEFAULT NULL,
    `company` VARCHAR(150) DEFAULT NULL,
    `service_type` VARCHAR(100) NOT NULL,
    `budget_range` VARCHAR(100) DEFAULT NULL,
    `project_details` TEXT NOT NULL,
    `source_page` VARCHAR(255) DEFAULT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'new',
    `assigned_to_username` VARCHAR(100) DEFAULT NULL,
    `assigned_to_name` VARCHAR(150) DEFAULT NULL,
    `assigned_to_email` VARCHAR(150) DEFAULT NULL,
    `assigned_by` VARCHAR(100) DEFAULT NULL,
    `assigned_at` DATETIME DEFAULT NULL,
    `assignment_note` TEXT DEFAULT NULL,
    `internal_notes` TEXT DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_inquiries_status_created` (`status`, `created_at`),
    INDEX `idx_inquiries_email_created` (`email`, `created_at`),
    INDEX `idx_inquiries_assignee_status_created` (`assigned_to_username`, `status`, `created_at`),
    INDEX `idx_inquiries_assignee_email` (`assigned_to_email`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1b. Inquiry Team Assignments & Email Dispatch History
CREATE TABLE IF NOT EXISTS `inquiry_assignments` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `inquiry_id` INT NOT NULL,
    `assigned_to_username` VARCHAR(100) NOT NULL,
    `assigned_to_name` VARCHAR(150) NOT NULL,
    `assigned_to_email` VARCHAR(150) NOT NULL,
    `assigned_by_username` VARCHAR(100) NOT NULL,
    `assigned_by_name` VARCHAR(150) NOT NULL DEFAULT '',
    `note` TEXT DEFAULT NULL,
    `email_sent` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_inq_assign_inquiry` (`inquiry_id`, `created_at`),
    INDEX `idx_inq_assign_user` (`assigned_to_username`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Services Offered
CREATE TABLE IF NOT EXISTS `services` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `title` VARCHAR(150) NOT NULL,
    `subtitle` VARCHAR(255) DEFAULT NULL,
    `description` TEXT NOT NULL,
    `icon` VARCHAR(100) NOT NULL,
    `image_url` VARCHAR(255) DEFAULT NULL,
    `featured` TINYINT(1) DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_services_featured_id` (`featured`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Portfolio & Case Studies
CREATE TABLE IF NOT EXISTS `portfolio` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(200) NOT NULL,
    `category` VARCHAR(100) NOT NULL,
    `client` VARCHAR(150) DEFAULT NULL,
    `thumbnail_url` VARCHAR(255) NOT NULL,
    `video_url` VARCHAR(255) DEFAULT NULL,
    `description` TEXT DEFAULT NULL,
    `featured` TINYINT(1) DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_portfolio_cat_feat_id` (`category`, `featured`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Testimonials
CREATE TABLE IF NOT EXISTS `testimonials` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `client_name` VARCHAR(150) NOT NULL,
    `company_role` VARCHAR(150) DEFAULT NULL,
    `avatar_url` VARCHAR(255) DEFAULT NULL,
    `content` TEXT NOT NULL,
    `rating` TINYINT(1) DEFAULT 5,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Admin Users & Staff Authentication
CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(100) NOT NULL UNIQUE,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `alt_email` VARCHAR(150) DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(150) NOT NULL DEFAULT 'Staff Member',
    `role` VARCHAR(50) DEFAULT 'Staff',
    `avatar` VARCHAR(500) DEFAULT NULL,
    `is_owner` TINYINT(1) DEFAULT 0,
    `status` ENUM('active', 'pending_activation', 'suspended') DEFAULT 'active',
    `reset_otp` VARCHAR(64) DEFAULT NULL,
    `reset_token` VARCHAR(255) DEFAULT NULL,
    `reset_expires` DATETIME DEFAULT NULL,
    `remember_token` VARCHAR(255) DEFAULT NULL,
    `last_login_at` DATETIME DEFAULT NULL,
    `last_login_ip` VARCHAR(45) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_admin_users_email_status` (`email`, `status`),
    INDEX `idx_admin_users_username_status` (`username`, `status`),
    INDEX `idx_admin_users_alt_email` (`alt_email`),
    INDEX `idx_admin_users_remember_token` (`remember_token`),
    INDEX `idx_admin_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Security & Activity Audit Logs
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `actor_username` VARCHAR(150) NOT NULL DEFAULT 'system',
    `action_type` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(100) NOT NULL DEFAULT 'system',
    `entity_id` VARCHAR(100) DEFAULT NULL,
    `details` TEXT DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_audit_actor` (`actor_username`),
    INDEX `idx_audit_action` (`action_type`),
    INDEX `idx_audit_action_created` (`action_type`, `created_at`),
    INDEX `idx_audit_entity` (`entity_type`, `entity_id`),
    INDEX `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
