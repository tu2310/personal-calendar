<?php
require_once __DIR__ . '/../Core/Auth.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/Category.php';

class AdminController
{
    private PDO $db;
    private User $userModel;
    private Category $categoryModel;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->userModel = new User();
        $this->categoryModel = new Category();
    }

    public function usersData(): array
    {
        Auth::requireAdmin();

        $search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $role = is_string($_GET['role'] ?? null) ? trim($_GET['role']) : 'all';
        $status = is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'all';

        if (!in_array($role, ['all', 'admin', 'user'], true)) {
            $role = 'all';
        }
        if (!in_array($status, ['all', 'active', 'banned'], true)) {
            $status = 'all';
        }

        return [
            'users'            => $this->userModel->allForAdmin($search, $role, $status),
            'stats'            => $this->userModel->getAdminStats(),
            'filters'          => ['q' => $search, 'role' => $role, 'status' => $status],
            'current_admin_id' => Auth::id(),
            'csrf_token'       => Auth::csrfToken(),
        ];
    }

    public function overviewData(): array
    {
        Auth::requireAdmin();

        $userStats = $this->userModel->getAdminStats();

        $eventRow = $this->db->query("
            SELECT
                COUNT(*) AS total_events,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_events,
                SUM(CASE WHEN status = 'pending' AND end_time < NOW() THEN 1 ELSE 0 END) AS overdue_events
            FROM events
            WHERE deleted_at IS NULL
        ")->fetch();

        $taskRow = $this->db->query("
            SELECT
                COUNT(*) AS total_tasks,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_tasks,
                SUM(CASE WHEN status <> 'completed' AND due_date IS NOT NULL AND due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue_tasks
            FROM tasks
            WHERE deleted_at IS NULL
        ")->fetch();

        // Xu hướng 7 ngày gần nhất (lịch + công việc tạo mới theo ngày)
        $trend = [];
        $eventTrendStmt = $this->db->prepare("
            SELECT COUNT(*) FROM events WHERE deleted_at IS NULL AND DATE(created_at) = :d
        ");
        $taskTrendStmt = $this->db->prepare("
            SELECT COUNT(*) FROM tasks WHERE deleted_at IS NULL AND DATE(created_at) = :d
        ");
        $dayMap = ['Mon' => 'T2', 'Tue' => 'T3', 'Wed' => 'T4', 'Thu' => 'T5', 'Fri' => 'T6', 'Sat' => 'T7', 'Sun' => 'CN'];

        for ($i = 6; $i >= 0; $i--) {
            $ts = strtotime("-{$i} days");
            $dateStr = date('Y-m-d', $ts);
            $eventTrendStmt->execute(['d' => $dateStr]);
            $taskTrendStmt->execute(['d' => $dateStr]);
            $evCount = (int)$eventTrendStmt->fetchColumn();
            $tkCount = (int)$taskTrendStmt->fetchColumn();
            $trend[] = [
                'date'  => date('d/m', $ts),
                'label' => $dayMap[date('D', $ts)] ?? date('D', $ts),
                'count' => $evCount + $tkCount,
                'events' => $evCount,
                'tasks'  => $tkCount,
            ];
        }

        $topUsers = $this->db->query("
            SELECT
                u.id,
                u.name,
                u.email,
                u.role,
                u.status,
                (SELECT COUNT(*) FROM events e WHERE e.user_id = u.id AND e.deleted_at IS NULL) AS events_count,
                (SELECT COUNT(*) FROM tasks t WHERE t.user_id = u.id AND t.deleted_at IS NULL) AS tasks_count
            FROM users u
            ORDER BY (
                (SELECT COUNT(*) FROM events e WHERE e.user_id = u.id AND e.deleted_at IS NULL) +
                (SELECT COUNT(*) FROM tasks t WHERE t.user_id = u.id AND t.deleted_at IS NULL)
            ) DESC, u.id ASC
            LIMIT 5
        ")->fetchAll();

        $totalEvents = (int)($eventRow['total_events'] ?? 0);
        $totalTasks = (int)($taskRow['total_tasks'] ?? 0);
        $completedTotal = (int)($eventRow['completed_events'] ?? 0) + (int)($taskRow['completed_tasks'] ?? 0);
        $grandTotal = $totalEvents + $totalTasks;
        $completionRate = $grandTotal > 0 ? round(($completedTotal / $grandTotal) * 100, 1) : 0;

        return [
            'user_stats'      => $userStats,
            'total_events'    => $totalEvents,
            'total_tasks'     => $totalTasks,
            'total_items'     => $grandTotal,
            'completed_items' => $completedTotal,
            'completion_rate' => $completionRate,
            'overdue_items'   => (int)($eventRow['overdue_events'] ?? 0) + (int)($taskRow['overdue_tasks'] ?? 0),
            'trend'           => $trend,
            'top_users'       => $topUsers,
        ];
    }

    public function categoriesData(): array
    {
        Auth::requireAdmin();

        return [
            'categories' => $this->categoryModel->getSystemCategories(),
            'csrf_token' => Auth::csrfToken(),
        ];
    }

    public function apiUserToggleRole(): void
    {
        [$input, $adminId] = $this->prepareAdminApiRequest();

        $targetId = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        if ($targetId <= 0) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'ID tài khoản không hợp lệ.']);
        }
        if ($targetId === $adminId) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'Không thể tự thay đổi quyền của tài khoản đang đăng nhập.']);
        }

        $target = $this->userModel->findById($targetId);
        if (!$target) {
            $this->jsonResponse(404, ['success' => false, 'message' => 'Tài khoản không tồn tại.']);
        }

        $newRole = ($target['role'] ?? 'user') === 'admin' ? 'user' : 'admin';
        if ($target['role'] === 'admin' && ($target['status'] ?? 'active') === 'active' && $this->userModel->countActiveAdmins() <= 1) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'Hệ thống phải có ít nhất 1 Quản trị viên đang hoạt động.']);
        }

        if (!$this->userModel->updateRole($targetId, $newRole)) {
            $this->jsonResponse(500, ['success' => false, 'message' => 'Không thể cập nhật vai trò người dùng.']);
        }

        $label = $newRole === 'admin' ? 'Admin' : 'User';
        $this->jsonResponse(200, [
            'success' => true,
            'role'    => $newRole,
            'message' => "Đã cập nhật vai trò của {$target['name']} thành {$label}."
        ]);
    }

    public function apiUserToggleStatus(): void
    {
        [$input, $adminId] = $this->prepareAdminApiRequest();

        $targetId = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        if ($targetId <= 0) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'ID tài khoản không hợp lệ.']);
        }
        if ($targetId === $adminId) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'Không thể tự khóa tài khoản đang đăng nhập.']);
        }

        $target = $this->userModel->findById($targetId);
        if (!$target) {
            $this->jsonResponse(404, ['success' => false, 'message' => 'Tài khoản không tồn tại.']);
        }

        $newStatus = ($target['status'] ?? 'active') === 'active' ? 'banned' : 'active';
        if ($newStatus === 'banned' && ($target['role'] ?? 'user') === 'admin' && $this->userModel->countActiveAdmins() <= 1) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'Không thể khóa Quản trị viên duy nhất của hệ thống.']);
        }

        if (!$this->userModel->updateStatus($targetId, $newStatus)) {
            $this->jsonResponse(500, ['success' => false, 'message' => 'Không thể cập nhật trạng thái tài khoản.']);
        }

        $msg = $newStatus === 'banned'
            ? "Đã khóa tài khoản {$target['name']}."
            : "Đã mở khóa tài khoản {$target['name']}.";

        $this->jsonResponse(200, [
            'success' => true,
            'status'  => $newStatus,
            'message' => $msg
        ]);
    }

    public function apiUserResetPassword(): void
    {
        [$input] = $this->prepareAdminApiRequest();

        $targetId = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        $newPassword = is_string($input['new_password'] ?? null) ? $input['new_password'] : '';

        if ($targetId <= 0) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'ID tài khoản không hợp lệ.']);
        }
        if (strlen($newPassword) < 6 || strlen($newPassword) > 128) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'Mật khẩu mới phải từ 6 đến 128 ký tự.']);
        }

        $target = $this->userModel->findById($targetId);
        if (!$target) {
            $this->jsonResponse(404, ['success' => false, 'message' => 'Tài khoản không tồn tại.']);
        }

        if (!$this->userModel->updatePassword($targetId, $newPassword)) {
            $this->jsonResponse(500, ['success' => false, 'message' => 'Không thể đặt lại mật khẩu.']);
        }

        $this->jsonResponse(200, [
            'success' => true,
            'message' => "Đã đặt lại mật khẩu mới cho {$target['name']}."
        ]);
    }

    public function apiUserDelete(): void
    {
        [$input, $adminId] = $this->prepareAdminApiRequest();

        $targetId = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        if ($targetId <= 0) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'ID tài khoản không hợp lệ.']);
        }
        if ($targetId === $adminId) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'Không thể tự xóa tài khoản đang đăng nhập.']);
        }

        $target = $this->userModel->findById($targetId);
        if (!$target) {
            $this->jsonResponse(404, ['success' => false, 'message' => 'Tài khoản không tồn tại.']);
        }

        if (($target['role'] ?? 'user') === 'admin' && ($target['status'] ?? 'active') === 'active' && $this->userModel->countActiveAdmins() <= 1) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'Không thể xóa Quản trị viên duy nhất của hệ thống.']);
        }

        if (!$this->userModel->deleteById($targetId)) {
            $this->jsonResponse(500, ['success' => false, 'message' => 'Không thể xóa tài khoản.']);
        }

        $this->jsonResponse(200, [
            'success' => true,
            'message' => "Đã xóa tài khoản {$target['name']}."
        ]);
    }

    public function apiSystemCategorySave(): void
    {
        [$input] = $this->prepareAdminApiRequest();

        $id = is_scalar($input['id'] ?? null) && (int)$input['id'] > 0 ? (int)$input['id'] : null;
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $color = is_string($input['color'] ?? null) && trim($input['color']) !== '' ? trim($input['color']) : '#c2410c';
        $icon = is_string($input['icon'] ?? null) && trim($input['icon']) !== '' ? trim($input['icon']) : 'fa-folder';

        if ($name === '' || mb_strlen($name, 'UTF-8') > 80) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'Tên danh mục phải từ 1 đến 80 ký tự.']);
        }
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'Mã màu danh mục không hợp lệ (#RRGGBB).']);
        }
        if ($this->categoryModel->systemNameExists($name, $id)) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'Tên danh mục hệ thống này đã tồn tại.']);
        }

        if ($id) {
            $existing = $this->categoryModel->findById($id);
            if (!$existing || $existing['user_id'] !== null) {
                $this->jsonResponse(404, ['success' => false, 'message' => 'Danh mục hệ thống không tồn tại.']);
            }
            $ok = $this->categoryModel->updateSystem($id, $name, $color, $icon);
            $this->jsonResponse($ok ? 200 : 500, [
                'success' => $ok,
                'message' => $ok ? 'Cập nhật danh mục hệ thống thành công!' : 'Không thể cập nhật danh mục.'
            ]);
        }

        $newId = $this->categoryModel->createSystem($name, $color, $icon);
        $this->jsonResponse($newId > 0 ? 200 : 500, [
            'success' => $newId > 0,
            'id'      => $newId,
            'message' => $newId > 0 ? 'Thêm danh mục hệ thống thành công!' : 'Không thể thêm danh mục.'
        ]);
    }

    public function apiSystemCategoryDelete(): void
    {
        [$input] = $this->prepareAdminApiRequest();

        $id = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            $this->jsonResponse(422, ['success' => false, 'message' => 'ID danh mục không hợp lệ.']);
        }

        $existing = $this->categoryModel->findById($id);
        if (!$existing || $existing['user_id'] !== null) {
            $this->jsonResponse(404, ['success' => false, 'message' => 'Danh mục hệ thống không tồn tại.']);
        }

        $ok = $this->categoryModel->deleteSystem($id);
        $this->jsonResponse($ok ? 200 : 500, [
            'success' => $ok,
            'message' => $ok ? 'Đã xóa danh mục hệ thống.' : 'Không thể xóa danh mục hệ thống.'
        ]);
    }

    private function prepareAdminApiRequest(): array
    {
        Auth::requireAdmin(true);
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->jsonResponse(405, ['success' => false, 'message' => 'Phương thức không được hỗ trợ.']);
        }

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            $decoded = json_decode($raw, true);
            $input = is_array($decoded) ? $decoded : [];
        } else {
            $input = $_POST;
        }

        $csrf = is_string($input['csrf_token'] ?? null)
            ? $input['csrf_token']
            : (is_string($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '');

        if (!Auth::verifyCsrf($csrf)) {
            $this->jsonResponse(403, ['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.']);
        }

        return [$input, (int)Auth::id()];
    }

    private function jsonResponse(int $status, array $payload): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
