<?php
require_once __DIR__ . '/../Core/Auth.php';
require_once __DIR__ . '/../Models/PomodoroSession.php';

/**
 * Điều khiển trang đồng hồ Pomodoro và các API lưu/đọc/xóa lịch sử phiên tập trung.
 */
class PomodoroController
{
    private PomodoroSession $pomoModel;

    public function __construct()
    {
        $this->pomoModel = new PomodoroSession();
    }

    /**
     * Chuẩn bị dữ liệu ban đầu cho trang Pomodoro.
     */
    public function index(): array
    {
        Auth::requireLogin();
        $userId = Auth::id();
        $summary = $this->pomoModel->getTodaySummary($userId);
        $allTime = $this->pomoModel->getAllTimeSummary($userId);
        $sessions = $this->pomoModel->getRecentSessions($userId, 15);

        return [
            'csrf_token' => Auth::csrfToken(),
            'summary'    => $summary,
            'allTime'    => $allTime,
            'pomoCycles' => $summary['cycles'],
            'sessions'   => $sessions,
        ];
    }

    private function readInput(): array
    {
        if (!empty($_POST) && is_array($_POST)) {
            return $_POST;
        }
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function extractCsrf(array $input): string
    {
        $bodyToken = $input['csrf_token'] ?? null;
        if (is_string($bodyToken) && $bodyToken !== '') {
            return $bodyToken;
        }
        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        return is_string($headerToken) ? $headerToken : '';
    }

    /**
     * API lưu phiên Pomodoro vừa hoàn thành vào MySQL.
     */
    public function save(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $input = $this->readInput();
        if (!Auth::verifyCsrf($this->extractCsrf($input))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ hoặc đã hết hạn.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $rawDuration = $input['duration_minutes'] ?? $input['duration'] ?? 25;
        $durationMinutes = is_scalar($rawDuration) ? (int)$rawDuration : 0;
        if ($durationMinutes < 1 || $durationMinutes > 180) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Thời lượng phiên phải nằm trong khoảng 1 đến 180 phút.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $rawMode = is_string($input['mode'] ?? null) ? $input['mode'] : 'focus';
        $mode = PomodoroSession::normalizeMode($rawMode);
        if ($mode === null) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Chế độ Pomodoro không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $newId = $this->pomoModel->create($userId, $durationMinutes, $mode);
        $session = $this->pomoModel->findById($newId, $userId);
        $summary = $this->pomoModel->getTodaySummary($userId);
        $allTime = $this->pomoModel->getAllTimeSummary($userId);

        $modeTextMap = [
            'focus'       => 'tập trung',
            'short_break' => 'nghỉ ngắn',
            'long_break'  => 'nghỉ dài',
        ];
        $modeLabel = $modeTextMap[$mode] ?? 'tập trung';

        echo json_encode([
            'success'  => true,
            'message'  => "Đã lưu phiên {$modeLabel} ({$durationMinutes} phút) vào MySQL!",
            'session'  => $this->formatSessionForJson($session),
            'summary'  => $summary,
            'all_time' => $allTime,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API lấy danh sách lịch sử và thống kê Pomodoro của người dùng.
     */
    public function apiList(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');

        $userId = Auth::id();
        $limit = is_scalar($_GET['limit'] ?? null) ? (int)$_GET['limit'] : 15;
        $summary = $this->pomoModel->getTodaySummary($userId);
        $allTime = $this->pomoModel->getAllTimeSummary($userId);
        $sessions = $this->pomoModel->getRecentSessions($userId, $limit);

        $formatted = array_map(fn($s) => $this->formatSessionForJson($s), $sessions);

        echo json_encode([
            'success'  => true,
            'summary'  => $summary,
            'all_time' => $allTime,
            'sessions' => $formatted,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API xóa một bản ghi lịch sử Pomodoro thuộc về người dùng.
     */
    public function delete(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Phương thức không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $input = $this->readInput();
        if (!Auth::verifyCsrf($this->extractCsrf($input))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $id = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'ID phiên không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $existing = $this->pomoModel->findById($id, $userId);
        if (!$existing) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy phiên Pomodoro hoặc bạn không có quyền xóa.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $ok = $this->pomoModel->delete($id, $userId);
        if (!$ok) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể xóa phiên Pomodoro.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $summary = $this->pomoModel->getTodaySummary($userId);
        $allTime = $this->pomoModel->getAllTimeSummary($userId);

        echo json_encode([
            'success'  => true,
            'message'  => 'Đã xóa bản ghi phiên Pomodoro.',
            'summary'  => $summary,
            'all_time' => $allTime,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function formatSessionForJson(?array $row): ?array
    {
        if (!$row) {
            return null;
        }
        $ts = strtotime((string)$row['completed_at']);
        $isToday = $ts && date('Y-m-d', $ts) === date('Y-m-d');
        $timeFormatted = $ts
            ? (date('H:i', $ts) . ($isToday ? ' · Hôm nay' : ' · ' . date('d/m/Y', $ts)))
            : (string)$row['completed_at'];

        $mode = PomodoroSession::normalizeMode((string)$row['mode']) ?? 'focus';
        $modeLabelMap = [
            'focus'       => 'Tập trung',
            'short_break' => 'Nghỉ ngắn',
            'long_break'  => 'Nghỉ dài',
        ];

        return [
            'id'               => (int)$row['id'],
            'duration_minutes' => (int)$row['duration_minutes'],
            'mode'             => $mode,
            'mode_label'       => $modeLabelMap[$mode] ?? 'Tập trung',
            'completed_at'     => (string)$row['completed_at'],
            'time_formatted'   => $timeFormatted,
        ];
    }
}
