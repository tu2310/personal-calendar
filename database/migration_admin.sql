-- Migration: Bổ sung phân quyền Admin & User và danh mục dùng chung hệ thống
-- Chạy tự động qua `npm run db:setup` hoặc import trực tiếp vào MySQL nếu nâng cấp từ DB cũ.

ALTER TABLE `users`
    ADD COLUMN `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user' AFTER `avatar`,
    ADD COLUMN `status` ENUM('active', 'banned') NOT NULL DEFAULT 'active' AFTER `role`,
    ADD INDEX `idx_users_role_status` (`role`, `status`);

UPDATE `users`
SET `role` = 'admin', `status` = 'active'
WHERE `email` = 'admin' OR `id` = 1;

ALTER TABLE `categories`
    MODIFY COLUMN `user_id` INT UNSIGNED DEFAULT NULL;

UPDATE `categories`
SET `user_id` = NULL
WHERE `user_id` = 1 AND `id` BETWEEN 1 AND 7;
