<?php
require_once __DIR__ . '/../Core/Auth.php';
require_once __DIR__ . '/../Core/Database.php';
require_once __DIR__ . '/../Models/Event.php';
require_once __DIR__ . '/../Models/Category.php';
require_once __DIR__ . '/../Models/Task.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/Notification.php';

class EventController
{
    private Event $eventModel;
    private Category $categoryModel;
    private Task $taskModel;
    private User $userModel;
    private Notification $notifModel;

    public function __construct()
    {
        $this->eventModel = new Event();
        $this->categoryModel = new Category();
        $this->taskModel = new Task();
        $this->userModel = new User();
        $this->notifModel = new Notification();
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

    private function parseStrictDateTime(string $raw): ?DateTimeImmutable
    {
        $normalized = trim($raw);
        if ($normalized === '') {
            return null;
        }
        $normalized = str_replace('T', ' ', $normalized);

        $formats = [
            '!Y-m-d H:i:s' => 'Y-m-d H:i:s',
            '!Y-m-d H:i'   => 'Y-m-d H:i',
            '!Y-m-d'       => 'Y-m-d',
        ];

        foreach ($formats as $parseFormat => $checkFormat) {
            $dt = DateTimeImmutable::createFromFormat($parseFormat, $normalized);
            $errors = DateTimeImmutable::getLastErrors();
            $hasErrors = is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0);
            if ($dt instanceof DateTimeImmutable && !$hasErrors && $dt->format($checkFormat) === $normalized && (int)$dt->format('Y') >= 1000) {
                return $dt;
            }
        }

        return null;
    }

    private function isValidStrictDate(string $raw): bool
    {
        $trimmed = trim($raw);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return false;
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
        $errors = DateTimeImmutable::getLastErrors();
        $hasErrors = is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0);
        return $dt instanceof DateTimeImmutable && !$hasErrors && $dt->format('Y-m-d') === $trimmed && (int)$dt->format('Y') >= 1000;
    }

    private function extractIdempotencyKey(array $input): ?string
    {
        $raw = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null;
        if (!is_string($raw) || trim($raw) === '') {
            $raw = $input['idempotency_key'] ?? null;
        }
        if (!is_string($raw)) {
            return null;
        }
        $key = trim($raw);
        if (!preg_match('/^[A-Za-z0-9_-]{8,128}$/', $key)) {
            return null;
        }
        return $key;
    }

    private function idempotencyCachePath(int $userId, string $idempKey): string
    {
        $dir = rtrim(sys_get_temp_dir(), '/\\') . '/lich_ca_nhan_idemp';
        return $dir . '/' . hash('sha256', $userId . '|' . $idempKey) . '.json';
    }

    private function readIdempotencyCache(int $userId, string $idempKey, int $ttlSeconds = 60): ?array
    {
        $path = $this->idempotencyCachePath($userId, $idempKey);
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $mtime = @filemtime($path);
        if ($mtime === false || (time() - $mtime) > $ttlSeconds) {
            @unlink($path);
            return null;
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['created_at'], $decoded['response']) || !is_array($decoded['response'])) {
            @unlink($path);
            return null;
        }
        if ((time() - (int)$decoded['created_at']) > $ttlSeconds) {
            @unlink($path);
            return null;
        }
        return $decoded['response'];
    }

    private function writeIdempotencyCache(int $userId, string $idempKey, array $response): void
    {
        $path = $this->idempotencyCachePath($userId, $idempKey);
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return;
        }
        $payload = json_encode([
            'created_at' => time(),
            'response'   => $response,
        ], JSON_UNESCAPED_UNICODE);
        if (!is_string($payload)) {
            return;
        }
        $tmpPath = $path . '.' . getmypid() . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmpPath, $payload, LOCK_EX) !== false) {
            if (!@rename($tmpPath, $path)) {
                @file_put_contents($path, $payload, LOCK_EX);
                @unlink($tmpPath);
            }
        }
    }

    public function index(): array
    {
        Auth::requireLogin();
        $userId = Auth::id();
        $categories = $this->categoryModel->getAll($userId);
        return [
            'categories' => $categories,
            'csrf_token' => Auth::csrfToken()
        ];
    }

    public function tasksData(): array
    {
        Auth::requireLogin();
        $userId = Auth::id();

        $filters = [
            'search'      => is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '',
            'status'      => is_string($_GET['status'] ?? null) ? trim($_GET['status']) : 'all',
            'priority'    => is_string($_GET['priority'] ?? null) ? trim($_GET['priority']) : 'all',
            'category_id' => is_scalar($_GET['category_id'] ?? null) ? (string)$_GET['category_id'] : '',
            'sort'        => is_string($_GET['sort'] ?? null) ? trim($_GET['sort']) : 'created_desc'
        ];

        $tasks = $this->taskModel->allForUser($userId, $filters);
        $categories = $this->categoryModel->getAll($userId);
        $stats = $this->taskModel->getStats($userId);

        return [
            'tasks'      => $tasks,
            'categories' => $categories,
            'stats'      => $stats,
            'filters'    => $filters,
            'csrf_token' => Auth::csrfToken()
        ];
    }

    public function categoriesData(): array
    {
        Auth::requireLogin();
        $userId = Auth::id();
        $categories = $this->categoryModel->getAll($userId);
        return [
            'categories' => $categories,
            'csrf_token' => Auth::csrfToken()
        ];
    }

    public function statisticsData(): array
    {
        Auth::requireLogin();
        require_once __DIR__ . '/../Models/Habit.php';
        $userId = Auth::id();
        $stats = $this->eventModel->getStats($userId);
        $weekly = $this->eventModel->getWeeklyStats($userId);
        $allEvents = $this->eventModel->allForUser($userId);
        $taskStats = $this->taskModel->getStats($userId);

        $habitModel = new Habit();
        $habits = $habitModel->allForUser($userId, 7);
        $habitSummary = $habitModel->getSummary($habits);
        $habitWeekly = $habitModel->getWeeklySeries($userId, 7);

        return [
            'stats'        => $stats,
            'weekly'       => $weekly,
            'taskStats'    => $taskStats,
            'total'        => count($allEvents),
            'habits'       => $habits,
            'habitSummary' => $habitSummary,
            'habitWeekly'  => $habitWeekly,
            'csrf_token'   => Auth::csrfToken()
        ];
    }

    public function settingsData(): array
    {
        Auth::requireLogin();
        $user = Auth::user();
        return [
            'user'       => $user,
            'csrf_token' => Auth::csrfToken()
        ];
    }

    /**
     * Chuẩn hóa mảng sự kiện DB sang payload JSON của FullCalendar.
     */
    public static function formatCalendarPayload(array $events): array
    {
        $payload = [];
        foreach ($events as $item) {
            $color = $item['category_color'] ?: '#6658e8';
            $isMultiday = substr($item['start_time'], 0, 10) !== substr($item['end_time'], 0, 10);
            $isFullDay = substr($item['start_time'], 11, 5) === '00:00' && substr($item['end_time'], 11, 5) === '23:59';
            $isAllDay = $isMultiday || $isFullDay;

            $entry = [
                'id'              => (string)$item['id'],
                'title'           => $item['title'],
                'start'           => $isAllDay ? substr($item['start_time'], 0, 10) : date('c', strtotime($item['start_time'])),
                'end'             => $isAllDay
                    ? date('Y-m-d', strtotime(substr($item['end_time'], 0, 10) . ' +1 day'))
                    : date('c', strtotime($item['end_time'])),
                'backgroundColor' => $color,
                'borderColor'     => $color,
                'textColor'       => '#ffffff',
                'extendedProps'   => [
                    'description'       => $item['description'] ?? '',
                    'location'          => $item['location'] ?? '',
                    'priority'          => $item['priority'],
                    'status'            => $item['status'],
                    'category_id'       => $item['category_id'],
                    'category_name'     => $item['category_name'] ?? 'Chưa phân loại',
                    'category_color'    => $color,
                    'category_icon'     => $item['category_icon'] ?? 'fa-folder',
                    'reminder_at'       => $item['reminder_at'] ? date('Y-m-d\TH:i', strtotime($item['reminder_at'])) : '',
                    'reminder_minutes'  => $item['reminder_minutes'] !== null ? (int)$item['reminder_minutes'] : null,
                    'repeat_type'       => $item['repeat_type'] ?? 'none',
                    'is_recur_instance' => !empty($item['is_recur_instance']),
                    'parent_id'         => (int)($item['parent_id'] ?? $item['id']),
                    'occurrence_date'   => (string)($item['occurrence_date'] ?? substr((string)$item['start_time'], 0, 10)),
                    'is_multiday'       => $isMultiday,
                    'raw_start'         => date('Y-m-d\TH:i', strtotime($item['start_time'])),
                    'raw_end'           => date('Y-m-d\TH:i', strtotime($item['end_time'])),
                    'start_formatted'   => date('d/m/Y H:i', strtotime($item['start_time'])),
                    'end_formatted'     => date('d/m/Y H:i', strtotime($item['end_time'])),
                ]
            ];
            if ($isAllDay) {
                $entry['allDay'] = true;
            }
            $payload[] = $entry;
        }
        return $payload;
    }

    public function apiEvents(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        $userId = Auth::id();
        $rawStart = is_string($_GET['start'] ?? null) ? $_GET['start'] : date('Y-m-01 00:00:00');
        $rawEnd = is_string($_GET['end'] ?? null) ? $_GET['end'] : date('Y-m-t 23:59:59');

        $startTs = strtotime($rawStart) ?: strtotime(date('Y-m-01 00:00:00'));
        $endTs = strtotime($rawEnd) ?: strtotime(date('Y-m-t 23:59:59'));
        $start = date('Y-m-d H:i:s', $startTs);
        $end = date('Y-m-d H:i:s', $endTs);
        $categoryId = is_scalar($_GET['category_id'] ?? null) && (int)$_GET['category_id'] > 0 ? (int)$_GET['category_id'] : null;

        $events = $this->eventModel->getInRange($userId, $start, $end, $categoryId);
        echo json_encode(self::formatCalendarPayload($events), JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function apiDetail(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        $userId = Auth::id();
        $rawId = is_scalar($_GET['id'] ?? null) ? (string)$_GET['id'] : '';
        $idParts = explode('_recur_', $rawId);
        $id = (int)$idParts[0];

        if ($id <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'ID không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (isset($_GET['occurrence_date']) && !is_string($_GET['occurrence_date'])) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Ngày diễn ra không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $rawOccDate = is_string($_GET['occurrence_date'] ?? null) ? trim($_GET['occurrence_date']) : '';
        $occDate = null;
        if ($rawOccDate !== '') {
            if (!$this->isValidStrictDate($rawOccDate)) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Ngày diễn ra không hợp lệ.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $occDate = $rawOccDate;
        } elseif (isset($idParts[1]) && trim($idParts[1]) !== '') {
            if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', trim($idParts[1]), $m)) {
                $candidateOcc = "{$m[1]}-{$m[2]}-{$m[3]}";
                if (!$this->isValidStrictDate($candidateOcc)) {
                    http_response_code(422);
                    echo json_encode(['success' => false, 'message' => 'Ngày diễn ra không hợp lệ.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $occDate = $candidateOcc;
            } else {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Ngày diễn ra không hợp lệ.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        $event = $this->eventModel->findByIdWithOccurrence($id, $userId, $occDate);
        if (!$event) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Lịch trình không tồn tại hoặc bạn không có quyền truy cập.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode(['success' => true, 'data' => $event], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API Live Search lịch trình cá nhân theo từ khóa
     */
    public function apiSearch(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');

        $userId = Auth::id();
        $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';

        if ($q === '') {
            echo json_encode(['success' => true, 'query' => '', 'total' => 0, 'data' => []], JSON_UNESCAPED_UNICODE);
            exit;
        }

        require_once __DIR__ . '/../Models/Task.php';
        $taskModel = new Task();

        $eventResults = $this->eventModel->search($userId, $q, 15);
        $taskResults  = $taskModel->search($userId, $q, 15);

        $statusLabels = [
            'completed'   => 'Đã hoàn thành',
            'in_progress' => 'Đang diễn ra',
            'pending'     => 'Chưa hoàn thành',
            'cancelled'   => 'Đã hủy'
        ];
        $statusColors = [
            'completed'   => 'success',
            'in_progress' => 'info',
            'pending'     => 'warning',
            'cancelled'   => 'secondary'
        ];

        $eventFormatted = array_map(function ($ev) use ($statusLabels, $statusColors) {
            $start = strtotime($ev['start_time']);
            $end = strtotime($ev['end_time']);

            $dateFormatted = date('d/m/Y', $start);
            $timeFormatted = date('H:i', $start) . ' - ' . date('H:i', $end);

            return [
                'id'             => (int)$ev['id'],
                'type'           => 'event',
                'title'          => $ev['title'],
                'description'    => $ev['description'] ?? '',
                'location'       => $ev['location'] ?? '',
                'start_time'     => $ev['start_time'],
                'end_time'       => $ev['end_time'],
                'date_formatted' => $dateFormatted,
                'time_formatted' => $timeFormatted,
                'status'         => $ev['status'] ?? 'pending',
                'status_label'   => $statusLabels[$ev['status'] ?? ''] ?? 'Chưa hoàn thành',
                'status_color'   => $statusColors[$ev['status'] ?? ''] ?? 'warning',
                'priority'       => $ev['priority'] ?? 'medium',
                'category_id'    => $ev['category_id'],
                'category_name'  => $ev['category_name'] ?: 'Chưa phân loại',
                'category_color' => $ev['category_color'] ?: '#6658e8',
                'category_icon'  => $ev['category_icon'] ?: 'fa-folder',
                '_score'         => $ev['_score'] ?? 1
            ];
        }, $eventResults);

        $taskFormatted = array_map(function ($t) {
            $isOverdue = (!empty($t['due_date']) && $t['status'] === 'pending' && $t['due_date'] < date('Y-m-d'));
            $dateFormatted = !empty($t['due_date']) ? date('d/m/Y', strtotime($t['due_date'])) : 'Không có hạn';
            $timeFormatted = $isOverdue ? 'Quá hạn' : ($t['status'] === 'completed' ? 'Đã xong' : 'Công việc');

            return [
                'id'             => (int)$t['id'],
                'type'           => 'task',
                'title'          => $t['title'],
                'description'    => $t['description'] ?? '',
                'location'       => '',
                'start_time'     => $t['due_date'] ? $t['due_date'] . ' 00:00:00' : null,
                'end_time'       => null,
                'date_formatted' => $dateFormatted,
                'time_formatted' => $timeFormatted,
                'status'         => $t['status'] ?? 'pending',
                'status_label'   => $t['status'] === 'completed' ? 'Đã hoàn thành' : ($isOverdue ? 'Quá hạn' : 'Chưa hoàn thành'),
                'status_color'   => $t['status'] === 'completed' ? 'success' : ($isOverdue ? 'danger' : 'warning'),
                'priority'       => $t['priority'] ?? 'medium',
                'category_id'    => $t['category_id'] ?? null,
                'category_name'  => $t['category_name'] ?: 'Công việc',
                'category_color' => $t['category_color'] ?: '#6658e8',
                'category_icon'  => 'fa-list-check',
                '_score'         => $t['_score'] ?? 1
            ];
        }, $taskResults);

        // Gộp lịch trình và công việc
        $all = array_merge($eventFormatted, $taskFormatted);

        // Sắp xếp: Kết quả có điểm khớp cao nhất (khớp tiêu đề) HIỆN LÊN ĐẦU TIÊN
        usort($all, function ($a, $b) {
            if ($b['_score'] !== $a['_score']) {
                return $b['_score'] - $a['_score'];
            }
            return (int)$b['id'] - (int)$a['id'];
        });

        $formatted = array_slice($all, 0, 15);

        echo json_encode([
            'success' => true,
            'query'   => $q,
            'total'   => count($formatted),
            'data'    => $formatted
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function save(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $input = $this->readInput();
        if (!Auth::verifyCsrf($this->extractCsrf($input))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ hoặc đã hết hạn.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $res = $this->saveForUser($userId, $input);
        if (!empty($res['code']) && (int)$res['code'] !== 200) {
            http_response_code((int)$res['code']);
        }
        echo json_encode($res['data'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Logic dùng chung lưu/tạo/cập nhật sự kiện theo user_id (cho chủ lịch và cộng tác viên quyền edit).
     */
    public function saveForUser(int $userId, array $input): array
    {
        $rawIdStr = is_scalar($input['id'] ?? null) ? trim((string)$input['id']) : '';
        $idParts = explode('_recur_', $rawIdStr);
        $id = ((int)$idParts[0] > 0) ? (int)$idParts[0] : null;

        if (isset($input['occurrence_date']) && $input['occurrence_date'] !== null && !is_string($input['occurrence_date'])) {
            return ['code' => 422, 'data' => ['success' => false, 'message' => 'Ngày diễn ra không hợp lệ.']];
        }
        $rawOccInput = is_string($input['occurrence_date'] ?? null) ? trim($input['occurrence_date']) : '';
        $occurrenceDate = null;
        if ($rawOccInput !== '') {
            if (!$this->isValidStrictDate($rawOccInput)) {
                return ['code' => 422, 'data' => ['success' => false, 'message' => 'Ngày diễn ra không hợp lệ.']];
            }
            $occurrenceDate = $rawOccInput;
        } elseif (isset($idParts[1]) && trim($idParts[1]) !== '') {
            if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', trim($idParts[1]), $m)) {
                $candidateOcc = "{$m[1]}-{$m[2]}-{$m[3]}";
                if (!$this->isValidStrictDate($candidateOcc)) {
                    return ['code' => 422, 'data' => ['success' => false, 'message' => 'Ngày diễn ra không hợp lệ.']];
                }
                $occurrenceDate = $candidateOcc;
            } else {
                return ['code' => 422, 'data' => ['success' => false, 'message' => 'Ngày diễn ra không hợp lệ.']];
            }
        }

        $partialFlag = is_string($input['_partial'] ?? null) ? trim($input['_partial']) : '';
        $rawTitleCheck = is_string($input['title'] ?? null) ? trim($input['title']) : '';

        if ($partialFlag === 'status' || ($id !== null && $rawTitleCheck === '' && isset($input['status']))) {
            $existing = $id ? $this->eventModel->findById($id, $userId) : null;
            if (!$existing) {
                return ['code' => 404, 'data' => ['success' => false, 'message' => 'Không tìm thấy lịch trình hoặc không có quyền thao tác.']];
            }
            $rawStatus = is_string($input['status'] ?? null) ? trim($input['status']) : '';
            $status = $rawStatus === 'completed' ? 'completed' : 'pending';
            $ok = $this->eventModel->updateStatus($id, $userId, $status, $occurrenceDate);
            if ($ok) {
                if ($status !== 'completed') {
                    Event::resetReminder($userId, $id);
                }
                return ['code' => 200, 'data' => [
                    'success'         => true,
                    'status'          => $status,
                    'occurrence_date' => $occurrenceDate ?: substr((string)$existing['start_time'], 0, 10),
                    'unread_count'    => Notification::countUnread($userId),
                    'message'         => $status === 'completed' ? 'Đã đánh dấu hoàn thành!' : 'Đã khôi phục trạng thái!'
                ]];
            }
            return ['code' => 200, 'data' => ['success' => false, 'message' => 'Không thể cập nhật trạng thái.']];
        }

        $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
        $description = is_string($input['description'] ?? null) ? trim($input['description']) : '';
        $location = is_string($input['location'] ?? null) ? trim($input['location']) : '';
        $startTime = is_string($input['start_time'] ?? null) ? trim($input['start_time']) : '';
        $endTime = is_string($input['end_time'] ?? null) ? trim($input['end_time']) : '';
        $priority = is_string($input['priority'] ?? null) ? trim($input['priority']) : 'medium';
        $status = is_string($input['status'] ?? null) ? trim($input['status']) : 'pending';

        $rawCat = $input['category_id'] ?? null;
        $categoryId = null;
        if ($rawCat !== null && $rawCat !== '' && $rawCat !== '0' && $rawCat !== 0) {
            if (!is_scalar($rawCat) || !preg_match('/^\d+$/', trim((string)$rawCat)) || (int)$rawCat <= 0) {
                return ['code' => 422, 'data' => ['success' => false, 'message' => 'Danh mục không hợp lệ.']];
            }
            $categoryId = (int)$rawCat;
            $catRow = $this->categoryModel->findById($categoryId);
            if (!$catRow || ($catRow['user_id'] !== null && (int)$catRow['user_id'] !== $userId)) {
                return ['code' => 403, 'data' => ['success' => false, 'message' => 'Danh mục không hợp lệ.']];
            }
        }

        $rawHasRem = $input['has_reminder'] ?? null;
        $hasReminder = is_scalar($rawHasRem) && !empty($rawHasRem) && $rawHasRem !== '0' && $rawHasRem !== 0;
        $reminderMinutes = null;
        $reminderAt = null;

        $rawReminderAt = $input['reminder_at'] ?? null;
        $parsedReminderAt = null;
        if ($rawReminderAt !== null && $rawReminderAt !== '') {
            if (!is_string($rawReminderAt)) {
                return ['code' => 422, 'data' => ['success' => false, 'message' => 'Định dạng thời gian nhắc nhở không hợp lệ.']];
            }
            $trimmedRemAt = trim($rawReminderAt);
            if ($trimmedRemAt !== '') {
                $remDt = $this->parseStrictDateTime($trimmedRemAt);
                if ($remDt === null) {
                    return ['code' => 422, 'data' => ['success' => false, 'message' => 'Định dạng thời gian nhắc nhở không hợp lệ.']];
                }
                $parsedReminderAt = $remDt->format('Y-m-d H:i:s');
            }
        }

        if ($hasReminder && isset($input['reminder_minutes']) && $input['reminder_minutes'] !== '' && $input['reminder_minutes'] !== null) {
            $rawRemMin = $input['reminder_minutes'];
            if (!is_int($rawRemMin) && !(is_string($rawRemMin) && preg_match('/^-?\d+$/', trim($rawRemMin)))) {
                return ['code' => 422, 'data' => ['success' => false, 'message' => 'Thời gian nhắc nhở không hợp lệ.']];
            }
            $reminderMinutes = (int)trim((string)$rawRemMin);
            if ($reminderMinutes < 0 || $reminderMinutes > 43200) {
                return ['code' => 422, 'data' => ['success' => false, 'message' => 'Thời gian nhắc nhở phải từ 0 đến 43200 phút.']];
            }
        } elseif ($hasReminder && $parsedReminderAt !== null) {
            $reminderAt = $parsedReminderAt;
        }

        if ($title === '') {
            return ['code' => 422, 'data' => ['success' => false, 'message' => 'Vui lòng nhập đầy đủ tiêu đề lịch trình!']];
        }
        if (mb_strlen($title, 'UTF-8') > 180) {
            return ['code' => 422, 'data' => ['success' => false, 'message' => 'Tiêu đề không được vượt quá 180 ký tự.']];
        }
        if (mb_strlen($location, 'UTF-8') > 255) {
            return ['code' => 422, 'data' => ['success' => false, 'message' => 'Địa điểm không được vượt quá 255 ký tự.']];
        }
        if ($startTime === '' || $endTime === '') {
            return ['code' => 422, 'data' => ['success' => false, 'message' => 'Vui lòng chọn thời gian bắt đầu và kết thúc.']];
        }

        $startDt = $this->parseStrictDateTime($startTime);
        $endDt = $this->parseStrictDateTime($endTime);
        if ($startDt === null || $endDt === null) {
            return ['code' => 422, 'data' => ['success' => false, 'message' => 'Định dạng ngày giờ không hợp lệ.']];
        }
        if ($endDt <= $startDt) {
            return ['code' => 422, 'data' => ['success' => false, 'message' => 'Thời gian kết thúc phải diễn ra sau thời gian bắt đầu!']];
        }

        $startTimestamp = $startDt->getTimestamp();
        $formattedStart = $startDt->format('Y-m-d H:i:s');
        $formattedEnd = $endDt->format('Y-m-d H:i:s');

        $rawRepeat = is_string($input['repeat_type'] ?? null) ? trim($input['repeat_type']) : 'none';
        if ($rawRepeat === '') {
            $rawRepeat = 'none';
        }
        if (!in_array($rawRepeat, ['none', 'daily', 'weekly', 'monthly'], true)) {
            return ['code' => 422, 'data' => ['success' => false, 'message' => 'Chu kỳ lặp lại không hợp lệ.']];
        }

        if ($reminderMinutes !== null) {
            $reminderAt = date('Y-m-d H:i:s', $startTimestamp - ($reminderMinutes * 60));
        }

        $normalizedStatus = in_array($status, ['pending', 'completed'], true) ? $status : 'pending';
        $isRecurringSeries = in_array($rawRepeat, ['daily', 'weekly', 'monthly'], true);
        $targetOccDate = $occurrenceDate ?: date('Y-m-d', $startTimestamp);

        $data = [
            'category_id'      => $categoryId,
            'title'            => $title,
            'description'      => $description,
            'start_time'       => $formattedStart,
            'end_time'         => $formattedEnd,
            'location'         => $location,
            'priority'         => in_array($priority, ['low', 'medium', 'high'], true) ? $priority : 'medium',
            // Với chuỗi lịch lặp, luôn giữ trạng thái khuôn mẫu là 'pending' để mỗi ngày độc lập
            'status'           => $isRecurringSeries ? 'pending' : $normalizedStatus,
            'reminder_at'      => $reminderAt,
            'reminder_minutes' => $reminderMinutes,
            'repeat_type'      => $rawRepeat
        ];

        if ($id) {
            $existing = $this->eventModel->findById($id, $userId);
            if (!$existing) {
                return ['code' => 404, 'data' => ['success' => false, 'message' => 'Bạn không có quyền chỉnh sửa lịch trình này.']];
            }

            $ok = $this->eventModel->update($id, $userId, $data);
            if ($ok) {
                if ($isRecurringSeries) {
                    $this->eventModel->setOccurrenceStatus($id, $userId, $targetOccDate, $normalizedStatus);
                }
                Event::resetReminder($userId, $id);
                return ['code' => 200, 'data' => [
                    'success'         => true,
                    'id'              => $id,
                    'status'          => $normalizedStatus,
                    'occurrence_date' => $targetOccDate,
                    'unread_count'    => Notification::countUnread($userId),
                    'message'         => 'Cập nhật lịch trình thành công!'
                ]];
            }
            return ['code' => 200, 'data' => ['success' => false, 'message' => 'Lỗi khi lưu dữ liệu.']];
        }

        $pdo = Database::getConnection();
        $lockKey = 'ev_create_u_' . $userId;
        $lockAcquired = false;
        $idempKey = $this->extractIdempotencyKey($input);

        try {
            $lockStmt = $pdo->prepare('SELECT GET_LOCK(?, 5)');
            $lockStmt->execute([$lockKey]);
            $lockAcquired = ((int)$lockStmt->fetchColumn() === 1);
            if (!$lockAcquired) {
                return ['code' => 409, 'data' => [
                    'success' => false,
                    'message' => 'Hệ thống đang xử lý yêu cầu tạo lịch trước đó, vui lòng thử lại.'
                ]];
            }

            if ($idempKey !== null) {
                $cached = $this->readIdempotencyCache($userId, $idempKey);
                if ($cached !== null) {
                    $cached['deduplicated'] = true;
                    return ['code' => 200, 'data' => $cached];
                }
            }

            $dupStmt = $pdo->prepare(
                'SELECT id, status FROM events '
                . 'WHERE user_id = ? AND deleted_at IS NULL AND title = ? AND start_time = ? AND end_time = ? '
                . 'AND created_at >= (NOW() - INTERVAL 5 SECOND) '
                . 'ORDER BY id DESC LIMIT 1'
            );
            $dupStmt->execute([$userId, $title, $formattedStart, $formattedEnd]);
            $dupRow = $dupStmt->fetch();
            if (is_array($dupRow) && !empty($dupRow['id'])) {
                $dupId = (int)$dupRow['id'];
                $dupResponse = [
                    'success'         => true,
                    'message'         => 'Thêm lịch mới thành công!',
                    'id'              => $dupId,
                    'status'          => $isRecurringSeries ? $normalizedStatus : (string)($dupRow['status'] ?? $normalizedStatus),
                    'occurrence_date' => $startDt->format('Y-m-d'),
                    'unread_count'    => Notification::countUnread($userId),
                    'deduplicated'    => true
                ];
                if ($idempKey !== null) {
                    $this->writeIdempotencyCache($userId, $idempKey, $dupResponse);
                }
                return ['code' => 200, 'data' => $dupResponse];
            }

            $newId = $this->eventModel->create($userId, $data);
            if ($newId) {
                if ($isRecurringSeries && $normalizedStatus === 'completed') {
                    $this->eventModel->setOccurrenceStatus($newId, $userId, $startDt->format('Y-m-d'), 'completed');
                }
                $responseData = [
                    'success'         => true,
                    'message'         => 'Thêm lịch mới thành công!',
                    'id'              => $newId,
                    'status'          => $normalizedStatus,
                    'occurrence_date' => $startDt->format('Y-m-d'),
                    'unread_count'    => Notification::countUnread($userId)
                ];
                if ($idempKey !== null) {
                    $this->writeIdempotencyCache($userId, $idempKey, $responseData);
                }
                return ['code' => 200, 'data' => $responseData];
            }
            return ['code' => 500, 'data' => ['success' => false, 'message' => 'Lỗi khi lưu lịch trình.']];
        } finally {
            if ($lockAcquired) {
                try {
                    $releaseStmt = $pdo->prepare('SELECT RELEASE_LOCK(?)');
                    $releaseStmt->execute([$lockKey]);
                } catch (\Throwable $e) {
                    error_log('[EventController] RELEASE_LOCK failed for ' . $lockKey . ': ' . $e->getMessage());
                }
            }
        }
    }

    public function updateTime(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $input = $this->readInput();
        if (!Auth::verifyCsrf($this->extractCsrf($input))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $res = $this->updateTimeForUser($userId, $input);
        if (!empty($res['code']) && (int)$res['code'] !== 200) {
            http_response_code((int)$res['code']);
        }
        echo json_encode($res['data'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function updateTimeForUser(int $userId, array $input): array
    {
        $id = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        $startTime = is_string($input['start_time'] ?? null) ? trim($input['start_time']) : '';
        $endTime = is_string($input['end_time'] ?? null) ? trim($input['end_time']) : '';

        if ($id <= 0 || $startTime === '' || $endTime === '') {
            return ['code' => 422, 'data' => ['success' => false, 'message' => 'Dữ liệu không đầy đủ.']];
        }

        $startDt = $this->parseStrictDateTime($startTime);
        $endDt = $this->parseStrictDateTime($endTime);
        if ($startDt === null || $endDt === null || $endDt <= $startDt) {
            return ['code' => 422, 'data' => ['success' => false, 'message' => 'Thời gian không hợp lệ. Giờ kết thúc phải sau giờ bắt đầu.']];
        }

        $startTs = $startDt->getTimestamp();

        $existing = $this->eventModel->findById($id, $userId);
        if (!$existing) {
            return ['code' => 404, 'data' => ['success' => false, 'message' => 'Không tìm thấy lịch trình hoặc không có quyền thao tác.']];
        }

        $ok = $this->eventModel->updateTime($id, $userId, $startDt->format('Y-m-d H:i:s'), $endDt->format('Y-m-d H:i:s'));
        if ($ok) {
            Event::resetReminder($userId, $id);
            if (($existing['status'] ?? '') === 'completed' && $startTs >= strtotime(date('Y-m-d 00:00:00'))) {
                $this->eventModel->updateStatus($id, $userId, 'pending');
            }
            return ['code' => 200, 'data' => [
                'success'      => true,
                'unread_count' => Notification::countUnread($userId),
                'message'      => 'Cập nhật thời gian thành công!'
            ]];
        }
        return ['code' => 200, 'data' => ['success' => false, 'message' => 'Không thể lưu dữ liệu thời gian.']];
    }

    public function delete(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Phương thức không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $input = $this->readInput();
        if (!Auth::verifyCsrf($this->extractCsrf($input))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $res = $this->deleteForUser($userId, $input);
        if (!empty($res['code']) && (int)$res['code'] !== 200) {
            http_response_code((int)$res['code']);
        }
        echo json_encode($res['data'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function deleteForUser(int $userId, array $input): array
    {
        $id = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            return ['code' => 422, 'data' => ['success' => false, 'message' => 'ID không hợp lệ.']];
        }

        $existing = $this->eventModel->findById($id, $userId);
        if (!$existing) {
            return ['code' => 404, 'data' => ['success' => false, 'message' => 'Không tìm thấy lịch trình hoặc bạn không có quyền xóa.']];
        }

        $ok = $this->eventModel->delete($id, $userId);
        if ($ok) {
            return ['code' => 200, 'data' => [
                'success'      => true,
                'unread_count' => Notification::countUnread($userId),
                'message'      => 'Xóa lịch thành công!'
            ]];
        }
        return ['code' => 200, 'data' => ['success' => false, 'message' => 'Không thể xóa lịch trình.']];
    }

    public function apiCategorySave(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $input = $this->readInput();
        if (!Auth::verifyCsrf($this->extractCsrf($input))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $id = is_scalar($input['id'] ?? null) && (int)$input['id'] > 0 ? (int)$input['id'] : null;
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $hasColorInput = array_key_exists('color', $input) && $input['color'] !== null && $input['color'] !== '';
        $color = $hasColorInput
            ? (is_string($input['color']) ? trim($input['color']) : '')
            : '#6658e8';
        $icon = is_string($input['icon'] ?? null) && trim($input['icon']) !== '' ? trim($input['icon']) : 'fa-folder';

        if ($name === '' || mb_strlen($name, 'UTF-8') > 80) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Tên danh mục phải từ 1 đến 80 ký tự!'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Mã màu danh mục không hợp lệ (#RRGGBB).'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        try {
            if ($id) {
                $existingCat = $this->categoryModel->findById($id);
                if (!$existingCat || (int)($existingCat['user_id'] ?? 0) !== $userId) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'Không thể cập nhật danh mục hệ thống hoặc danh mục không thuộc quyền sở hữu.'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $ok = $this->categoryModel->update($id, $userId, $name, $color, $icon);
                if ($ok) {
                    echo json_encode(['success' => true, 'message' => 'Sửa danh mục thành công!'], JSON_UNESCAPED_UNICODE);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Không thể cập nhật danh mục.'], JSON_UNESCAPED_UNICODE);
                }
            } else {
                $newId = $this->categoryModel->create($userId, $name, $color, $icon);
                if ($newId) {
                    echo json_encode(['success' => true, 'message' => 'Thêm danh mục thành công!', 'id' => $newId], JSON_UNESCAPED_UNICODE);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Không thể tạo mới danh mục.'], JSON_UNESCAPED_UNICODE);
                }
            }
        } catch (\PDOException $e) {
            if ((string)$e->getCode() === '23000') {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'Tên danh mục này đã tồn tại!'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            throw $e;
        }
        exit;
    }

    public function apiCategoryDelete(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $input = $this->readInput();
        if (!Auth::verifyCsrf($this->extractCsrf($input))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $id = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'ID danh mục không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $existingCat = $this->categoryModel->findById($id);
        if (!$existingCat || (int)($existingCat['user_id'] ?? 0) !== $userId) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Không thể xóa danh mục mặc định của hệ thống hoặc bạn không có quyền xóa.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $ok = $this->categoryModel->delete($id, $userId);
        if ($ok) {
            echo json_encode(['success' => true, 'message' => 'Xóa danh mục thành công!'], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode(['success' => false, 'message' => 'Không thể xóa danh mục.'], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    public function apiSettingsSave(): void
    {
        Auth::requireLogin();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $input = $this->readInput();
        if (!Auth::verifyCsrf($this->extractCsrf($input))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Họ tên phải từ 1 đến 100 ký tự!'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("UPDATE users SET name = :name WHERE id = :id");
        $stmt->execute(['name' => $name, 'id' => $userId]);

        // Cập nhật session
        $_SESSION['user']['name'] = $name;

        echo json_encode([
            'success'      => true,
            'unread_count' => Notification::countUnread($userId),
            'message'      => 'Cập nhật thông tin cá nhân thành công!'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
