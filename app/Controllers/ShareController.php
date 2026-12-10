<?php
require_once __DIR__ . '/../Core/Auth.php';
require_once __DIR__ . '/../Core/Mailer.php';
require_once __DIR__ . '/../Models/Share.php';
require_once __DIR__ . '/../Models/Event.php';
require_once __DIR__ . '/../Models/Category.php';
require_once __DIR__ . '/EventController.php';

/**
 * Điều khiển trang quản lý chia sẻ lịch, trang lịch công khai và cộng tác viên theo quyền (view / edit).
 */
class ShareController
{
    private Share $shareModel;
    private Event $eventModel;
    private Category $categoryModel;

    public function __construct()
    {
        $this->shareModel = new Share();
        $this->eventModel = new Event();
        $this->categoryModel = new Category();
    }

    /**
     * Xây dựng URL theo trang và token chia sẻ.
     */
    private static function buildTokenUrl(string $page, string $token): string
    {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
        $scheme = $isHttps ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080';
        $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
        return $scheme . '://' . $host . $scriptDir . '/index.php?page=' . rawurlencode($page) . '&token=' . rawurlencode($token);
    }

    /**
     * Xây dựng đường dẫn chia sẻ công khai hoàn chỉnh theo domain hiện tại.
     */
    public static function buildPublicUrl(string $token): string
    {
        return self::buildTokenUrl('public-calendar', $token);
    }

    /**
     * Xây dựng đường dẫn truy cập riêng cho cộng tác viên (tôn trọng quyền view / edit trong bảng `shares`).
     */
    public static function buildCollaboratorUrl(string $token): string
    {
        return self::buildTokenUrl('shared-calendar', $token);
    }

    /**
     * Dữ liệu cho trang Quản lý Chia sẻ lịch (yêu cầu đăng nhập).
     */
    public function index(): array
    {
        Auth::requireLogin();
        $userId = Auth::id();
        $publicShare = $this->shareModel->getOrCreatePublicShare($userId);
        $collaborators = $this->shareModel->getCollaborators($userId);
        foreach ($collaborators as &$collab) {
            $tok = (string)($collab['access_token'] ?? '');
            $collab['share_url'] = $tok !== '' ? self::buildCollaboratorUrl($tok) : '';
        }
        unset($collab);

        $scopedLinks = $this->shareModel->getScopedLinksForUser($userId);
        foreach ($scopedLinks as &$slink) {
            $slink['share_url'] = self::buildPublicUrl((string)$slink['token']);
            $slink['is_active'] = (int)$slink['is_active'] === 1;
            $slink['event_missing'] = ($slink['share_type'] === 'event')
                && (empty($slink['event_title']) || !empty($slink['event_deleted_at']));
        }
        unset($slink);

        return [
            'csrf_token'     => Auth::csrfToken(),
            'publicShare'    => $publicShare,
            'shareUrl'       => self::buildPublicUrl($publicShare['token']),
            'shares'         => $collaborators,
            'scopedLinks'    => $scopedLinks,
            'smtpConfigured' => Mailer::isConfigured(),
            'smtpHost'       => Mailer::config()['host'],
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
     * API bật/tắt liên kết công khai và chế độ hiển thị chi tiết.
     */
    public function apiTogglePublic(): void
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
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $isEnabled = !empty($input['is_enabled']) && $input['is_enabled'] !== '0' && $input['is_enabled'] !== 'false';
        $showDetails = !isset($input['show_details']) || (!empty($input['show_details']) && $input['show_details'] !== '0' && $input['show_details'] !== 'false');

        $updated = $this->shareModel->updatePublicSettings($userId, $isEnabled, $showDetails);

        echo json_encode([
            'success'      => true,
            'message'      => $updated['is_enabled'] ? 'Đã cập nhật cài đặt chia sẻ công khai.' : 'Đã tắt liên kết xem lịch công khai.',
            'public_share' => $updated,
            'share_url'    => self::buildPublicUrl($updated['token']),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API tạo mới lại token chia sẻ công khai (vô hiệu hóa link cũ).
     */
    public function apiRegenerateToken(): void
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
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $updated = $this->shareModel->regeneratePublicToken($userId);

        echo json_encode([
            'success'      => true,
            'message'      => 'Đã tạo mã liên kết mới. Liên kết cũ đã bị vô hiệu hóa!',
            'public_share' => $updated,
            'share_url'    => self::buildPublicUrl($updated['token']),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API mời hoặc cập nhật quyền cộng tác viên qua email (lưu bảng `shares`).
     */
    public function apiInvite(): void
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
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $currentUser = Auth::user();
        $email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
        $role = is_string($input['role'] ?? null) ? trim($input['role']) : 'view';

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Địa chỉ email không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (!empty($currentUser['email']) && strtolower(trim((string)$currentUser['email'])) === $email) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Bạn không thể chia sẻ lịch cho chính email của mình.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (!in_array($role, ['view', 'edit'], true)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Quyền hạn chia sẻ không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $result = $this->shareModel->addOrUpdateCollaborator($userId, $email, $role);
        $record = $result['record'] ?? [];
        $collabToken = (string)($record['access_token'] ?? '');
        $collabUrl = $collabToken !== '' ? self::buildCollaboratorUrl($collabToken) : '';
        if (!empty($record)) {
            $record['share_url'] = $collabUrl;
        }

        $smtpConfigured = Mailer::isConfigured();
        $emailSent = false;
        $emailError = '';

        if ($smtpConfigured) {
            $ownerName = trim((string)($currentUser['name'] ?? 'Người dùng Personal Calendar'));
            $roleLabel = ($role === 'edit')
                ? 'Được chỉnh sửa lịch trình (Thêm, sửa, xóa sự kiện)'
                : 'Chỉ xem lịch trình (View only)';

            $subject = ($result['action'] === 'updated')
                ? "[Personal Calendar] Cập nhật quyền chia sẻ lịch từ {$ownerName}"
                : "[Personal Calendar] Lời mời chia sẻ lịch trình từ {$ownerName}";

            $safeOwner = htmlspecialchars($ownerName, ENT_QUOTES, 'UTF-8');
            $safeRole = htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8');
            $safeUrl = htmlspecialchars($collabUrl, ENT_QUOTES, 'UTF-8');
            $btnText = ($role === 'edit') ? 'Mở & chỉnh sửa lịch trình' : 'Xem lịch trình được chia sẻ';

            $linkSectionHtml = $collabUrl !== ''
                ? "<p style=\"margin:20px 0;\"><a href=\"{$safeUrl}\" style=\"display:inline-block;background:#c2410c;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:600;\">{$btnText}</a></p><p style=\"font-size:12px;color:#71717a;word-break:break-all;\">Hoặc mở liên kết riêng của bạn: <a href=\"{$safeUrl}\" style=\"color:#c2410c;\">{$safeUrl}</a></p>"
                : '';

            $htmlBody = "
                <div style=\"font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;padding:24px;border:1px solid #e4e4e7;border-radius:12px;color:#18181b;background:#ffffff;\">
                    <div style=\"font-size:13px;font-weight:700;color:#c2410c;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;\">Personal Calendar</div>
                    <h2 style=\"margin:0 0 12px;font-size:20px;color:#18181b;\">Lời mời chia sẻ lịch trình</h2>
                    <p style=\"margin:0 0 12px;line-height:1.6;\">Xin chào,</p>
                    <p style=\"margin:0 0 16px;line-height:1.6;\"><strong>{$safeOwner}</strong> đã chia sẻ lịch trình cá nhân với bạn trên <strong>Personal Calendar</strong>.</p>
                    <div style=\"background:#fafafa;border:1px solid #e4e4e7;border-radius:8px;padding:12px 16px;margin-bottom:16px;\">
                        <div style=\"font-size:12px;color:#71717a;\">Quyền truy cập được cấp:</div>
                        <div style=\"font-size:14px;font-weight:600;color:#18181b;margin-top:4px;\">{$safeRole}</div>
                    </div>
                    {$linkSectionHtml}
                    <hr style=\"border:none;border-top:1px solid #e4e4e7;margin:20px 0;\">
                    <p style=\"margin:0;font-size:12px;color:#71717a;\">Email này được gửi tự động từ hệ thống Personal Calendar.</p>
                </div>
            ";

            $textBody = "Xin chào,\n\n"
                . "{$ownerName} đã chia sẻ lịch trình với bạn trên Personal Calendar.\n"
                . "Quyền truy cập: {$roleLabel}\n"
                . ($collabUrl !== '' ? "Liên kết truy cập của bạn: {$collabUrl}\n" : '')
                . "\nTrân trọng,\nPersonal Calendar";

            $sendRes = Mailer::send($email, $subject, $htmlBody, $textBody);
            $emailSent = $sendRes['success'];
            $emailError = $sendRes['error'];
        }

        if ($emailSent) {
            $msg = $result['action'] === 'updated'
                ? "Đã cập nhật quyền và gửi email thông báo tới {$email}!"
                : "Đã lưu và gửi email lời mời tới {$email}!";
        } elseif ($smtpConfigured) {
            $msg = "Đã lưu {$email} vào danh sách chia sẻ, nhưng gửi email thất bại: {$emailError}";
        } else {
            $msg = $result['action'] === 'updated'
                ? "Đã cập nhật quyền cho {$email} (chưa gửi email vì chưa cấu hình SMTP trong .env)."
                : "Đã lưu {$email} vào danh sách chia sẻ (chưa gửi email vì chưa cấu hình SMTP trong .env).";
        }

        echo json_encode([
            'success'         => true,
            'action'          => $result['action'],
            'email_sent'      => $emailSent,
            'smtp_configured' => $smtpConfigured,
            'email_error'     => $emailError,
            'message'         => $msg,
            'share'           => $record,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API thu hồi quyền chia sẻ của cộng tác viên.
     */
    public function apiRevoke(): void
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
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userId = Auth::id();
        $id = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'ID chia sẻ không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $existing = $this->shareModel->findCollaboratorById($id, $userId);
        if (!$existing) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy bản ghi chia sẻ hoặc bạn không có quyền thu hồi.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $ok = $this->shareModel->revokeCollaborator($id, $userId);
        if (!$ok) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể hủy quyền chia sẻ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode([
            'success' => true,
            'message' => 'Đã hủy quyền chia sẻ lịch thành công!',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Trang xem lịch công khai (KHÔNG yêu cầu đăng nhập, chỉ đọc Read-only).
     */
    public function showPublicCalendar(): void
    {
        $token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
        if (str_starts_with($token, 'sc_')) {
            $this->showSharedCalendar();
            return;
        }
        if (str_starts_with($token, 'se_') || str_starts_with($token, 'sd_')) {
            $this->showScopedShare($token);
            return;
        }

        $shareInfo = $this->shareModel->findActivePublicByToken($token);
        if (!$shareInfo) {
            http_response_code(404);
        }

        $isCollaborator = false;
        $canEdit = false;
        $collaboratorEmail = '';
        $categories = [];
        $csrfToken = '';

        require __DIR__ . '/../Views/pages/public_calendar.php';
        exit;
    }

    /**
     * Trang xem/chỉnh sửa lịch dành riêng cho cộng tác viên theo `sc_` token trong bảng `shares`.
     */
    public function showSharedCalendar(): void
    {
        $token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
        $collab = $this->shareModel->findCollaboratorByToken($token);

        if (!$collab) {
            http_response_code(404);
            $shareInfo = null;
            $isCollaborator = true;
            $canEdit = false;
            $collaboratorEmail = '';
            $categories = [];
            $csrfToken = '';
        } else {
            $canEdit = ($collab['role'] === 'edit');
            $collaboratorEmail = $collab['shared_email'];
            $isCollaborator = true;
            $shareInfo = [
                'token'        => $collab['access_token'],
                'user_id'      => $collab['owner_id'],
                'owner_name'   => $collab['owner_name'],
                'owner_avatar' => $collab['owner_avatar'],
                'show_details' => true,
            ];
            $categories = $canEdit ? $this->categoryModel->getAll((int)$collab['owner_id']) : [];
            $csrfToken = Auth::csrfToken();
        }

        require __DIR__ . '/../Views/pages/public_calendar.php';
        exit;
    }

    /**
     * API JSON trả về danh sách sự kiện công khai cho FullCalendar theo token (KHÔNG yêu cầu đăng nhập).
     */
    public function apiPublicEvents(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');

        $token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
        if (str_starts_with($token, 'sc_')) {
            $this->apiSharedEvents();
            return;
        }

        $shareInfo = $this->shareModel->findActivePublicByToken($token);

        if (!$shareInfo) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Liên kết chia sẻ không tồn tại hoặc đã bị tắt.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $rawStart = is_string($_GET['start'] ?? null) ? $_GET['start'] : date('Y-m-01 00:00:00');
        $rawEnd = is_string($_GET['end'] ?? null) ? $_GET['end'] : date('Y-m-t 23:59:59');

        $startTs = strtotime($rawStart) ?: strtotime(date('Y-m-01 00:00:00'));
        $endTs = strtotime($rawEnd) ?: strtotime(date('Y-m-t 23:59:59'));
        $start = date('Y-m-d H:i:s', $startTs);
        $end = date('Y-m-d H:i:s', $endTs);

        $events = $this->eventModel->getInRange((int)$shareInfo['user_id'], $start, $end);
        $showDetails = !empty($shareInfo['show_details']);
        $payload = [];

        foreach ($events as $item) {
            $color = $showDetails ? ($item['category_color'] ?: '#c2410c') : '#52525b';
            $isMultiday = substr($item['start_time'], 0, 10) !== substr($item['end_time'], 0, 10);
            $isFullDay = substr($item['start_time'], 11, 5) === '00:00' && substr($item['end_time'], 11, 5) === '23:59';
            $isAllDay = $isMultiday || $isFullDay;

            $entry = [
                'id'              => (string)$item['id'],
                'title'           => $showDetails ? (string)$item['title'] : 'Đã có lịch bận',
                'start'           => $isAllDay ? substr($item['start_time'], 0, 10) : date('c', strtotime($item['start_time'])),
                'end'             => $isAllDay
                    ? date('Y-m-d', strtotime(substr($item['end_time'], 0, 10) . ' +1 day'))
                    : date('c', strtotime($item['end_time'])),
                'backgroundColor' => $color,
                'borderColor'     => $color,
                'textColor'       => '#ffffff',
                'extendedProps'   => [
                    'show_details'    => $showDetails,
                    'description'     => $showDetails ? ($item['description'] ?? '') : '',
                    'location'        => $showDetails ? ($item['location'] ?? '') : '',
                    'category_name'   => $showDetails ? ($item['category_name'] ?? 'Chưa phân loại') : 'Riêng tư',
                    'category_color'  => $color,
                    'status'          => $item['status'] ?? 'pending',
                    'repeat_type'     => $item['repeat_type'] ?? 'none',
                    'is_multiday'     => $isMultiday,
                    'start_formatted' => date('d/m/Y H:i', strtotime($item['start_time'])),
                    'end_formatted'   => date('d/m/Y H:i', strtotime($item['end_time'])),
                ],
            ];
            if ($isAllDay) {
                $entry['allDay'] = true;
            }
            $payload[] = $entry;
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API JSON trả về danh sách sự kiện cho cộng tác viên theo `sc_` token.
     */
    public function apiSharedEvents(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');

        $token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';
        $collab = $this->shareModel->findCollaboratorByToken($token);
        if (!$collab) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Liên kết cộng tác viên không tồn tại hoặc đã bị thu hồi.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $rawStart = is_string($_GET['start'] ?? null) ? $_GET['start'] : date('Y-m-01 00:00:00');
        $rawEnd = is_string($_GET['end'] ?? null) ? $_GET['end'] : date('Y-m-t 23:59:59');
        $startTs = strtotime($rawStart) ?: strtotime(date('Y-m-01 00:00:00'));
        $endTs = strtotime($rawEnd) ?: strtotime(date('Y-m-t 23:59:59'));
        $categoryId = is_scalar($_GET['category_id'] ?? null) && (int)$_GET['category_id'] > 0 ? (int)$_GET['category_id'] : null;

        $events = $this->eventModel->getInRange(
            (int)$collab['owner_id'],
            date('Y-m-d H:i:s', $startTs),
            date('Y-m-d H:i:s', $endTs),
            $categoryId
        );

        echo json_encode(EventController::formatCalendarPayload($events), JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Xác thực yêu cầu ghi của cộng tác viên: POST + CSRF + token hợp lệ + role === 'edit'.
     */
    private function requireCollaboratorEditor(): array
    {
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $input = $this->readInput();
        if (!Auth::verifyCsrf($this->extractCsrf($input))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ hoặc phiên đã hết hạn.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $token = is_string($input['share_token'] ?? null)
            ? trim($input['share_token'])
            : (is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '');

        $collab = $this->shareModel->findCollaboratorByToken($token);
        if (!$collab) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Liên kết cộng tác viên không hợp lệ hoặc đã bị hủy.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($collab['role'] !== 'edit') {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Bạn chỉ có quyền xem lịch trình này, không được phép chỉnh sửa.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        return ['collab' => $collab, 'input' => $input];
    }

    public function apiSharedEventSave(): void
    {
        $ctx = $this->requireCollaboratorEditor();
        $res = (new EventController())->saveForUser((int)$ctx['collab']['owner_id'], $ctx['input']);
        if (!empty($res['code']) && (int)$res['code'] !== 200) {
            http_response_code((int)$res['code']);
        }
        echo json_encode($res['data'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function apiSharedEventTime(): void
    {
        $ctx = $this->requireCollaboratorEditor();
        $res = (new EventController())->updateTimeForUser((int)$ctx['collab']['owner_id'], $ctx['input']);
        if (!empty($res['code']) && (int)$res['code'] !== 200) {
            http_response_code((int)$res['code']);
        }
        echo json_encode($res['data'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function apiSharedEventDelete(): void
    {
        $ctx = $this->requireCollaboratorEditor();
        $res = (new EventController())->deleteForUser((int)$ctx['collab']['owner_id'], $ctx['input']);
        if (!empty($res['code']) && (int)$res['code'] !== 200) {
            http_response_code((int)$res['code']);
        }
        echo json_encode($res['data'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Hiển thị trang xem chia sẻ cho 1 sự kiện cụ thể (`se_...`) hoặc 1 ngày (`sd_...`), chỉ đọc, không cần đăng nhập.
     */
    public function showScopedShare(string $token): void
    {
        header('X-Robots-Tag: noindex, nofollow');

        $link = $this->shareModel->findActiveScopedLinkByToken($token);
        $isAvailable = false;
        $scopeType = str_starts_with($token, 'sd_') ? 'day' : 'event';
        $ownerName = '';
        $shareDate = '';
        $events = [];

        if ($link) {
            $scopeType = (string)$link['share_type'];
            $ownerId = (int)$link['user_id'];
            $ownerName = (string)$link['owner_name'];

            if ($scopeType === 'event') {
                $eventId = (int)($link['event_id'] ?? 0);
                if ($eventId > 0) {
                    $event = $this->eventModel->findById($eventId, $ownerId);
                    if ($event) {
                        $isAvailable = true;
                        $events = [$event];
                    }
                }
            } elseif ($scopeType === 'day') {
                $shareDate = (string)($link['share_date'] ?? '');
                if ($shareDate !== '') {
                    $isAvailable = true;
                    $events = $this->eventModel->getInRange(
                        $ownerId,
                        $shareDate . ' 00:00:00',
                        $shareDate . ' 23:59:59'
                    );
                }
            }
        }

        if (!$isAvailable) {
            http_response_code(404);
        }

        require __DIR__ . '/../Views/pages/shared_scope_view.php';
        exit;
    }

    /**
     * Xác thực yêu cầu POST + CSRF của chủ sở hữu.
     */
    private function requireOwnerPost(): array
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
            echo json_encode(['success' => false, 'message' => 'Mã xác thực CSRF không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        return ['userId' => (int)Auth::id(), 'input' => $input];
    }

    /**
     * API tạo (hoặc lấy lại link đang hoạt động) cho 1 sự kiện hoặc 1 ngày.
     */
    public function apiScopedLinkCreate(): void
    {
        ['userId' => $userId, 'input' => $input] = $this->requireOwnerPost();

        $type = is_string($input['share_type'] ?? null) ? trim($input['share_type']) : '';
        if (!in_array($type, ['event', 'day'], true)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Loại chia sẻ không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $eventId = null;
        $shareDate = null;

        if ($type === 'event') {
            $eventId = is_scalar($input['event_id'] ?? null) ? (int)$input['event_id'] : 0;
            if ($eventId <= 0) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'ID sự kiện không hợp lệ.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $event = $this->eventModel->findById($eventId, $userId);
            if (!$event) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Không tìm thấy sự kiện hoặc bạn không có quyền chia sẻ sự kiện này.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        } else {
            $rawDate = is_string($input['share_date'] ?? null) ? trim($input['share_date']) : '';
            $dt = DateTime::createFromFormat('Y-m-d', $rawDate);
            if (!$dt || $dt->format('Y-m-d') !== $rawDate) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Ngày chia sẻ không hợp lệ (định dạng YYYY-MM-DD).'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $shareDate = $rawDate;
        }

        $link = $this->shareModel->getOrCreateScopedLink($userId, $type, $eventId, $shareDate);
        if (empty($link)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể tạo đường dẫn chia sẻ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $link['is_active'] = (int)$link['is_active'] === 1;
        $shareUrl = self::buildPublicUrl((string)$link['token']);

        echo json_encode([
            'success'   => true,
            'message'   => $type === 'event' ? 'Đường dẫn chia sẻ sự kiện đã sẵn sàng!' : 'Đường dẫn chia sẻ lịch theo ngày đã sẵn sàng!',
            'link'      => $link,
            'share_url' => $shareUrl,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API thu hồi link chia sẻ sự kiện / theo ngày.
     */
    public function apiScopedLinkRevoke(): void
    {
        ['userId' => $userId, 'input' => $input] = $this->requireOwnerPost();

        $id = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'ID liên kết không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $existing = $this->shareModel->findScopedLinkById($id, $userId);
        if (!$existing) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy liên kết hoặc bạn không có quyền thu hồi.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $ok = $this->shareModel->revokeScopedLink($id, $userId);
        if (!$ok) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể thu hồi đường dẫn.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode([
            'success' => true,
            'message' => 'Đã thu hồi đường dẫn chia sẻ. Người nhận không thể xem tiếp nữa!',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API tạo lại đường dẫn chia sẻ mới (vô hiệu hóa link cũ).
     */
    public function apiScopedLinkRegenerate(): void
    {
        ['userId' => $userId, 'input' => $input] = $this->requireOwnerPost();

        $id = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'ID liên kết không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $existing = $this->shareModel->findScopedLinkById($id, $userId);
        if (!$existing) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy liên kết hoặc bạn không có quyền thao tác.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($existing['share_type'] === 'event') {
            $event = $this->eventModel->findById((int)($existing['event_id'] ?? 0), $userId);
            if (!$event) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Sự kiện gốc đã bị xóa nên không thể tạo lại link.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        $updated = $this->shareModel->regenerateScopedToken($id, $userId);
        if (!$updated) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Không thể tạo lại đường dẫn.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $updated['is_active'] = (int)$updated['is_active'] === 1;
        echo json_encode([
            'success'   => true,
            'message'   => 'Đã tạo đường dẫn mới. Link cũ đã mất hiệu lực ngay lập tức!',
            'link'      => $updated,
            'share_url' => self::buildPublicUrl((string)$updated['token']),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API xóa hẳn 1 bản ghi đường dẫn khỏi danh sách quản lý.
     */
    public function apiScopedLinkDelete(): void
    {
        ['userId' => $userId, 'input' => $input] = $this->requireOwnerPost();

        $id = is_scalar($input['id'] ?? null) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'ID liên kết không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $existing = $this->shareModel->findScopedLinkById($id, $userId);
        if (!$existing) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy liên kết hoặc bạn không có quyền xóa.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $ok = $this->shareModel->deleteScopedLink($id, $userId);
        echo json_encode([
            'success' => $ok,
            'message' => $ok ? 'Đã xóa liên kết khỏi danh sách.' : 'Không thể xóa liên kết.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * API xóa toàn bộ đường dẫn chia sẻ sự kiện & theo ngày của người dùng hiện tại.
     */
    public function apiScopedLinkDeleteAll(): void
    {
        ['userId' => $userId] = $this->requireOwnerPost();

        $deletedCount = $this->shareModel->deleteAllScopedLinksForUser($userId);
        echo json_encode([
            'success'       => true,
            'deleted_count' => $deletedCount,
            'message'       => $deletedCount > 0
                ? "Đã xóa toàn bộ {$deletedCount} đường dẫn chia sẻ."
                : 'Không có đường dẫn chia sẻ nào để xóa.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
