<?php
/**
 * E2E Test Suite cho chức năng Xem danh sách công việc đã hoàn thành hôm nay trên Dashboard
 * Chạy trực tiếp với http://127.0.0.1:8080/index.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../app/Core/Database.php';

$baseUrl = $argv[1] ?? 'http://127.0.0.1:8080/index.php';
$passCount = 0;
$failCount = 0;

function checkDashTest(string $label, bool $cond, string $detail = ''): void
{
    global $passCount, $failCount;
    if ($cond) {
        $passCount++;
        echo " [PASS] {$label}\n";
    } else {
        $failCount++;
        echo " [FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

class DashHttpClient
{
    private string $cookieFile;

    public function __construct()
    {
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'pc_dash_done_');
    }

    public function __destruct()
    {
        @unlink($this->cookieFile);
    }

    public function request(string $url, string $method = 'GET', $body = null): array
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_COOKIEJAR, $this->cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $this->cookieFile);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $headers = [];
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if (is_array($body)) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($body));
            } else {
                curl_setopt($ch, CURLOPT_POSTFIELDS, (string)$body);
                $headers[] = 'Content-Type: application/json';
            }
        }
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException("cURL error: {$err}");
        }
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $respHeaders = substr($raw, 0, $headerSize);
        $respBody = substr($raw, $headerSize);
        curl_close($ch);

        return ['code' => $code, 'headers' => $respHeaders, 'body' => $respBody];
    }

    public function extractCsrf(string $html): string
    {
        if (preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $html, $m)) {
            return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        }
        if (preg_match('/name="csrf_token"\s+value="([^"]+)"/i', $html, $m)) {
            return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        }
        return '';
    }
}

echo "====================================================\n";
echo "KIỂM THỬ MODAL CÔNG VIỆC ĐÃ HOÀN THÀNH HÔM NAY\n";
echo "====================================================\n\n";

$db = Database::getConnection();
$userAClient = new DashHttpClient();
$userBClient = new DashHttpClient();

$userAEmail = 'dash_done_a_' . time() . '@example.com';
$userBEmail = 'dash_done_b_' . time() . '@example.com';
$pwd = 'DashPass@123';
$userAId = 0;
$userBId = 0;

try {
    $insUser = $db->prepare("INSERT INTO users (name, email, password, role, status, created_at) VALUES (?, ?, ?, 'user', 'active', NOW())");
    $insUser->execute(['User A Test', $userAEmail, password_hash($pwd, PASSWORD_DEFAULT)]);
    $userAId = (int)$db->lastInsertId();

    $insUser->execute(['User B Other', $userBEmail, password_hash($pwd, PASSWORD_DEFAULT)]);
    $userBId = (int)$db->lastInsertId();

    // Đăng nhập User A & User B
    $la = $userAClient->request($baseUrl . '?page=login');
    $userAClient->request($baseUrl . '?page=login-post', 'POST', [
        'email'      => $userAEmail,
        'password'   => $pwd,
        'csrf_token' => $userAClient->extractCsrf($la['body']),
    ]);
    $dashInit = $userAClient->request($baseUrl . '?page=dashboard');
    $csrfA = $userAClient->extractCsrf($dashInit['body']);

    $lb = $userBClient->request($baseUrl . '?page=login');
    $userBClient->request($baseUrl . '?page=login-post', 'POST', [
        'email'      => $userBEmail,
        'password'   => $pwd,
        'csrf_token' => $userBClient->extractCsrf($lb['body']),
    ]);
    $dashB = $userBClient->request($baseUrl . '?page=dashboard');
    $csrfB = $userBClient->extractCsrf($dashB['body']);

    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));

    // Tạo cho User A:
    // - 6 việc đã hoàn thành hôm nay (5 tasks + 1 event)
    // - 2 việc chưa hoàn thành hôm nay (1 task + 1 event) -> tổng 6/8
    // - 1 việc của ngày hôm qua đã hoàn thành hôm qua (KHÔNG được hiện)
    $insTask = $db->prepare("
        INSERT INTO tasks (user_id, title, priority, status, is_completed, progress, due_date, created_at, updated_at)
        VALUES (?, ?, 'medium', ?, ?, ?, ?, ?, ?)
    ");

    $completedTitles = [
        'Học JavaScript',
        'Làm bài tập PHP',
        'Đọc tài liệu dự án',
        'Tập thể dục',
        'Ôn tập tiếng Anh',
    ];
    foreach ($completedTitles as $t) {
        $insTask->execute([$userAId, $t, 'completed', 1, 100, $today, "{$today} 08:00:00", "{$today} 10:15:00"]);
    }

    // 1 sự kiện đã hoàn thành hôm nay -> thành 6/8
    $insEvent = $db->prepare("
        INSERT INTO events (user_id, title, start_time, end_time, priority, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, 'medium', ?, ?, ?)
    ");
    $insEvent->execute([$userAId, 'Hoàn thành báo cáo', "{$today} 09:00:00", "{$today} 10:00:00", 'completed', "{$today} 08:00:00", "{$today} 10:30:00"]);

    // 2 việc chưa hoàn thành hôm nay (1 task + 1 event)
    $insTask->execute([$userAId, 'Việc chưa xong hôm nay', 'pending', 0, 0, $today, "{$today} 08:00:00", "{$today} 08:00:00"]);
    $pendingTaskId = (int)$db->lastInsertId();

    $insEvent->execute([$userAId, 'Lịch chưa xong hôm nay', "{$today} 16:00:00", "{$today} 17:00:00", 'pending', "{$today} 08:00:00", "{$today} 08:00:00"]);
    $pendingEventId = (int)$db->lastInsertId();

    // 1 việc của ngày hôm qua đã hoàn thành hôm qua (KHÔNG được hiển thị)
    $insTask->execute([$userAId, 'Việc hoàn thành hôm qua', 'completed', 1, 100, $yesterday, "{$yesterday} 08:00:00", "{$yesterday} 18:00:00"]);

    // 1 việc đã hoàn thành hôm nay của User B (KHÔNG được hiển thị ở User A)
    $insTask->execute([$userBId, 'Bí mật hoàn thành của User B', 'completed', 1, 100, $today, "{$today} 08:00:00", "{$today} 11:00:00"]);

    // 1. Kiểm tra HTML Dashboard có thanh 6/8 clickable và Modal đủ 6 công việc
    $dashPage = $userAClient->request($baseUrl . '?page=dashboard');
    $html = $dashPage['body'];
    checkDashTest(
        '1. Dashboard hiển thị thanh thống kê 6/8 clickable và Modal "Công việc đã hoàn thành hôm nay"',
        $dashPage['code'] === 200
            && str_contains($html, 'id="todayProgressBarWrap"')
            && str_contains($html, 'is-clickable')
            && str_contains($html, 'id="completedTodayModal"')
            && str_contains($html, 'Công việc đã hoàn thành hôm nay')
            && str_contains($html, '<strong id="todayDoneCount">6</strong>/<span id="todayTotalCount">8</span>')
            && str_contains($html, 'Học JavaScript')
            && str_contains($html, 'Hoàn thành báo cáo')
            && !str_contains($html, 'Việc hoàn thành hôm qua')
            && !str_contains($html, 'Bí mật hoàn thành của User B')
    );

    // 2. Kiểm tra API api-dashboard-completed-today trả đúng 6 mục hôm nay, không có mục chưa xong / hôm qua / User B
    $apiRes1 = $userAClient->request($baseUrl . '?page=api-dashboard-completed-today');
    $apiJson1 = json_decode($apiRes1['body'], true);
    $itemTitles1 = array_map(fn($x) => $x['title'], $apiJson1['items'] ?? []);
    checkDashTest(
        '2. API api-dashboard-completed-today trả đúng 6/8 công việc của User A hôm nay',
        $apiRes1['code'] === 200
            && ($apiJson1['progress']['done'] ?? -1) === 6
            && ($apiJson1['progress']['total'] ?? -1) === 8
            && count($itemTitles1) === 6
            && !in_array('Việc chưa xong hôm nay', $itemTitles1, true)
            && !in_array('Việc hoàn thành hôm qua', $itemTitles1, true)
            && !in_array('Bí mật hoàn thành của User B', $itemTitles1, true)
    );

    // 3. Đánh dấu thêm 1 công việc hoàn thành -> số liệu & danh sách cập nhật thành 7/8
    $markRes = $userAClient->request($baseUrl . '?page=api-task-status', 'POST', json_encode([
        'id'         => $pendingTaskId,
        'status'     => 'completed',
        'csrf_token' => $csrfA,
    ]));
    $apiRes2 = $userAClient->request($baseUrl . '?page=api-dashboard-completed-today');
    $apiJson2 = json_decode($apiRes2['body'], true);
    $itemTitles2 = array_map(fn($x) => $x['title'], $apiJson2['items'] ?? []);
    checkDashTest(
        '3. Đánh dấu thêm 1 việc hoàn thành -> thống kê và danh sách cập nhật thành 7/8',
        !empty(json_decode($markRes['body'], true)['success'])
            && ($apiJson2['progress']['done'] ?? -1) === 7
            && ($apiJson2['progress']['total'] ?? -1) === 8
            && count($itemTitles2) === 7
            && in_array('Việc chưa xong hôm nay', $itemTitles2, true)
    );

    // 4. Bỏ hoàn thành 1 công việc -> số liệu & danh sách giảm về 6/8
    $unmarkRes = $userAClient->request($baseUrl . '?page=api-task-status', 'POST', json_encode([
        'id'         => $pendingTaskId,
        'status'     => 'pending',
        'csrf_token' => $csrfA,
    ]));
    $apiRes3 = $userAClient->request($baseUrl . '?page=api-dashboard-completed-today');
    $apiJson3 = json_decode($apiRes3['body'], true);
    $itemTitles3 = array_map(fn($x) => $x['title'], $apiJson3['items'] ?? []);
    checkDashTest(
        '4. Bỏ hoàn thành 1 công việc -> thống kê và danh sách giảm tương ứng về 6/8',
        !empty(json_decode($unmarkRes['body'], true)['success'])
            && ($apiJson3['progress']['done'] ?? -1) === 6
            && ($apiJson3['progress']['total'] ?? -1) === 8
            && count($itemTitles3) === 6
            && !in_array('Việc chưa xong hôm nay', $itemTitles3, true)
    );

    // 5. Kiểm tra User B chỉ thấy đúng 1/1 của User B, không thấy gì của User A
    $apiResB = $userBClient->request($baseUrl . '?page=api-dashboard-completed-today');
    $apiJsonB = json_decode($apiResB['body'], true);
    $itemTitlesB = array_map(fn($x) => $x['title'], $apiJsonB['items'] ?? []);
    checkDashTest(
        '5. Cô lập dữ liệu User B chỉ thấy việc của User B (1/1), không thấy của User A',
        ($apiJsonB['progress']['done'] ?? -1) === 1
            && count($itemTitlesB) === 1
            && in_array('Bí mật hoàn thành của User B', $itemTitlesB, true)
            && !in_array('Học JavaScript', $itemTitlesB, true)
    );
} finally {
    if ($userAId > 0) {
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$userAId]);
    }
    if ($userBId > 0) {
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$userBId]);
    }
}

echo "\n====================================================\n";
echo "TỔNG KẾT DASHBOARD COMPLETED MODAL: {$passCount} PASSED / {$failCount} FAILED\n";
echo "====================================================\n";
exit($failCount > 0 ? 1 : 0);
