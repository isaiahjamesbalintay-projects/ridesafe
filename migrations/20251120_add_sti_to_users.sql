-- STI migration: add columns to users to unify roles
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `role` VARCHAR(32) NOT NULL DEFAULT 'passenger' AFTER `password_hash`,
  ADD COLUMN IF NOT EXISTS `first_name` VARCHAR(100) NULL AFTER `id`,
  ADD COLUMN IF NOT EXISTS `middle_name` VARCHAR(100) NULL AFTER `first_name`,
  ADD COLUMN IF NOT EXISTS `last_name` VARCHAR(100) NULL AFTER `middle_name`,
  ADD COLUMN IF NOT EXISTS `birthday` DATE NULL AFTER `last_name`,
  ADD COLUMN IF NOT EXISTS `gender` VARCHAR(32) NULL AFTER `birthday`,
  ADD COLUMN IF NOT EXISTS `address` TEXT NULL AFTER `gender`,
  ADD COLUMN IF NOT EXISTS `phone` VARCHAR(32) NULL AFTER `address`,
  ADD COLUMN IF NOT EXISTS `license_number` VARCHAR(64) NULL AFTER `phone`,
  ADD COLUMN IF NOT EXISTS `plate_number` VARCHAR(64) NULL AFTER `license_number`,
  ADD COLUMN IF NOT EXISTS `station_id` INT NULL AFTER `plate_number`,
  ADD COLUMN IF NOT EXISTS `toda_certificate_path` VARCHAR(255) NULL AFTER `station_id`,
  ADD COLUMN IF NOT EXISTS `profile_picture_path` VARCHAR(255) NULL AFTER `toda_certificate_path`,
  ADD COLUMN IF NOT EXISTS `is_approved` TINYINT(1) NOT NULL DEFAULT 0 AFTER `profile_picture_path`,
  ADD COLUMN IF NOT EXISTS `must_reset_password` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_approved`,
  ADD COLUMN IF NOT EXISTS `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `must_reset_password`,
  ADD COLUMN IF NOT EXISTS `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER `is_active`,
  ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`;

-- Indexes helpful for role/status
CREATE INDEX IF NOT EXISTS `idx_users_role` ON `users`(`role`);
CREATE INDEX IF NOT EXISTS `idx_users_active` ON `users`(`is_active`);
