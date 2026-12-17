-- OJT Attendance Monitoring System Database Schema
-- MySQL Database

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

-- Database creation
CREATE DATABASE IF NOT EXISTS `ojt_attendance` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ojt_attendance`;

-- Users table (Admin and Students)
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` varchar(20) NOT NULL,
  `password` varchar(255) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `middle_name` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `role` enum('admin','student') NOT NULL DEFAULT 'student',
  `status` enum('active','inactive','pending','deleted') NOT NULL DEFAULT 'pending',
  `required_hours` decimal(6,2) NOT NULL DEFAULT 0.00,
  `password_changed` tinyint(1) NOT NULL DEFAULT 0,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` int(11) DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_id` (`student_id`),
  KEY `role` (`role`),
  KEY `status` (`status`),
  KEY `deleted_at` (`deleted_at`),
  KEY `deleted_by` (`deleted_by`),
  CONSTRAINT `fk_users_deleted_by` FOREIGN KEY (`deleted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- QR Codes table
CREATE TABLE `qr_codes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(64) NOT NULL,
  `type` enum('time_in','time_out') NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `expires_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `type` (`type`),
  KEY `is_active` (`is_active`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `qr_codes_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Attendance records table
CREATE TABLE `attendance` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `date` date NOT NULL,
  `time_in` datetime DEFAULT NULL,
  `time_out` datetime DEFAULT NULL,
  `time_in_qr_id` int(11) DEFAULT NULL,
  `time_out_qr_id` int(11) DEFAULT NULL,
  `rendered_hours` decimal(5,2) NOT NULL DEFAULT 0.00,
  `status` enum('present','absent','incomplete','late','early_leave','excused') NOT NULL DEFAULT 'incomplete',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_date` (`student_id`,`date`),
  KEY `student_id` (`student_id`),
  KEY `date` (`date`),
  KEY `status` (`status`),
  KEY `time_in_qr_id` (`time_in_qr_id`),
  KEY `time_out_qr_id` (`time_out_qr_id`),
  CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `attendance_ibfk_2` FOREIGN KEY (`time_in_qr_id`) REFERENCES `qr_codes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `attendance_ibfk_3` FOREIGN KEY (`time_out_qr_id`) REFERENCES `qr_codes` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- System settings table
CREATE TABLE `system_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`),
  KEY `updated_by` (`updated_by`),
  CONSTRAINT `system_settings_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Activity logs table
CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `action` (`action`),
  KEY `created_at` (`created_at`),
  CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Leave / excuse requests table
CREATE TABLE `leave_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `date_from` date NOT NULL,
  `date_to` date NOT NULL,
  `category` varchar(50) NOT NULL DEFAULT 'other',
  `reason` text NOT NULL,
  `proof_path` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_lr_student` (`student_id`),
  KEY `idx_lr_status` (`status`),
  KEY `idx_lr_dates` (`date_from`, `date_to`),
  KEY `fk_lr_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_lr_student` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_lr_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Holidays / suspensions (excluded from OJT schedule and auto-absent marking)
CREATE TABLE `holidays` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `holiday_date` date NOT NULL,
  `name` varchar(150) NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_holiday_date` (`holiday_date`),
  KEY `fk_holiday_creator` (`created_by`),
  CONSTRAINT `fk_holiday_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Admin announcements (broadcast to students as notifications)
CREATE TABLE `announcements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_announcer` (`created_by`),
  CONSTRAINT `fk_announcer` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- In-app notifications (bell)
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'system',
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_notif_user_read` (`user_id`, `is_read`),
  KEY `idx_notif_created` (`created_at`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default admin user (password: admin123)
-- Hash generated with: password_hash('admin123', PASSWORD_BCRYPT, ['cost' => 10])
INSERT INTO `users` (`student_id`, `password`, `first_name`, `last_name`, `email`, `role`, `status`, `password_changed`) VALUES
('ADMIN001', '$2y$10$N64pgh7JVmm1K5UIpvl4r.mn1lVh2C74N5Es9UU9K5M6OgYL5Zjfq', 'System', 'Administrator', 'admin@ojt.local', 'admin', 'active', 1);

-- Insert sample students for testing (password: student123)
-- Hash generated with: password_hash('student123', PASSWORD_BCRYPT, ['cost' => 10])
INSERT INTO `users` (`student_id`, `password`, `first_name`, `last_name`, `middle_name`, `email`, `phone`, `role`, `status`, `required_hours`, `password_changed`) VALUES
('2023-0001', '$2y$10$H7aaTY4qqIzEnciNXuJSs.bUqyOw91ccMwY31U.bmajGdiB.Gm3iW', 'Juan', 'Dela Cruz', 'Santos', 'juan.delacruz@student.edu', '09123456789', 'student', 'active', 300, 0),
('2023-0002', '$2y$10$H7aaTY4qqIzEnciNXuJSs.bUqyOw91ccMwY31U.bmajGdiB.Gm3iW', 'Maria', 'Santos', 'Reyes', 'maria.santos@student.edu', '09234567890', 'student', 'active', 300, 0),
('2023-0003', '$2y$10$H7aaTY4qqIzEnciNXuJSs.bUqyOw91ccMwY31U.bmajGdiB.Gm3iW', 'Pedro', 'Garcia', 'Lopez', 'pedro.garcia@student.edu', '09345678901', 'student', 'active', 300, 0),
('2023-0004', '$2y$10$H7aaTY4qqIzEnciNXuJSs.bUqyOw91ccMwY31U.bmajGdiB.Gm3iW', 'Ana', 'Rodriguez', 'Martinez', 'ana.rodriguez@student.edu', '09456789012', 'student', 'active', 300, 0),
('2023-0005', '$2y$10$H7aaTY4qqIzEnciNXuJSs.bUqyOw91ccMwY31U.bmajGdiB.Gm3iW', 'Carlos', 'Fernandez', 'Gonzalez', 'carlos.fernandez@student.edu', '09567890123', 'student', 'active', 300, 0);

-- Insert default system settings
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`) VALUES
('default_required_hours', '300', 'Default required OJT hours for students'),
('time_in_start', '07:00:00', 'Earliest allowed time-in'),
('time_in_end', '09:00:00', 'Latest allowed time-in'),
('time_out_start', '16:00:00', 'Earliest time-out'),
('time_out_end', '18:00:00', 'Latest time-out'),
('qr_code_expiry_hours', '24', 'QR code expiry in hours'),
('session_timeout', '3600', 'Session timeout in seconds'),
('email_enabled', '0', 'Enable email notifications (0/1)'),
('email_from_email', 'noreply@localhost', 'From email address'),
('email_from_name', 'OJT Attendance System', 'From name'),
('email_reply_to', 'noreply@localhost', 'Reply-to email'),
('email_bcc', '', 'BCC email for all notifications'),
('email_admin_alert', '', 'Admin alert email address'),
('email_smtp_host', '', 'SMTP host (optional)'),
('email_smtp_port', '587', 'SMTP port'),
('email_smtp_user', '', 'SMTP username'),
('email_smtp_pass', '', 'SMTP password'),
('email_smtp_secure', 'tls', 'SMTP encryption (tls/ssl)'),
('ojt_weekdays', '1,2,3,4,5', 'Scheduled OJT weekdays ISO format (1=Mon..7=Sun), comma-separated'),
('auto_absent_enabled', '1', 'Enable nightly auto-absent marking (0/1)');

COMMIT;