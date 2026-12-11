<?php
require_once __DIR__ . '/../Core/Database.php';

/**
 * Quản lý liên kết chia sẻ lịch công khai (public_shares) và cộng tác viên (shares).
 */
class Share
{
    private PDO $db;
    private static bool $schemaChecked = false;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->ensureSchema();
    }

    /**
     * Đảm bảo bảng `public_shares` tồn tại an toàn khi nâng cấp lên Giai đoạn 4.1.
     */
    public function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS `public_shares` (
              `id` int unsigned NOT NULL AUTO_INCREMENT,
              `user_id` int unsigned NOT NULL,
              `token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
              `is_enabled` tinyint(1) NOT NULL DEFAULT '1',
              `show_details` tinyint(1) NOT NULL DEFAULT '1',
              `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_public_shares_user` (`user_id`),
              UNIQUE KEY `uniq_public_shares_token` (`token`),
              CONSTRAINT `fk_public_shares_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $colStmt = $this->db->query("SHOW COLUMNS FROM shares LIKE 'access_token'");
        if (!$colStmt || !$colStmt->fetch()) {
            $this->db->exec("
                ALTER TABLE `shares`
                ADD COLUMN `access_token` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `role`,
                ADD UNIQUE KEY `uniq_shares_access_token` (`access_token`)
            ");
        }

        $missing = $this->db->query("SELECT id FROM shares WHERE access_token IS NULL OR access_token = ''")->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($missing)) {
            $updTok = $this->db->prepare("UPDATE shares SET access_token = :token WHERE id = :id");
            foreach ($missing as $rowId) {
                $updTok->execute([
                    'token' => self::generateCollaboratorToken(),
                    'id'    => (int)$rowId,
                ]);
            }
        }

        $this->db->exec("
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /**
     * Sinh token chia sẻ phạm vi (1 sự kiện hoặc 1 ngày) bằng CSPRNG.
     */
    public static function generateScopedToken(string $type): string
    {
        $prefix = $type === 'day' ? 'sd_' : 'se_';
        return $prefix . bin2hex(random_bytes(16));
    }

    /**
     * Sinh token chia sẻ công khai ngẫu nhiên an toàn bằng CSPRNG.
     */
    public static function generateSecureToken(): string
    {
        return 'pc_' . bin2hex(random_bytes(16));
    }

    /**
     * Sinh token cá nhân cho từng cộng tác viên để truy cập ở chế độ chỉ xem (read-only).
     */
    public static function generateCollaboratorToken(): string
    {
        return 'sc_' . bin2hex(random_bytes(16));
    }

    /**
     * Lấy cấu hình liên kết chia sẻ công khai của người dùng (tạo mới nếu chưa có).
     */
    public function getOrCreatePublicShare(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT id, user_id, token, is_enabled, show_details, created_at, updated_at
            FROM public_shares
            WHERE user_id = :user_id
            LIMIT 1
        ");
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            return [
                'id'           => (int)$row['id'],
                'user_id'      => (int)$row['user_id'],
                'token'        => (string)$row['token'],
                'is_enabled'   => (int)$row['is_enabled'] === 1,
                'show_details' => (int)$row['show_details'] === 1,
                'created_at'   => (string)$row['created_at'],
                'updated_at'   => (string)$row['updated_at'],
            ];
        }

        $token = self::generateSecureToken();
        $ins = $this->db->prepare("
            INSERT INTO public_shares (user_id, token, is_enabled, show_details)
            VALUES (:user_id, :token, 1, 1)
        ");
        $ins->execute([
            'user_id' => $userId,
            'token'   => $token,
        ]);

        return $this->getOrCreatePublicShare($userId);
    }

    /**
     * Cập nhật trạng thái bật/tắt chia sẻ công khai và chế độ hiển thị chi tiết.
     */
    public function updatePublicSettings(int $userId, bool $isEnabled, bool $showDetails): array
    {
        $this->getOrCreatePublicShare($userId);

        $stmt = $this->db->prepare("
            UPDATE public_shares
            SET is_enabled = :is_enabled,
                show_details = :show_details,
                updated_at = NOW()
            WHERE user_id = :user_id
        ");
        $stmt->execute([
            'is_enabled'   => $isEnabled ? 1 : 0,
            'show_details' => $showDetails ? 1 : 0,
            'user_id'      => $userId,
        ]);

        return $this->getOrCreatePublicShare($userId);
    }

    /**
     * Tạo mới lại token công khai (vô hiệu hóa liên kết cũ ngay lập tức).
     */
    public function regeneratePublicToken(int $userId): array
    {
        $this->getOrCreatePublicShare($userId);
        $newToken = self::generateSecureToken();

        $stmt = $this->db->prepare("
            UPDATE public_shares
            SET token = :token,
                updated_at = NOW()
            WHERE user_id = :user_id
        ");
        $stmt->execute([
            'token'   => $newToken,
            'user_id' => $userId,
        ]);

        return $this->getOrCreatePublicShare($userId);
    }

    /**
     * Tra cứu thông tin chủ sở hữu lịch từ token công khai đang được bật.
     * Chỉ lấy tên & avatar công khai, tuyệt đối không lấy mật khẩu/email.
     */
    public function findActivePublicByToken(string $token): ?array
    {
        $cleanToken = trim($token);
        if ($cleanToken === '' || !preg_match('/^pc_[a-f0-9]{32}$/', $cleanToken)) {
            return null;
        }

        $stmt = $this->db->prepare("
            SELECT ps.id, ps.user_id, ps.token, ps.is_enabled, ps.show_details,
                   u.name AS owner_name, u.avatar AS owner_avatar
            FROM public_shares ps
            INNER JOIN users u ON u.id = ps.user_id
            WHERE ps.token = :token
              AND ps.is_enabled = 1
            LIMIT 1
        ");
        $stmt->execute(['token' => $cleanToken]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return [
            'id'           => (int)$row['id'],
            'user_id'      => (int)$row['user_id'],
            'token'        => (string)$row['token'],
            'is_enabled'   => true,
            'show_details' => (int)$row['show_details'] === 1,
            'owner_name'   => (string)$row['owner_name'],
            'owner_avatar' => $row['owner_avatar'] ?? null,
        ];
    }

    /**
     * Lấy danh sách người được chia sẻ qua email của người dùng (ép cứng chế độ chỉ xem).
     */
    public function getCollaborators(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT id, user_id, shared_email, 'view' AS role, access_token, created_at
            FROM shares
            WHERE user_id = :user_id
            ORDER BY id DESC
        ");
        $stmt->execute(['user_id' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['role'] = 'view';
        }
        unset($row);
        return $rows;
    }

    /**
     * Tìm bản ghi chia sẻ cộng tác viên theo ID và chủ sở hữu (chống IDOR, ép cứng chế độ chỉ xem).
     */
    public function findCollaboratorById(int $id, int $userId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT id, user_id, shared_email, 'view' AS role, access_token, created_at
            FROM shares
            WHERE id = :id AND user_id = :user_id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['role'] = 'view';
        return $row;
    }

    /**
     * Tra cứu cộng tác viên theo access_token riêng (`sc_...`) ở chế độ chỉ xem (read-only).
     */
    public function findCollaboratorByToken(string $token): ?array
    {
        $cleanToken = trim($token);
        if ($cleanToken === '' || !preg_match('/^sc_[a-f0-9]{32}$/', $cleanToken)) {
            return null;
        }

        $stmt = $this->db->prepare("
            SELECT s.id, s.user_id AS owner_id, s.shared_email, s.role, s.access_token,
                   u.name AS owner_name, u.avatar AS owner_avatar
            FROM shares s
            INNER JOIN users u ON u.id = s.user_id
            WHERE s.access_token = :token
            LIMIT 1
        ");
        $stmt->execute(['token' => $cleanToken]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        return [
            'id'           => (int)$row['id'],
            'owner_id'     => (int)$row['owner_id'],
            'shared_email' => (string)$row['shared_email'],
            'role'         => 'view',
            'access_token' => (string)$row['access_token'],
            'owner_name'   => (string)$row['owner_name'],
            'owner_avatar' => $row['owner_avatar'] ?? null,
        ];
    }

    /**
     * Thêm mới hoặc cập nhật chia sẻ theo email (luôn ép cứng chế độ chỉ xem 'view').
     */
    public function addOrUpdateCollaborator(int $userId, string $email, string $role = 'view'): array
    {
        $cleanEmail = strtolower(trim($email));
        $cleanRole = 'view';

        $check = $this->db->prepare("
            SELECT id, access_token FROM shares
            WHERE user_id = :user_id AND LOWER(shared_email) = :email
            LIMIT 1
        ");
        $check->execute(['user_id' => $userId, 'email' => $cleanEmail]);
        $existing = $check->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $token = !empty($existing['access_token']) ? (string)$existing['access_token'] : self::generateCollaboratorToken();
            $upd = $this->db->prepare("
                UPDATE shares SET role = :role, access_token = :token
                WHERE id = :id AND user_id = :user_id
            ");
            $upd->execute([
                'role'    => $cleanRole,
                'token'   => $token,
                'id'      => (int)$existing['id'],
                'user_id' => $userId,
            ]);
            return [
                'action' => 'updated',
                'record' => $this->findCollaboratorById((int)$existing['id'], $userId),
            ];
        }

        $token = self::generateCollaboratorToken();
        $ins = $this->db->prepare("
            INSERT INTO shares (user_id, shared_email, role, access_token, created_at)
            VALUES (:user_id, :shared_email, :role, :access_token, NOW())
        ");
        $ins->execute([
            'user_id'      => $userId,
            'shared_email' => $cleanEmail,
            'role'         => $cleanRole,
            'access_token' => $token,
        ]);
        $newId = (int)$this->db->lastInsertId();

        return [
            'action' => 'created',
            'record' => $this->findCollaboratorById($newId, $userId),
        ];
    }

    /**
     * Thu hồi quyền chia sẻ cộng tác viên (chống IDOR).
     */
    public function revokeCollaborator(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare("
            DELETE FROM shares
            WHERE id = :id AND user_id = :user_id
        ");
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Tìm đường dẫn chia sẻ phạm vi theo ID và chủ sở hữu (chống IDOR).
     */
    public function findScopedLinkById(int $id, int $userId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT sl.*,
                   e.title AS event_title,
                   e.start_time AS event_start_time,
                   e.end_time AS event_end_time,
                   e.deleted_at AS event_deleted_at
            FROM share_links sl
            LEFT JOIN events e ON e.id = sl.event_id AND e.user_id = sl.user_id
            WHERE sl.id = :id AND sl.user_id = :user_id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Lấy hoặc tạo mới liên kết chia sẻ cho 1 sự kiện hoặc 1 ngày cụ thể.
     */
    public function getOrCreateScopedLink(int $userId, string $type, ?int $eventId = null, ?string $shareDate = null): array
    {
        $cleanType = $type === 'day' ? 'day' : 'event';

        if ($cleanType === 'event') {
            $stmt = $this->db->prepare("
                SELECT id FROM share_links
                WHERE user_id = :user_id AND share_type = 'event' AND event_id = :event_id AND is_active = 1
                ORDER BY id DESC
                LIMIT 1
            ");
            $stmt->execute(['user_id' => $userId, 'event_id' => (int)$eventId]);
        } else {
            $stmt = $this->db->prepare("
                SELECT id FROM share_links
                WHERE user_id = :user_id AND share_type = 'day' AND share_date = :share_date AND is_active = 1
                ORDER BY id DESC
                LIMIT 1
            ");
            $stmt->execute(['user_id' => $userId, 'share_date' => $shareDate]);
        }

        $existingId = $stmt->fetchColumn();
        if ($existingId) {
            return $this->findScopedLinkById((int)$existingId, $userId) ?? [];
        }

        $token = self::generateScopedToken($cleanType);
        $ins = $this->db->prepare("
            INSERT INTO share_links (user_id, share_type, event_id, share_date, token, is_active, created_at, updated_at)
            VALUES (:user_id, :share_type, :event_id, :share_date, :token, 1, NOW(), NOW())
        ");
        $ins->execute([
            'user_id'    => $userId,
            'share_type' => $cleanType,
            'event_id'   => $cleanType === 'event' ? (int)$eventId : null,
            'share_date' => $cleanType === 'day' ? $shareDate : null,
            'token'      => $token,
        ]);

        return $this->findScopedLinkById((int)$this->db->lastInsertId(), $userId) ?? [];
    }

    /**
     * Danh sách tất cả link chia sẻ sự kiện / theo ngày của người dùng.
     */
    public function getScopedLinksForUser(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT sl.*,
                   e.title AS event_title,
                   e.start_time AS event_start_time,
                   e.end_time AS event_end_time,
                   e.location AS event_location,
                   e.deleted_at AS event_deleted_at
            FROM share_links sl
            LEFT JOIN events e ON e.id = sl.event_id AND e.user_id = sl.user_id
            WHERE sl.user_id = :user_id
            ORDER BY sl.is_active DESC, sl.id DESC
        ");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Tra cứu liên kết chia sẻ phạm vi đang hoạt động qua token công khai.
     */
    public function findActiveScopedLinkByToken(string $token): ?array
    {
        $cleanToken = trim($token);
        if ($cleanToken === '' || !preg_match('/^(se|sd)_[a-f0-9]{32}$/', $cleanToken)) {
            return null;
        }

        $stmt = $this->db->prepare("
            SELECT sl.id, sl.user_id, sl.share_type, sl.event_id, sl.share_date, sl.token, sl.is_active,
                   sl.created_at, u.name AS owner_name, u.avatar AS owner_avatar
            FROM share_links sl
            INNER JOIN users u ON u.id = sl.user_id
            WHERE sl.token = :token
              AND sl.is_active = 1
            LIMIT 1
        ");
        $stmt->execute(['token' => $cleanToken]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Thu hồi liên kết chia sẻ (người nhận không thể xem tiếp ngay lập tức).
     */
    public function revokeScopedLink(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare("
            UPDATE share_links
            SET is_active = 0,
                revoked_at = NOW(),
                updated_at = NOW()
            WHERE id = :id AND user_id = :user_id
        ");
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Tạo lại đường dẫn mới (token mới, vô hiệu hóa token cũ và kích hoạt lại link).
     */
    public function regenerateScopedToken(int $id, int $userId): ?array
    {
        $existing = $this->findScopedLinkById($id, $userId);
        if (!$existing) {
            return null;
        }

        $newToken = self::generateScopedToken((string)$existing['share_type']);
        $stmt = $this->db->prepare("
            UPDATE share_links
            SET token = :token,
                is_active = 1,
                revoked_at = NULL,
                updated_at = NOW()
            WHERE id = :id AND user_id = :user_id
        ");
        $stmt->execute([
            'token'   => $newToken,
            'id'      => $id,
            'user_id' => $userId,
        ]);

        return $this->findScopedLinkById($id, $userId);
    }

    /**
     * Xóa bản ghi lịch sử link chia sẻ khỏi danh sách quản lý.
     */
    public function deleteScopedLink(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare("
            DELETE FROM share_links
            WHERE id = :id AND user_id = :user_id
        ");
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Xóa toàn bộ đường dẫn chia sẻ sự kiện / theo ngày thuộc sở hữu của một user.
     */
    public function deleteAllScopedLinksForUser(int $userId): int
    {
        $stmt = $this->db->prepare("
            DELETE FROM share_links
            WHERE user_id = :user_id
        ");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->rowCount();
    }
}
