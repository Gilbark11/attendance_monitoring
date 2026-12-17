-- Migration: Add soft delete support to users table
-- Run this against existing databases after upgrading to v1.1.2+
-- Fresh installs use sql/schema.sql which already includes these columns.

ALTER TABLE `users`
  MODIFY COLUMN `status` enum('active','inactive','pending','deleted') NOT NULL DEFAULT 'pending',
  ADD COLUMN `deleted_at` timestamp NULL DEFAULT NULL AFTER `password_changed`,
  ADD COLUMN `deleted_by` int(11) DEFAULT NULL AFTER `deleted_at`,
  ADD KEY `deleted_at` (`deleted_at`),
  ADD KEY `deleted_by` (`deleted_by`),
  ADD CONSTRAINT `fk_users_deleted_by` FOREIGN KEY (`deleted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;
