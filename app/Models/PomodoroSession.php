<?php
require_once __DIR__ . '/../Core/Database.php';

/**
 * Quản lý dữ liệu phiên tập trung Pomodoro trong bảng `pomodoro_sessions`.
 */
class PomodoroSession
{
    public const DAILY_GOAL_CYCLES = 4;

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Chuẩn hóa tên chế độ Pomodoro hợp lệ.
     */
    public static function normalizeMode(?string $mode): ?string
    {
        $clean = is_string($mode) ? strtolower(trim($mode)) : '';
        if ($clean === 'work') {
            $clean = 'focus';
        }
        $allowed = ['focus', 'short_break', 'long_break'];
        return in_array($clean, $allowed, true) ? $clean : null;
    }

    /**
     * Lưu một phiên Pomodoro vừa hoàn thành vào MySQL.
     */
    public function create(int $userId, int $durationMinutes, string $mode = 'focus'): int
    {
        $normalizedMode = self::normalizeMode($mode) ?? 'focus';
        $duration = max(1, min(180, $durationMinutes));

        $stmt = $this->db->prepare("
            INSERT INTO pomodoro_sessions (user_id, duration_minutes, mode, completed_at)
            VALUES (:user_id, :duration_minutes, :mode, NOW())
        ");
        $stmt->execute([
            'user_id'          => $userId,
            'duration_minutes' => $duration,
            'mode'             => $normalizedMode,
        ]);

        return (int)$this->db->lastInsertId();
    }

    /**
     * Tìm một phiên Pomodoro theo ID và kiểm tra đúng chủ sở hữu.
     */
    public function findById(int $id, int $userId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT id, user_id, duration_minutes, mode, completed_at
            FROM pomodoro_sessions
            WHERE id = :id AND user_id = :user_id
            LIMIT 1
        ");
        $stmt->execute([
            'id'      => $id,
            'user_id' => $userId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Thống kê các phiên Pomodoro hoàn thành trong ngày hôm nay của người dùng.
     */
    public function getTodaySummary(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN mode IN ('focus', 'work') THEN 1 ELSE 0 END), 0) AS focus_cycles,
                COALESCE(SUM(CASE WHEN mode IN ('focus', 'work') THEN duration_minutes ELSE 0 END), 0) AS focus_minutes,
                COUNT(*) AS all_sessions
            FROM pomodoro_sessions
            WHERE user_id = :user_id
              AND DATE(completed_at) = CURDATE()
        ");
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $cycles = (int)($row['focus_cycles'] ?? 0);
        $minutes = (int)($row['focus_minutes'] ?? 0);
        $allSessions = (int)($row['all_sessions'] ?? 0);
        $percent = (int)min(100, round(($cycles / self::DAILY_GOAL_CYCLES) * 100));

        return [
            'cycles'        => $cycles,
            'total_minutes' => $minutes,
            'all_sessions'  => $allSessions,
            'goal'          => self::DAILY_GOAL_CYCLES,
            'percent'       => $percent,
        ];
    }

    /**
     * Tổng hợp số phiên và tổng phút tập trung tích lũy mọi thời gian.
     */
    public function getAllTimeSummary(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN mode IN ('focus', 'work') THEN 1 ELSE 0 END), 0) AS focus_cycles,
                COALESCE(SUM(CASE WHEN mode IN ('focus', 'work') THEN duration_minutes ELSE 0 END), 0) AS focus_minutes
            FROM pomodoro_sessions
            WHERE user_id = :user_id
        ");
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'cycles'        => (int)($row['focus_cycles'] ?? 0),
            'total_minutes' => (int)($row['focus_minutes'] ?? 0),
        ];
    }

    /**
     * Lấy danh sách lịch sử các phiên Pomodoro gần đây của người dùng.
     */
    public function getRecentSessions(int $userId, int $limit = 15): array
    {
        $limit = max(1, min(100, $limit));
        $stmt = $this->db->prepare("
            SELECT id, user_id, duration_minutes, mode, completed_at
            FROM pomodoro_sessions
            WHERE user_id = :user_id
            ORDER BY completed_at DESC, id DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Xóa một bản ghi lịch sử Pomodoro thuộc về người dùng (chống IDOR).
     */
    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare("
            DELETE FROM pomodoro_sessions
            WHERE id = :id AND user_id = :user_id
        ");
        $stmt->execute([
            'id'      => $id,
            'user_id' => $userId,
        ]);
        return $stmt->rowCount() > 0;
    }
}
