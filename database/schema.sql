-- ============================================================================
-- Gym Membership and Slot Registration System
-- Database Schema (MySQL)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `gym_membership`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `gym_membership`;

-- ----------------------------------------------------------------------------
-- 1. Admin Users Table
-- Stores administrator accounts for backend authentication.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `email` VARCHAR(100) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admin_username` (`username`),
    UNIQUE KEY `uq_admin_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Members Table
-- Stores registered gym member profiles.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `members` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `address` TEXT NOT NULL,
    `password_hash` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_member_email` (`email`),
    UNIQUE KEY `uq_member_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Membership Plans Table
-- Stores available subscription plans (e.g., Monthly, Quarterly, Annual).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `membership_plans` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `plan_name` VARCHAR(100) NOT NULL,
    `description` TEXT NULL,
    `duration_days` INT UNSIGNED NOT NULL,
    `price` DECIMAL(10, 2) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_plan_name` (`plan_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Memberships Table
-- Links members to membership plans with start/expiry dates and status.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `memberships` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_id` INT UNSIGNED NOT NULL,
    `plan_id` INT UNSIGNED NOT NULL,
    `start_date` DATE NOT NULL,
    `expiry_date` DATE NOT NULL,
    `status` ENUM('active', 'expired', 'cancelled') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_memberships_member` (`member_id`),
    KEY `idx_memberships_plan` (`plan_id`),
    KEY `idx_memberships_status_expiry` (`status`, `expiry_date`),
    CONSTRAINT `fk_memberships_member`
        FOREIGN KEY (`member_id`) REFERENCES `members` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_memberships_plan`
        FOREIGN KEY (`plan_id`) REFERENCES `membership_plans` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Workout Slots Table
-- Stores gym workout time slots and their maximum capacity.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `workout_slots` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slot_name` VARCHAR(100) NOT NULL,
    `description` TEXT NULL,
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `max_capacity` INT UNSIGNED NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_slot_name_time` (`slot_name`, `start_time`, `end_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Bookings Table
-- Stores member reservations for workout slots on specific dates.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `bookings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_id` INT UNSIGNED NOT NULL,
    `slot_id` INT UNSIGNED NOT NULL,
    `booking_date` DATE NOT NULL,
    `status` ENUM('confirmed', 'cancelled') NOT NULL DEFAULT 'confirmed',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_bookings_member` (`member_id`),
    KEY `idx_bookings_slot_date_status` (`slot_id`, `booking_date`, `status`),
    CONSTRAINT `fk_bookings_member`
        FOREIGN KEY (`member_id`) REFERENCES `members` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_bookings_slot`
        FOREIGN KEY (`slot_id`) REFERENCES `workout_slots` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Payments Table
-- Stores payment records and statuses for members and memberships.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_id` INT UNSIGNED NOT NULL,
    `membership_id` INT UNSIGNED NULL,
    `amount` DECIMAL(10, 2) NOT NULL,
    `payment_method` ENUM('cash', 'card', 'upi', 'bank_transfer') NOT NULL DEFAULT 'cash',
    `payment_status` ENUM('pending', 'completed', 'failed', 'refunded') NOT NULL DEFAULT 'completed',
    `transaction_reference` VARCHAR(100) NULL,
    `payment_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `notes` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_payments_member` (`member_id`),
    KEY `idx_payments_membership` (`membership_id`),
    KEY `idx_payments_status` (`payment_status`),
    CONSTRAINT `fk_payments_member`
        FOREIGN KEY (`member_id`) REFERENCES `members` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_payments_membership`
        FOREIGN KEY (`membership_id`) REFERENCES `memberships` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. User Fitness Selections Table
-- Stores user fitness preferences (category, training style, muscle groups,
-- duration in months, auto-calculated price) for admin categorization.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_fitness_selections` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `member_name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `category` ENUM('Only Gym', 'Only Zumba', 'Gym + Zumba', 'Yoga', 'Cardio') NOT NULL,
    `training_style` VARCHAR(100) NULL,
    `muscle_groups` VARCHAR(255) NULL,
    `duration_months` INT UNSIGNED NOT NULL DEFAULT 1,
    `calculated_price` DECIMAL(10, 2) NOT NULL,
    `preferred_slot_time` VARCHAR(50) NOT NULL,
    `slot_id` INT UNSIGNED NULL,
    `booking_date` DATE NULL,
    `admin_category_tag` VARCHAR(100) NULL,
    `status` ENUM('pending', 'categorized', 'approved') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_fitness_category` (`category`),
    KEY `idx_fitness_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
