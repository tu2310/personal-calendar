-- Migration: Lưu trạng thái hoàn thành theo từng ngày xuất hiện cho lịch lặp (daily / weekly / monthly)
-- An toàn để chạy nhiều lần, không làm mất dữ liệu lịch sử.

CREATE TABLE IF NOT EXISTS event_occurrence_completions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    occurrence_date DATE NOT NULL,
    status ENUM('pending', 'completed') NOT NULL DEFAULT 'completed',
    completed_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_event_occ (event_id, occurrence_date),
    KEY idx_occ_user_date (user_id, occurrence_date),
    CONSTRAINT fk_occ_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT fk_occ_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chuyển các sự kiện lặp hiện đang đánh dấu completed ở cấp bản ghi cha sang đúng ngày đã cập nhật/thực hiện
INSERT IGNORE INTO event_occurrence_completions (event_id, user_id, occurrence_date, status, completed_at, updated_at)
SELECT
    id,
    user_id,
    CASE
        WHEN updated_at IS NOT NULL AND DATE(updated_at) >= DATE(start_time) THEN DATE(updated_at)
        ELSE DATE(start_time)
    END,
    'completed',
    COALESCE(updated_at, NOW()),
    NOW()
FROM events
WHERE repeat_type IN ('daily', 'weekly', 'monthly')
  AND status = 'completed'
  AND deleted_at IS NULL;

-- Đưa trạng thái mặc định của khuôn mẫu sự kiện lặp về pending để các ngày khác giữ trạng thái độc lập
UPDATE events
SET status = 'pending'
WHERE repeat_type IN ('daily', 'weekly', 'monthly')
  AND status = 'completed';
