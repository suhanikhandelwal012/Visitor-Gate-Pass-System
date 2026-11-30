-- ============================================================================
-- Visitor Gate Pass System - MySQL Database Schema & Sample Data
-- Database: visitor_gate_pass_db
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `visitor_gate_pass_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `visitor_gate_pass_db`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `remember_tokens`;
DROP TABLE IF EXISTS `contact_messages`;
DROP TABLE IF EXISTS `visitor_logs`;
DROP TABLE IF EXISTS `gate_passes`;
DROP TABLE IF EXISTS `approvals`;
DROP TABLE IF EXISTS `visit_requests`;
DROP TABLE IF EXISTS `visitors`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- Table 1: users
-- Stores administrators, employees (hosts), and security personnel.
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `username` VARCHAR(60) NULL UNIQUE,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `phone` VARCHAR(20) NOT NULL,
  `password` VARCHAR(255) NOT NULL,
  `department` VARCHAR(100) NOT NULL,
  `role` ENUM('admin', 'employee', 'security') NOT NULL DEFAULT 'employee',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  INDEX `idx_users_role` (`role`),
  INDEX `idx_users_department` (`department`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Table 2: visitors
-- Stores unique visitor profiles to avoid redundant visitor duplication.
-- ----------------------------------------------------------------------------
CREATE TABLE `visitors` (
  `visitor_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `organization` VARCHAR(150) NOT NULL,
  `identification_details` VARCHAR(150) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`visitor_id`),
  INDEX `idx_visitors_phone` (`phone`),
  INDEX `idx_visitors_name` (`full_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Table 3: visit_requests
-- Stores submitted visitor entry requests linked to visitors and host users.
-- ----------------------------------------------------------------------------
CREATE TABLE `visit_requests` (
  `request_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_code` VARCHAR(32) NOT NULL UNIQUE,
  `visitor_id` INT UNSIGNED NOT NULL,
  `host_id` INT UNSIGNED NOT NULL,
  `department` VARCHAR(100) NOT NULL,
  `purpose` TEXT NOT NULL,
  `visit_date` DATE NOT NULL,
  `expected_entry_time` TIME NOT NULL,
  `expected_exit_time` TIME NOT NULL,
  `number_of_visitors` INT UNSIGNED NOT NULL DEFAULT 1,
  `status` ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`request_id`),
  INDEX `idx_vr_status` (`status`),
  INDEX `idx_vr_visit_date` (`visit_date`),
  CONSTRAINT `fk_visit_requests_visitor`
    FOREIGN KEY (`visitor_id`) REFERENCES `visitors` (`visitor_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_visit_requests_host`
    FOREIGN KEY (`host_id`) REFERENCES `users` (`user_id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Table 4: approvals
-- Stores approval/rejection decisions, remarks, approver identity and timestamp.
-- ----------------------------------------------------------------------------
CREATE TABLE `approvals` (
  `approval_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_id` INT UNSIGNED NOT NULL UNIQUE,
  `approver_id` INT UNSIGNED NOT NULL,
  `decision` ENUM('Approved', 'Rejected') NOT NULL,
  `remarks` TEXT NULL,
  `approved_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`approval_id`),
  CONSTRAINT `fk_approvals_request`
    FOREIGN KEY (`request_id`) REFERENCES `visit_requests` (`request_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_approvals_approver`
    FOREIGN KEY (`approver_id`) REFERENCES `users` (`user_id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Table 5: visitor_logs
-- Stores actual security check-in/check-out timestamps and current status.
-- ----------------------------------------------------------------------------
CREATE TABLE `visitor_logs` (
  `log_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_id` INT UNSIGNED NOT NULL UNIQUE,
  `security_id` INT UNSIGNED NULL,
  `actual_entry_time` DATETIME NULL,
  `actual_exit_time` DATETIME NULL,
  `visitor_status` ENUM('Expected', 'Inside', 'Checked Out', 'Not Arrived') NOT NULL DEFAULT 'Expected',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`log_id`),
  INDEX `idx_logs_status` (`visitor_status`),
  CONSTRAINT `fk_visitor_logs_request`
    FOREIGN KEY (`request_id`) REFERENCES `visit_requests` (`request_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_visitor_logs_security`
    FOREIGN KEY (`security_id`) REFERENCES `users` (`user_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Table 6: gate_passes
-- Stores unique digital gate pass numbers and statuses for approved requests.
-- ----------------------------------------------------------------------------
CREATE TABLE `gate_passes` (
  `pass_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_id` INT UNSIGNED NOT NULL UNIQUE,
  `pass_number` VARCHAR(32) NOT NULL UNIQUE,
  `pass_status` ENUM('Approved', 'Used', 'Expired', 'Rejected') NOT NULL DEFAULT 'Approved',
  `generated_by` INT UNSIGNED NULL,
  `generated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`pass_id`),
  CONSTRAINT `fk_gate_passes_request`
    FOREIGN KEY (`request_id`) REFERENCES `visit_requests` (`request_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_gate_passes_user`
    FOREIGN KEY (`generated_by`) REFERENCES `users` (`user_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Table 7: contact_messages
-- Stores inquiries submitted via the Contact Us page.
-- ----------------------------------------------------------------------------
CREATE TABLE `contact_messages` (
  `message_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `subject` VARCHAR(200) NOT NULL,
  `message` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Table 8: remember_tokens
-- Stores hashed Remember Me cookie tokens (selector + validator hash).
-- ----------------------------------------------------------------------------
CREATE TABLE `remember_tokens` (
  `token_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `selector` VARCHAR(64) NOT NULL UNIQUE,
  `hashed_validator` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`token_id`),
  INDEX `idx_rt_expires` (`expires_at`),
  CONSTRAINT `fk_remember_tokens_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Seed Sample Users
-- Default passwords:
--   priya@vgps.edu      / priya     -> Employee@123
-- ============================================================================
INSERT INTO `users` (`user_id`, `full_name`, `username`, `email`, `phone`, `password`, `department`, `role`, `is_active`, `must_change_password`) VALUES
(1, 'Dr. Rajesh Kulkarni', 'admin', 'admin@vgps.edu', '9876543210', '$2y$12$XKEO8EiIDhAoKLY4PFBZcemGR4ZmnOyVTGp8N0xNaxk56LojEREHm', 'Administration', 'admin', 1, 1),
(2, 'Prof. Amit Verma', 'employee', 'employee@vgps.edu', '9876543211', '$2y$12$uhoAc.fi6T3sSOdBq485QOa4Rw0DWj6U4sH3U6KArHL2kC.HTyF9.', 'Computer Science', 'employee', 1, 0),
(3, 'Dr. Priya Sharma', 'priya', 'priya@vgps.edu', '9876543212', '$2y$12$uhoAc.fi6T3sSOdBq485QOa4Rw0DWj6U4sH3U6KArHL2kC.HTyF9.', 'Electronics & Communication', 'employee', 1, 0),
(4, 'Vikram Singh', 'security', 'security@vgps.edu', '9876543213', '$2y$12$1TynMLxh5NvxxubylOy0jedXGOCBTLS5JY08gCvyKDfLd5i.SgEQ.', 'Campus Security', 'security', 1, 1);

-- ============================================================================
-- Seed Sample Visitors
-- ============================================================================
INSERT INTO `visitors` (`visitor_id`, `full_name`, `phone`, `email`, `organization`, `identification_details`) VALUES
(1, 'Ananya Deshmukh', '9820112233', 'ananya.d@techcorp.in', 'TechCorp Solutions Pvt. Ltd.', 'Aadhaar-XXXX-4821'),
(2, 'Rohan Mehta', '9811223344', 'rohan.mehta@edusystems.org', 'EduSystems India', 'PAN-ABCDE1234F'),
(3, 'Sneha Iyer', '9900112244', 'sneha.iyer@cloudbridge.io', 'CloudBridge Labs', 'DL-MH12-20210045'),
(4, 'Karan Malhotra', '9765432109', 'karan.m@apexvendor.com', 'Apex Lab Equipment', 'EmpID-APX-908');

-- ============================================================================
-- Seed Sample Visit Requests
-- ============================================================================
INSERT INTO `visit_requests` (`request_id`, `reference_code`, `visitor_id`, `host_id`, `department`, `purpose`, `visit_date`, `expected_entry_time`, `expected_exit_time`, `number_of_visitors`, `status`) VALUES
(1, 'REQ-2026-1001', 1, 2, 'Computer Science', 'Guest lecture coordination and curriculum review meeting', CURDATE(), '10:00:00', '13:00:00', 1, 'Approved'),
(2, 'REQ-2026-1002', 2, 3, 'Electronics & Communication', 'Campus placement drive pre-talk discussion', CURDATE(), '11:30:00', '15:00:00', 2, 'Approved'),
(3, 'REQ-2026-1003', 3, 2, 'Computer Science', 'Cloud workshop proposal presentation', DATE_ADD(CURDATE(), INTERVAL 1 DAY), '14:00:00', '16:30:00', 1, 'Pending'),
(4, 'REQ-2026-1004', 4, 1, 'Administration', 'Annual laboratory equipment maintenance inspection', DATE_SUB(CURDATE(), INTERVAL 1 DAY), '09:30:00', '12:30:00', 2, 'Approved'),
(5, 'REQ-2026-1005', 4, 3, 'Electronics & Communication', 'Unscheduled vendor product demo', CURDATE(), '16:00:00', '17:00:00', 1, 'Rejected');

-- ============================================================================
-- Seed Sample Approvals
-- ============================================================================
INSERT INTO `approvals` (`approval_id`, `request_id`, `approver_id`, `decision`, `remarks`) VALUES
(1, 1, 2, 'Approved', 'Confirmed meeting in CS Seminar Hall.'),
(2, 2, 3, 'Approved', 'Approved for placement coordination with T&P team.'),
(3, 4, 1, 'Approved', 'Verified annual maintenance contract schedule.'),
(4, 5, 3, 'Rejected', 'Please reschedule through procurement office.');

-- ============================================================================
-- Seed Sample Gate Passes (only for Approved requests)
-- ============================================================================
INSERT INTO `gate_passes` (`pass_id`, `request_id`, `pass_number`, `pass_status`, `generated_by`) VALUES
(1, 1, 'VGP-2026-1001', 'Approved', 2),
(2, 2, 'VGP-2026-1002', 'Approved', 3),
(3, 4, 'VGP-2026-1004', 'Used', 1);

-- ============================================================================
-- Seed Sample Visitor Logs
-- ============================================================================
INSERT INTO `visitor_logs` (`log_id`, `request_id`, `security_id`, `actual_entry_time`, `actual_exit_time`, `visitor_status`) VALUES
(1, 1, 4, CONCAT(CURDATE(), ' 10:05:00'), NULL, 'Inside'),
(2, 2, NULL, NULL, NULL, 'Expected'),
(3, 4, 4, CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 09:40:00'), CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 12:15:00'), 'Checked Out');
