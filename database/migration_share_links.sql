-- Migration: Bổ sung bảng `share_links` cho chức năng Chia sẻ 1 sự kiện cụ thể và Chia sẻ lịch theo ngày
-- Không xóa hay thay đổi dữ liệu các bảng `shares`, `public_shares`, `events` hiện có.

CREATE TABLE IF NOT EXISTS `share_links` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `share_type` enum('event','day') COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_id` int unsigned DEFAULT NULL,
  `share_date` date DEFAULT NULL,
  `token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `revoked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_share_links_token` (`token`),
  KEY `idx_share_links_user` (`user_id`,`is_active`,`created_at`),
  KEY `idx_share_links_event` (`event_id`),
  KEY `idx_share_links_date` (`user_id`,`share_date`),
  CONSTRAINT `fk_share_links_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_share_links_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
