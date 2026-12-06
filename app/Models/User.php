<?php
require_once __DIR__ . '/../Core/Database.php';

class User
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
        $stmt->execute(['email' => trim($email)]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT id, name, email, avatar, role, status, created_at FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public function findWithPassword(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT id, name, email, password, avatar, role, status, created_at FROM users WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public function updatePassword(int $id, string $newPassword): bool
    {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = $this->db->prepare("UPDATE users SET password = :password WHERE id = :id");
        return $stmt->execute(['password' => $hash, 'id' => $id]);
    }

    public function emailExists(string $email): bool
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE email = :email");
        $stmt->execute(['email' => trim($email)]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function create(string $name, string $email, string $password, ?string $avatar = null, string $role = 'user'): int
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $safeRole = $role === 'admin' ? 'admin' : 'user';
        $stmt = $this->db->prepare("
            INSERT INTO users (name, email, password, avatar, role, status, created_at)
            VALUES (:name, :email, :password, :avatar, :role, 'active', NOW())
        ");
        $stmt->execute([
            'name'     => trim($name),
            'email'    => trim(strtolower($email)),
            'password' => $hash,
            'avatar'   => $avatar,
            'role'     => $safeRole
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function allForAdmin(string $search = '', string $role = 'all', string $status = 'all'): array
    {
        $where = ['1=1'];
        $params = [];

        $search = trim($search);
        if ($search !== '') {
            $where[] = '(u.name LIKE :search_name OR u.email LIKE :search_email)';
            $like = '%' . $search . '%';
            $params['search_name'] = $like;
            $params['search_email'] = $like;
        }

        if (in_array($role, ['user', 'admin'], true)) {
            $where[] = 'u.role = :role';
            $params['role'] = $role;
        }

        if (in_array($status, ['active', 'banned'], true)) {
            $where[] = 'u.status = :status';
            $params['status'] = $status;
        }

        $sql = "
            SELECT
                u.id,
                u.name,
                u.email,
                u.avatar,
                u.role,
                u.status,
                u.created_at,
                (SELECT COUNT(*) FROM events e WHERE e.user_id = u.id AND e.deleted_at IS NULL) AS events_count,
                (SELECT COUNT(*) FROM tasks t WHERE t.user_id = u.id AND t.deleted_at IS NULL) AS tasks_count
            FROM users u
            WHERE " . implode(' AND ', $where) . "
            ORDER BY (u.role = 'admin') DESC, u.id ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getAdminStats(): array
    {
        $row = $this->db->query("
            SELECT
                COUNT(*) AS total_users,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_users,
                SUM(CASE WHEN status = 'banned' THEN 1 ELSE 0 END) AS banned_users,
                SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS admin_users,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS new_users_7d
            FROM users
        ")->fetch();

        return [
            'total_users'  => (int)($row['total_users'] ?? 0),
            'active_users' => (int)($row['active_users'] ?? 0),
            'banned_users' => (int)($row['banned_users'] ?? 0),
            'admin_users'  => (int)($row['admin_users'] ?? 0),
            'new_users_7d' => (int)($row['new_users_7d'] ?? 0),
        ];
    }

    public function countActiveAdmins(): int
    {
        return (int)$this->db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
    }

    public function updateRole(int $id, string $role): bool
    {
        if (!in_array($role, ['user', 'admin'], true)) {
            return false;
        }
        $stmt = $this->db->prepare("UPDATE users SET role = :role WHERE id = :id");
        return $stmt->execute(['role' => $role, 'id' => $id]);
    }

    public function updateStatus(int $id, string $status): bool
    {
        if (!in_array($status, ['active', 'banned'], true)) {
            return false;
        }
        $stmt = $this->db->prepare("UPDATE users SET status = :status WHERE id = :id");
        return $stmt->execute(['status' => $status, 'id' => $id]);
    }

    public function deleteById(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM users WHERE id = :id");
        return $stmt->execute(['id' => $id]);
    }
}
