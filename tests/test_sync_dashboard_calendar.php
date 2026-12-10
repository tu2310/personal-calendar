<?php
/**
 * E2E Test Suite cho:
 * 1) Thống kê Dashboard chính xác theo phạm vi ngày hôm nay (không lẫn việc ngày trước/tương lai)
 * 2) Đồng bộ trạng thái hoàn thành hai chiều Dashboard <-> Calendar + Bảo mật CSRF & user_id
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../app/Core/Database.php';

$baseUrl = $argv[1] ?? 'http://127.0.0.1:8080/index.php';
$passCount = 0;
$failCount = 0;

function checkSyncTest(string $label, bool $cond, string $detail = ''): void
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

class SyncHttpClient
{
    private string $cookieFile;

    public function __construct()
    {
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'pc_sync_');
    }

    public function __destruct()
    {
        @unlink($this->cookieFile);
    }

    public function request(string $url, string $method = 'GET', $body = null, array $extraHeaders = []): array
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_COOKIEJAR, $this->cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $this->cookieFile);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $headers = $extraHeaders;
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
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $headerBlock = $raw !== false ? substr($raw, 0, $headerSize) : '';
        $bodyStr = $raw !== false ? substr($raw, $headerSize) : '';

        return [
            'status'  => $status,
            'headers' => $headerBlock,
            'body'    => $bodyStr,
            'json'    => json_decode($bodyStr, true),
        ];
    }
}

function extractCsrfFromHtml(string $html): ?string
{
    if (preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/i', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/value="([a-f0-9]+)"\s+name="csrf_token"/i', $html, $m)) {
        return $m[1];
    }
    if (preg_match('/<meta\s+name="csrf-token"\s+content="([a-f0-9]+)"/i', $html, $m)) {
        return $m[1];
    }
    return null;
}

function createAndLoginUser(PDO $pdo, SyncHttpClient $client, string $baseUrl, string $name, string $email, string $pass): array
{
    $ins = $pdo->prepare("INSERT INTO users (name, email, password, role, status, created_at) VALUES (?, ?, ?, 'user', 'active', NOW())");
    $ins->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
    $userId = (int)$pdo->lastInsertId();

    $loginPage = $client->request("{$baseUrl}?page=login");
    $loginCsrf = extractCsrfFromHtml($loginPage['body']);
    if ($loginCsrf) {
        $client->request("{$baseUrl}?page=login-post", 'POST', [
            'csrf_token' => $loginCsrf,
            'email'      => $email,
            'password'   => $pass,
        ]);
    }
    $dash = $client->request("{$baseUrl}?page=dashboard");
    return [$userId, extractCsrfFromHtml($dash['body'])];
}

$pdo = Database::getConnection();
$runId = bin2hex(random_bytes(4));
$emailA = "sync_a_{$runId}@example.com";
$emailB = "sync_b_{$runId}@example.com";
$pass = 'SyncTest@12345';
$userAId = null;
$userBId = null;

try {
    echo "\n=== E2E TEST SUITE: THỐNG KÊ HÔM NAY & ĐỒNG BỘ DASHBOARD <-> CALENDAR ===\n";

    $clientA = new SyncHttpClient();
    [$userAId, $csrfA] = createAndLoginUser($pdo, $clientA, $baseUrl, "Sync User A {$runId}", $emailA, $pass);

    $clientB = new SyncHttpClient();
    [$userBId, $csrfB] = createAndLoginUser($pdo, $clientB, $baseUrl, "Sync User B {$runId}", $emailB, $pass);

    checkSyncTest('Khởi tạo User A & User B hợp lệ', $userAId > 0 && $userBId > 0 && !empty($csrfA) && !empty($csrfB));
    if ($userAId <= 0 || $userBId <= 0 || empty($csrfA) || empty($csrfB)) {
        throw new RuntimeException('Cannot initialize test users.');
    }

    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $tomorrow = date('Y-m-d', strtotime('+1 day'));

    // Tạo đúng 3 việc/lịch cho hôm nay của User A:
    // - 2 Events hôm nay (dùng để kiểm tra đồng bộ Dashboard <-> Calendar)
    // - 1 Task hôm nay
    // Cộng thêm dữ liệu nhiễu: 1 Task hoàn thành hôm qua (updated_at = NOW()), 1 Task chưa hoàn thành hôm qua, 1 Event ngày mai
    $resEv1 = $clientA->request("{$baseUrl}?page=api-event-save", 'POST', json_encode([
        'csrf_token'  => $csrfA,
        'title'       => "SYNC Event 1 {$runId}",
        'start_time'  => "{$today} 09:00:00",
        'end_time'    => "{$today} 10:00:00",
        'priority'    => 'medium',
        'status'      => 'pending',
    ]));
    $resEv2 = $clientA->request("{$baseUrl}?page=api-event-save", 'POST', json_encode([
        'csrf_token'  => $csrfA,
        'title'       => "SYNC Event 2 {$runId}",
        'start_time'  => "{$today} 14:00:00",
        'end_time'    => "{$today} 15:00:00",
        'priority'    => 'high',
        'status'      => 'pending',
    ]));
    $resEvTomorrow = $clientA->request("{$baseUrl}?page=api-event-save", 'POST', json_encode([
        'csrf_token'  => $csrfA,
        'title'       => "SYNC Future Event {$runId}",
        'start_time'  => "{$tomorrow} 10:00:00",
        'end_time'    => "{$tomorrow} 11:00:00",
        'priority'    => 'low',
        'status'      => 'completed',
    ]));

    $evStmt = $pdo->prepare("SELECT id FROM events WHERE user_id = :u AND title = :t LIMIT 1");
    $evStmt->execute(['u' => $userAId, 't' => "SYNC Event 1 {$runId}"]);
    $ev1Id = (int)$evStmt->fetchColumn();
    $evStmt->execute(['u' => $userAId, 't' => "SYNC Event 2 {$runId}"]);
    $ev2Id = (int)$evStmt->fetchColumn();

    $resTaskToday = $clientA->request("{$baseUrl}?page=api-task-save", 'POST', [
        'csrf_token' => $csrfA,
        'title'      => "SYNC Task Today {$runId}",
        'due_date'   => $today,
        'priority'   => 'medium',
    ]);
    $taskStmt = $pdo->prepare("SELECT id FROM tasks WHERE user_id = :u AND title = :t LIMIT 1");
    $taskStmt->execute(['u' => $userAId, 't' => "SYNC Task Today {$runId}"]);
    $taskTodayId = (int)($resTaskToday['json']['id'] ?? $taskStmt->fetchColumn());

    // Chèn task ngày hôm qua đã hoàn thành hôm nay + task ngày hôm qua quá hạn (dữ liệu lịch sử)
    $insTask = $pdo->prepare("
        INSERT INTO tasks (user_id, title, priority, status, is_completed, progress, due_date, created_at, updated_at)
        VALUES (:u, :t, 'medium', :st, :ic, :pr, :dd, NOW(), NOW())
    ");
    $insTask->execute([
        'u' => $userAId,
        't' => "SYNC Task Yesterday Completed {$runId}",
        'st' => 'completed',
        'ic' => 1,
        'pr' => 100,
        'dd' => $yesterday,
    ]);
    $insTask->execute([
        'u' => $userAId,
        't' => "SYNC Task Yesterday Overdue {$runId}",
        'st' => 'pending',
        'ic' => 0,
        'pr' => 0,
        'dd' => $yesterday,
    ]);

    checkSyncTest('Tạo đủ 3 mục hôm nay + dữ liệu hôm qua/ngày mai', $ev1Id > 0 && $ev2Id > 0 && $taskTodayId > 0);

    // Case 1 & 2: Dashboard có 3 việc hôm nay, chưa xong việc nào => 0/3 (dù có task hôm qua đã xong)
    $dash0 = $clientA->request("{$baseUrl}?page=dashboard");
    $api0 = $clientA->request("{$baseUrl}?page=api-dashboard-completed-today");
    checkSyncTest(
        'Case 1 & 2: Dashboard SSR & API hiển thị đúng 0/3 (không tính việc ngày hôm qua/tương lai)',
        $api0['status'] === 200
        && ($api0['json']['progress']['done'] ?? -1) === 0
        && ($api0['json']['progress']['total'] ?? -1) === 3
        && count($api0['json']['items'] ?? []) === 0
        && str_contains($dash0['body'], 'id="todayDoneCount">0</strong>/<span id="todayTotalCount">3</span>')
        && !str_contains($dash0['body'], "SYNC Task Yesterday Overdue {$runId}")
        && !str_contains($dash0['body'], "SYNC Future Event {$runId}"),
        'progress=' . json_encode($api0['json']['progress'] ?? [])
    );
    checkSyncTest(
        'Header Cache-Control: no-store bật trên API completed-today',
        stripos($api0['headers'], 'no-store') !== false
    );

    // Case 3 & 7: Tích hoàn thành Event 1 tại Dashboard => 1/3 + Calendar phản ánh status=completed
    $toggleEv1Done = $clientA->request("{$baseUrl}?page=api-event-save", 'POST', [
        'id'         => $ev1Id,
        'status'     => 'completed',
        'csrf_token' => $csrfA,
        '_partial'   => 'status',
    ], ["X-CSRF-TOKEN: {$csrfA}"]);
    $api1 = $clientA->request("{$baseUrl}?page=api-dashboard-completed-today");
    $cal1 = $clientA->request("{$baseUrl}?page=api-events&start={$today}T00:00:00&end={$tomorrow}T23:59:59");
    $calEv1 = array_values(array_filter($cal1['json'] ?? [], fn($e) => (int)($e['id'] ?? 0) === $ev1Id));

    checkSyncTest(
        'Case 3: Hoàn thành 1 việc trên Dashboard => thống kê cập nhật 1/3 (33%)',
        ($toggleEv1Done['json']['success'] ?? false) === true
        && ($api1['json']['progress']['done'] ?? -1) === 1
        && ($api1['json']['progress']['total'] ?? -1) === 3
        && ($api1['json']['progress']['percent'] ?? -1) === 33
        && count($api1['json']['items'] ?? []) === 1
    );
    checkSyncTest(
        'Case 7: Tích hoàn thành tại Dashboard => Calendar API trả đúng status=completed + Cache-Control no-store',
        count($calEv1) === 1
        && (($calEv1[0]['extendedProps']['status'] ?? '') === 'completed')
        && stripos($cal1['headers'], 'no-store') !== false,
        json_encode($calEv1)
    );

    // Case 4, 5, 6: Hoàn thành thêm Event 2 và Task Today => 3/3, modal chỉ chứa 3 việc hôm nay, loại việc hôm qua
    $clientA->request("{$baseUrl}?page=api-event-save", 'POST', [
        'id'         => $ev2Id,
        'status'     => 'completed',
        'csrf_token' => $csrfA,
        '_partial'   => 'status',
    ], ["X-CSRF-TOKEN: {$csrfA}"]);
    $clientA->request("{$baseUrl}?page=api-task-status", 'POST', json_encode([
        'id'         => $taskTodayId,
        'status'     => 'completed',
        'csrf_token' => $csrfA,
    ]), ["X-CSRF-TOKEN: {$csrfA}"]);

    $api3 = $clientA->request("{$baseUrl}?page=api-dashboard-completed-today");
    $modalTitles = array_map(fn($it) => $it['title'] ?? '', $api3['json']['items'] ?? []);
    checkSyncTest(
        'Case 4 & 5: Hoàn thành cả 3 việc => thống kê 3/3 (100%) và Modal khớp 3 mục',
        ($api3['json']['progress']['done'] ?? -1) === 3
        && ($api3['json']['progress']['total'] ?? -1) === 3
        && ($api3['json']['progress']['percent'] ?? -1) === 100
        && count($modalTitles) === 3,
        json_encode($modalTitles, JSON_UNESCAPED_UNICODE)
    );
    checkSyncTest(
        'Case 6: Công việc ngày hôm qua đã hoàn thành KHÔNG xuất hiện trong danh sách hoàn thành hôm nay',
        !in_array("SYNC Task Yesterday Completed {$runId}", $modalTitles, true)
        && !in_array("SYNC Future Event {$runId}", $modalTitles, true)
    );

    // Case 8: Bỏ tích tại Dashboard (Event 1 -> pending) => Calendar API & Dashboard API cập nhật ngay
    $clientA->request("{$baseUrl}?page=api-event-save", 'POST', [
        'id'         => $ev1Id,
        'status'     => 'pending',
        'csrf_token' => $csrfA,
        '_partial'   => 'status',
    ], ["X-CSRF-TOKEN: {$csrfA}"]);
    $calUncheck = $clientA->request("{$baseUrl}?page=api-events&start={$today}T00:00:00&end={$tomorrow}T23:59:59");
    $calEv1Uncheck = array_values(array_filter($calUncheck['json'] ?? [], fn($e) => (int)($e['id'] ?? 0) === $ev1Id));
    $apiAfterUncheck = $clientA->request("{$baseUrl}?page=api-dashboard-completed-today");

    checkSyncTest(
        'Case 8: Bỏ tích Event 1 tại Dashboard => Calendar API & Dashboard API phản ánh pending & 2/3',
        (($calEv1Uncheck[0]['extendedProps']['status'] ?? '') === 'pending')
        && ($apiAfterUncheck['json']['progress']['done'] ?? -1) === 2
        && ($apiAfterUncheck['json']['progress']['total'] ?? -1) === 3
    );

    // Case 9: Tích hoàn thành từ Calendar (Event 1 -> completed via eventModal full save) => Dashboard cập nhật 3/3
    $fromCalDone = $clientA->request("{$baseUrl}?page=api-event-save", 'POST', json_encode([
        'id'         => $ev1Id,
        'csrf_token' => $csrfA,
        'title'      => "SYNC Event 1 {$runId}",
        'start_time' => "{$today} 09:00:00",
        'end_time'   => "{$today} 10:00:00",
        'priority'   => 'medium',
        'status'     => 'completed',
    ]));
    $dashAfterCalDone = $clientA->request("{$baseUrl}?page=dashboard");
    $apiAfterCalDone = $clientA->request("{$baseUrl}?page=api-dashboard-completed-today");
    checkSyncTest(
        'Case 9: Tích hoàn thành Event 1 từ Calendar => Dashboard SSR & API cập nhật 3/3',
        ($fromCalDone['json']['success'] ?? false) === true
        && ($apiAfterCalDone['json']['progress']['done'] ?? -1) === 3
        && str_contains($dashAfterCalDone['body'], 'id="todayDoneCount">3</strong>/<span id="todayTotalCount">3</span>')
    );

    // Case 10: Bỏ tích Event 2 từ Calendar (_partial=status -> pending) => Dashboard cập nhật 2/3 & hiển thị lại Event 2
    $fromCalPending = $clientA->request("{$baseUrl}?page=api-event-save", 'POST', [
        'id'         => $ev2Id,
        'status'     => 'pending',
        'csrf_token' => $csrfA,
        '_partial'   => 'status',
    ], ["X-CSRF-TOKEN: {$csrfA}"]);
    $dashAfterCalPending = $clientA->request("{$baseUrl}?page=dashboard");
    $apiAfterCalPending = $clientA->request("{$baseUrl}?page=api-dashboard-completed-today");
    checkSyncTest(
        'Case 10: Bỏ hoàn thành Event 2 tại Calendar => Dashboard giảm về 2/3 và hiển thị lại mục chưa xong',
        ($fromCalPending['json']['success'] ?? false) === true
        && ($apiAfterCalPending['json']['progress']['done'] ?? -1) === 2
        && str_contains($dashAfterCalPending['body'], 'id="todayDoneCount">2</strong>/<span id="todayTotalCount">3</span>')
        && str_contains($dashAfterCalPending['body'], "SYNC Event 2 {$runId}")
    );

    // Case 11: Tải lại trang Calendar & kiểm tra HTML + DB đồng nhất
    $calPage = $clientA->request("{$baseUrl}?page=calendar");
    $calReloadJson = $clientA->request("{$baseUrl}?page=api-events&start={$today}T00:00:00&end={$tomorrow}T23:59:59");
    $ev1Reload = array_values(array_filter($calReloadJson['json'] ?? [], fn($e) => (int)($e['id'] ?? 0) === $ev1Id));
    $ev2Reload = array_values(array_filter($calReloadJson['json'] ?? [], fn($e) => (int)($e['id'] ?? 0) === $ev2Id));
    checkSyncTest(
        'Case 11: Tải lại trang Calendar & Dashboard giữ nguyên đúng trạng thái DB + render đủ UI trạng thái Calendar',
        $calPage['status'] === 200
        && str_contains($calPage['body'], 'id="eventStatus"')
        && str_contains($calPage['body'], 'id="detailStatusBadge"')
        && str_contains($calPage['body'], 'id="btnDetailToggleStatus"')
        && (($ev1Reload[0]['extendedProps']['status'] ?? '') === 'completed')
        && (($ev2Reload[0]['extendedProps']['status'] ?? '') === 'pending')
    );

    // Case 12: Cross-user isolation + CSRF rejection + không đếm trùng
    $idorRes = $clientB->request("{$baseUrl}?page=api-event-save", 'POST', [
        'id'         => $ev2Id,
        'status'     => 'completed',
        'csrf_token' => $csrfB,
        '_partial'   => 'status',
    ], ["X-CSRF-TOKEN: {$csrfB}"]);
    $badCsrfRes = $clientA->request("{$baseUrl}?page=api-event-save", 'POST', [
        'id'         => $ev2Id,
        'status'     => 'completed',
        'csrf_token' => 'invalid_csrf_token_000',
        '_partial'   => 'status',
    ], ["X-CSRF-TOKEN: invalid_csrf_token_000"]);
    $apiB = $clientB->request("{$baseUrl}?page=api-dashboard-completed-today");

    $dbEv2Stmt = $pdo->prepare("SELECT status FROM events WHERE id = :id");
    $dbEv2Stmt->execute(['id' => $ev2Id]);
    $dbEv2Status = $dbEv2Stmt->fetchColumn();

    checkSyncTest(
        'Case 12: Chặn IDOR user_id khác, chặn CSRF sai & User B có 0/0 độc lập hoàn toàn',
        ($idorRes['status'] === 404 || ($idorRes['json']['success'] ?? true) === false)
        && $badCsrfRes['status'] === 403
        && $dbEv2Status === 'pending'
        && ($apiB['json']['progress']['total'] ?? -1) === 0
        && ($apiB['json']['progress']['done'] ?? -1) === 0
    );

    // =========================================================================
    // Cases 13-15: Lịch lặp lại (Weekly / Daily / Monthly) chỉ hoàn thành đúng ngày được chọn
    // =========================================================================
    $dayPlus1 = date('Y-m-d', strtotime('+1 day'));
    $dayPlus2 = date('Y-m-d', strtotime('+2 days'));
    $dayPlus7 = date('Y-m-d', strtotime('+7 days'));
    $dayPlus14 = date('Y-m-d', strtotime('+14 days'));
    $monthPlus1Start = date('Y-m-01', strtotime('+1 month'));
    $monthPlus1End = date('Y-m-t', strtotime('+1 month'));

    $clientA->request("{$baseUrl}?page=api-event-save", 'POST', json_encode([
        'csrf_token'  => $csrfA,
        'title'       => "SYNC Weekly Run {$runId}",
        'start_time'  => "{$today} 06:00:00",
        'end_time'    => "{$today} 07:00:00",
        'repeat_type' => 'weekly',
        'priority'    => 'medium',
        'status'      => 'pending',
    ]));
    $clientA->request("{$baseUrl}?page=api-event-save", 'POST', json_encode([
        'csrf_token'  => $csrfA,
        'title'       => "SYNC Daily Habit {$runId}",
        'start_time'  => "{$today} 07:00:00",
        'end_time'    => "{$today} 07:30:00",
        'repeat_type' => 'daily',
        'priority'    => 'medium',
        'status'      => 'pending',
    ]));
    $clientA->request("{$baseUrl}?page=api-event-save", 'POST', json_encode([
        'csrf_token'  => $csrfA,
        'title'       => "SYNC Monthly Sync {$runId}",
        'start_time'  => "{$today} 08:00:00",
        'end_time'    => "{$today} 09:00:00",
        'repeat_type' => 'monthly',
        'priority'    => 'medium',
        'status'      => 'pending',
    ]));

    $evStmt->execute(['u' => $userAId, 't' => "SYNC Weekly Run {$runId}"]);
    $weeklyId = (int)$evStmt->fetchColumn();
    $evStmt->execute(['u' => $userAId, 't' => "SYNC Daily Habit {$runId}"]);
    $dailyId = (int)$evStmt->fetchColumn();
    $evStmt->execute(['u' => $userAId, 't' => "SYNC Monthly Sync {$runId}"]);
    $monthlyId = (int)$evStmt->fetchColumn();

    $findByParentAndDate = function (array $events, int $parentId, string $occDate): ?array {
        foreach ($events as $ev) {
            if ((int)($ev['extendedProps']['parent_id'] ?? 0) === $parentId && ($ev['extendedProps']['occurrence_date'] ?? '') === $occDate) {
                return $ev;
            }
        }
        return null;
    };

    // Case 13 (Weekly): Hoàn thành hôm nay ($today) -> +7d & +14d phải pending; hoàn thành riêng +7d -> hôm nay & +7d completed, +14d pending; bỏ hôm nay -> +7d vẫn completed
    $clientA->request("{$baseUrl}?page=api-event-save", 'POST', [
        'id'              => $weeklyId,
        'status'          => 'completed',
        'occurrence_date' => $today,
        'csrf_token'      => $csrfA,
        '_partial'        => 'status',
    ], ["X-CSRF-TOKEN: {$csrfA}"]);
    $calWeekly1 = $clientA->request("{$baseUrl}?page=api-events&start={$today}T00:00:00&end={$dayPlus14}T23:59:59");
    $wToday1 = $findByParentAndDate($calWeekly1['json'] ?? [], $weeklyId, $today);
    $wPlus7_1 = $findByParentAndDate($calWeekly1['json'] ?? [], $weeklyId, $dayPlus7);
    $wPlus14_1 = $findByParentAndDate($calWeekly1['json'] ?? [], $weeklyId, $dayPlus14);

    // Tích +7d qua Calendar dạng _recur_YYYYMMDD
    $recurId7 = $weeklyId . '_recur_' . str_replace('-', '', $dayPlus7);
    $clientA->request("{$baseUrl}?page=api-event-save", 'POST', [
        'id'         => $recurId7,
        'status'     => 'completed',
        'csrf_token' => $csrfA,
        '_partial'   => 'status',
    ], ["X-CSRF-TOKEN: {$csrfA}"]);
    // Bỏ hoàn thành hôm nay ($today)
    $clientA->request("{$baseUrl}?page=api-event-save", 'POST', [
        'id'              => $weeklyId,
        'status'          => 'pending',
        'occurrence_date' => $today,
        'csrf_token'      => $csrfA,
        '_partial'        => 'status',
    ], ["X-CSRF-TOKEN: {$csrfA}"]);
    $calWeekly2 = $clientA->request("{$baseUrl}?page=api-events&start={$today}T00:00:00&end={$dayPlus14}T23:59:59");
    $wToday2 = $findByParentAndDate($calWeekly2['json'] ?? [], $weeklyId, $today);
    $wPlus7_2 = $findByParentAndDate($calWeekly2['json'] ?? [], $weeklyId, $dayPlus7);
    $wPlus14_2 = $findByParentAndDate($calWeekly2['json'] ?? [], $weeklyId, $dayPlus14);
    $detailW7 = $clientA->request("{$baseUrl}?page=api-event-detail&id={$weeklyId}&occurrence_date={$dayPlus7}");

    checkSyncTest(
        'Case 13 (Lặp theo tuần): Chỉ ngày được tích mới hoàn thành, các tuần khác độc lập hoàn toàn',
        $weeklyId > 0
        && ($wToday1['extendedProps']['status'] ?? '') === 'completed'
        && ($wPlus7_1['extendedProps']['status'] ?? '') === 'pending'
        && ($wPlus14_1['extendedProps']['status'] ?? '') === 'pending'
        && ($wToday2['extendedProps']['status'] ?? '') === 'pending'
        && ($wPlus7_2['extendedProps']['status'] ?? '') === 'completed'
        && ($wPlus14_2['extendedProps']['status'] ?? '') === 'pending'
        && (($detailW7['json']['data']['status'] ?? '') === 'completed')
    );

    // Case 14 (Daily): Hoàn thành hôm nay ($today) và +2d -> +1d phải giữ pending
    $clientA->request("{$baseUrl}?page=api-event-save", 'POST', [
        'id'              => $dailyId,
        'status'          => 'completed',
        'occurrence_date' => $today,
        'csrf_token'      => $csrfA,
        '_partial'        => 'status',
    ], ["X-CSRF-TOKEN: {$csrfA}"]);
    $clientA->request("{$baseUrl}?page=api-event-save", 'POST', json_encode([
        'id'              => $dailyId,
        'occurrence_date' => $dayPlus2,
        'csrf_token'      => $csrfA,
        'title'           => "SYNC Daily Habit {$runId}",
        'start_time'      => "{$today} 07:00:00",
        'end_time'        => "{$today} 07:30:00",
        'repeat_type'     => 'daily',
        'priority'        => 'medium',
        'status'          => 'completed',
    ]));
    $calDaily = $clientA->request("{$baseUrl}?page=api-events&start={$today}T00:00:00&end={$dayPlus2}T23:59:59");
    $d0 = $findByParentAndDate($calDaily['json'] ?? [], $dailyId, $today);
    $d1 = $findByParentAndDate($calDaily['json'] ?? [], $dailyId, $dayPlus1);
    $d2 = $findByParentAndDate($calDaily['json'] ?? [], $dailyId, $dayPlus2);
    checkSyncTest(
        'Case 14 (Lặp theo ngày): Hoàn thành hôm nay & ngày +2 không làm ngày +1 thành hoàn thành',
        $dailyId > 0
        && ($d0['extendedProps']['status'] ?? '') === 'completed'
        && ($d1['extendedProps']['status'] ?? '') === 'pending'
        && ($d2['extendedProps']['status'] ?? '') === 'completed'
    );

    // Case 15 (Monthly): Hoàn thành hôm nay ($today) -> tháng sau vẫn pending, Dashboard hiển thị đúng hoàn thành hôm nay
    $clientA->request("{$baseUrl}?page=api-event-save", 'POST', [
        'id'              => $monthlyId,
        'status'          => 'completed',
        'occurrence_date' => $today,
        'csrf_token'      => $csrfA,
        '_partial'        => 'status',
    ], ["X-CSRF-TOKEN: {$csrfA}"]);
    $calMonthly = $clientA->request("{$baseUrl}?page=api-events&start={$today}T00:00:00&end={$monthPlus1End}T23:59:59");
    $mToday = $findByParentAndDate($calMonthly['json'] ?? [], $monthlyId, $today);
    $mFuture = array_values(array_filter(
        $calMonthly['json'] ?? [],
        fn($ev) => (int)($ev['extendedProps']['parent_id'] ?? 0) === $monthlyId && ($ev['extendedProps']['occurrence_date'] ?? '') > $today
    ));
    checkSyncTest(
        'Case 15 (Lặp theo tháng): Hoàn thành hôm nay không đánh dấu hoàn thành các tháng sau',
        $monthlyId > 0
        && ($mToday['extendedProps']['status'] ?? '') === 'completed'
        && count($mFuture) >= 1
        && ($mFuture[0]['extendedProps']['status'] ?? '') === 'pending'
    );
} finally {
    foreach ([$userAId, $userBId] as $uid) {
        if ($uid) {
            $pdo->prepare("DELETE FROM event_occurrence_completions WHERE user_id = :u")->execute(['u' => $uid]);
            $pdo->prepare("DELETE FROM notifications WHERE user_id = :u")->execute(['u' => $uid]);
            $pdo->prepare("DELETE FROM tasks WHERE user_id = :u")->execute(['u' => $uid]);
            $pdo->prepare("DELETE FROM events WHERE user_id = :u")->execute(['u' => $uid]);
            $pdo->prepare("DELETE FROM users WHERE id = :u")->execute(['u' => $uid]);
        }
    }
}

echo "\nSummary: {$passCount} passed, {$failCount} failed\n";
exit($failCount > 0 ? 1 : 0);
