<?php
/**
 * E2E Test Suite cho tính năng Nâng cấp Chia sẻ lịch:
 * - Chia sẻ 1 sự kiện cụ thể (se_...)
 * - Chia sẻ toàn bộ lịch trong 1 ngày (sd_...)
 * - Đồng bộ dữ liệu live từ MySQL (sửa/thêm/xóa)
 * - Thu hồi, tạo lại link, chống IDOR, chống giả mạo URL/token, bảo toàn quyền chỉ xem
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../app/Core/Database.php';

$baseUrl = $argv[1] ?? 'http://127.0.0.1:8080/index.php';
$passCount = 0;
$failCount = 0;

function checkShareTest(string $label, bool $cond, string $detail = ''): void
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

class ShareHttpClient
{
    private string $cookieFile;

    public function __construct()
    {
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'pc_scoped_share_');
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
echo "KIỂM THỬ E2E CHIA SẺ SỰ KIỆN & CHIA SẺ THEO NGÀY\n";
echo "====================================================\n\n";

$db = Database::getConnection();
$ownerClient = new ShareHttpClient();
$attackerClient = new ShareHttpClient();
$guestClient = new ShareHttpClient(); // Chưa đăng nhập

$ownerEmail = 'share_owner_' . time() . '@example.com';
$attackerEmail = 'share_other_' . time() . '@example.com';
$pwd = 'SharePass@123';

$ownerId = 0;
$attackerId = 0;

try {
    // Tạo 2 tài khoản (chủ sở hữu + tài khoản khác để kiểm tra IDOR)
    $ins = $db->prepare("INSERT INTO users (name, email, password, role, status, created_at) VALUES (?, ?, ?, 'user', 'active', NOW())");
    $ins->execute(['Chủ Lịch E2E', $ownerEmail, password_hash($pwd, PASSWORD_DEFAULT)]);
    $ownerId = (int)$db->lastInsertId();

    $ins->execute(['Người Dùng Khác', $attackerEmail, password_hash($pwd, PASSWORD_DEFAULT)]);
    $attackerId = (int)$db->lastInsertId();

    // Đăng nhập Owner
    $l1 = $ownerClient->request($baseUrl . '?page=login');
    $ownerClient->request($baseUrl . '?page=login-post', 'POST', [
        'email'      => $ownerEmail,
        'password'   => $pwd,
        'csrf_token' => $ownerClient->extractCsrf($l1['body']),
    ]);
    $ownerDash = $ownerClient->request($baseUrl . '?page=dashboard');
    $ownerCsrf = $ownerClient->extractCsrf($ownerDash['body']);
    checkShareTest('1. Chủ sở hữu đăng nhập & có CSRF token', $ownerDash['code'] === 200 && $ownerCsrf !== '');

    // Đăng nhập Attacker
    $l2 = $attackerClient->request($baseUrl . '?page=login');
    $attackerClient->request($baseUrl . '?page=login-post', 'POST', [
        'email'      => $attackerEmail,
        'password'   => $pwd,
        'csrf_token' => $attackerClient->extractCsrf($l2['body']),
    ]);
    $attackerDash = $attackerClient->request($baseUrl . '?page=dashboard');
    $attackerCsrf = $attackerClient->extractCsrf($attackerDash['body']);

    // Tạo dữ liệu lịch cho ngày 2026-12-10 (4 sự kiện) + ngày khác 2026-12-11 (1 sự kiện riêng tư)
    $targetDay = '2026-12-10';
    $otherDay = '2026-12-11';

    $createEv = function (array $payload) use ($ownerClient, $baseUrl, $ownerCsrf): int {
        $payload['csrf_token'] = $ownerCsrf;
        $r = $ownerClient->request($baseUrl . '?page=api-event-save', 'POST', json_encode($payload));
        $j = json_decode($r['body'], true);
        return (int)($j['id'] ?? 0);
    };

    $evMainId = $createEv([
        'title'       => 'Học võ',
        'description' => 'Tập luyện đối kháng nâng cao',
        'location'    => 'Trung tâm võ thuật',
        'start_time'  => "{$targetDay} 14:00:00",
        'end_time'    => "{$targetDay} 16:00:00",
        'priority'    => 'high',
    ]);
    $evDay2Id = $createEv([
        'title'      => 'Họp buổi sáng',
        'location'   => 'Phòng A1',
        'start_time' => "{$targetDay} 08:30:00",
        'end_time'   => "{$targetDay} 09:30:00",
    ]);
    $evDay3Id = $createEv([
        'title'      => 'Ăn trưa đối tác',
        'start_time' => "{$targetDay} 12:00:00",
        'end_time'   => "{$targetDay} 13:00:00",
    ]);
    $evDay4Id = $createEv([
        'title'      => 'Đọc sách buổi tối',
        'start_time' => "{$targetDay} 20:00:00",
        'end_time'   => "{$targetDay} 21:00:00",
    ]);
    $evOtherDayId = $createEv([
        'title'       => 'Bí mật ngày khác 11/12',
        'description' => 'Không được lộ trên link ngày 10/12 hay link sự kiện Học võ',
        'start_time'  => "{$otherDay} 10:00:00",
        'end_time'    => "{$otherDay} 11:00:00",
    ]);

    checkShareTest(
        '2. Tạo đủ 4 sự kiện ngày 10/12 và 1 sự kiện ngày 11/12',
        $evMainId > 0 && $evDay2Id > 0 && $evDay3Id > 0 && $evDay4Id > 0 && $evOtherDayId > 0
    );

    // =========================================================================
    // CHỨC NĂNG 1: CHIA SẺ 1 SỰ KIỆN CỤ THỂ
    // =========================================================================
    $resShareEvent = $ownerClient->request($baseUrl . '?page=api-share-link-create', 'POST', json_encode([
        'share_type' => 'event',
        'event_id'   => $evMainId,
        'csrf_token' => $ownerCsrf,
    ]));
    $jsonShareEvent = json_decode($resShareEvent['body'], true);
    $eventLinkId = (int)($jsonShareEvent['link']['id'] ?? 0);
    $eventToken = (string)($jsonShareEvent['link']['token'] ?? '');
    $eventShareUrl = (string)($jsonShareEvent['share_url'] ?? '');

    checkShareTest(
        '3. Tạo link chia sẻ 1 sự kiện dùng token CSPRNG (se_...)',
        $resShareEvent['code'] === 200
            && $eventLinkId > 0
            && preg_match('/^se_[a-f0-9]{32}$/', $eventToken) === 1
            && $eventToken !== 'se_' . $evMainId
    );

    // Guest (chưa đăng nhập) mở link chia sẻ sự kiện
    $guestEventView = $guestClient->request($baseUrl . '?page=public-calendar&token=' . urlencode($eventToken));
    checkShareTest(
        '4. Người nhận chưa đăng nhập mở link sự kiện thành công, chỉ thấy "Học võ" và KHÔNG thấy sự kiện khác / Sidebar',
        $guestEventView['code'] === 200
            && str_contains($guestEventView['body'], 'Học võ')
            && str_contains($guestEventView['body'], 'Trung tâm võ thuật')
            && str_contains($guestEventView['body'], '14:00 – 16:00')
            && !str_contains($guestEventView['body'], 'Họp buổi sáng')
            && !str_contains($guestEventView['body'], 'Bí mật ngày khác 11/12')
            && !str_contains($guestEventView['body'], 'Quản trị viên')
            && !str_contains($guestEventView['body'], 'eventModal')
    );

    // Thử giả mạo URL parameter (&id=, &event_id=, &date=) trên link sự kiện
    $tamperEventView = $guestClient->request($baseUrl . '?page=public-calendar&token=' . urlencode($eventToken) . '&id=' . $evOtherDayId . '&event_id=' . $evOtherDayId . '&date=' . $otherDay);
    checkShareTest(
        '5. Giả mạo tham số id/event_id/date trên URL không làm lộ sự kiện khác',
        $tamperEventView['code'] === 200
            && str_contains($tamperEventView['body'], 'Học võ')
            && !str_contains($tamperEventView['body'], 'Bí mật ngày khác 11/12')
    );

    // =========================================================================
    // CHỨC NĂNG 2: CHIA SẺ TOÀN BỘ LỊCH TRONG 1 NGÀY
    // =========================================================================
    $resShareDay = $ownerClient->request($baseUrl . '?page=api-share-link-create', 'POST', json_encode([
        'share_type' => 'day',
        'share_date' => $targetDay,
        'csrf_token' => $ownerCsrf,
    ]));
    $jsonShareDay = json_decode($resShareDay['body'], true);
    $dayLinkId = (int)($jsonShareDay['link']['id'] ?? 0);
    $dayToken = (string)($jsonShareDay['link']['token'] ?? '');

    checkShareTest(
        '6. Tạo link chia sẻ theo ngày dùng token CSPRNG (sd_...)',
        $resShareDay['code'] === 200
            && $dayLinkId > 0
            && preg_match('/^sd_[a-f0-9]{32}$/', $dayToken) === 1
    );

    $guestDayView = $guestClient->request($baseUrl . '?page=public-calendar&token=' . urlencode($dayToken));
    checkShareTest(
        '7. Người nhận mở link ngày 10/12 thấy đủ 4 sự kiện ngày 10/12 và KHÔNG thấy sự kiện ngày 11/12',
        $guestDayView['code'] === 200
            && str_contains($guestDayView['body'], 'Học võ')
            && str_contains($guestDayView['body'], 'Họp buổi sáng')
            && str_contains($guestDayView['body'], 'Ăn trưa đối tác')
            && str_contains($guestDayView['body'], 'Đọc sách buổi tối')
            && str_contains($guestDayView['body'], '4 sự kiện')
            && !str_contains($guestDayView['body'], 'Bí mật ngày khác 11/12')
    );

    // =========================================================================
    // ĐỒNG BỘ DỮ LIỆU LIVE (SỬA / THÊM / XÓA)
    // =========================================================================
    $editEv = $ownerClient->request($baseUrl . '?page=api-event-save', 'POST', json_encode([
        'id'         => $evMainId,
        'title'      => 'Học võ Karatedo (Đã cập nhật)',
        'location'   => 'Nhà thi đấu quận',
        'start_time' => "{$targetDay} 15:00:00",
        'end_time'   => "{$targetDay} 17:00:00",
        'csrf_token' => $ownerCsrf,
    ]));
    $editJson = json_decode($editEv['body'], true);
    checkShareTest('8. Chủ sở hữu sửa sự kiện gốc thành công', !empty($editJson['success']));

    $evDay5Id = $createEv([
        'title'      => 'Sự kiện mới thêm trong ngày 10/12',
        'start_time' => "{$targetDay} 21:30:00",
        'end_time'   => "{$targetDay} 22:00:00",
    ]);

    $guestEventAfterEdit = $guestClient->request($baseUrl . '?page=public-calendar&token=' . urlencode($eventToken));
    checkShareTest(
        '9. Link chia sẻ 1 sự kiện tự đồng bộ nội dung mới ngay lập tức',
        $guestEventAfterEdit['code'] === 200
            && str_contains($guestEventAfterEdit['body'], 'Học võ Karatedo (Đã cập nhật)')
            && str_contains($guestEventAfterEdit['body'], 'Nhà thi đấu quận')
            && str_contains($guestEventAfterEdit['body'], '15:00 – 17:00')
    );

    $guestDayAfterAdd = $guestClient->request($baseUrl . '?page=public-calendar&token=' . urlencode($dayToken));
    checkShareTest(
        '10. Link chia sẻ theo ngày tự đồng bộ sự kiện sửa và sự kiện mới thêm trong ngày (5 sự kiện)',
        $guestDayAfterAdd['code'] === 200
            && str_contains($guestDayAfterAdd['body'], 'Học võ Karatedo (Đã cập nhật)')
            && str_contains($guestDayAfterAdd['body'], 'Sự kiện mới thêm trong ngày 10/12')
            && str_contains($guestDayAfterAdd['body'], '5 sự kiện')
    );

    // Xóa sự kiện gốc -> link 1 sự kiện phải báo không còn khả dụng
    $delEv = $ownerClient->request($baseUrl . '?page=api-event-delete', 'POST', json_encode([
        'id'         => $evMainId,
        'csrf_token' => $ownerCsrf,
    ]));
    $guestDeletedEventView = $guestClient->request($baseUrl . '?page=public-calendar&token=' . urlencode($eventToken));
    checkShareTest(
        '11. Khi chủ sở hữu xóa sự kiện gốc -> link sự kiện báo "Đường dẫn chia sẻ không còn khả dụng" (HTTP 404)',
        !empty(json_decode($delEv['body'], true)['success'])
            && $guestDeletedEventView['code'] === 404
            && str_contains($guestDeletedEventView['body'], 'Đường dẫn chia sẻ không còn khả dụng')
    );

    // =========================================================================
    // THU HỒI & TẠO LẠI LINK & CHỐNG IDOR / CHỐNG GHI TRÁI PHÉP
    // =========================================================================
    // Tạo lại link ngày -> token cũ chết ngay, token mới sống
    $regenRes = $ownerClient->request($baseUrl . '?page=api-share-link-regenerate', 'POST', json_encode([
        'id'         => $dayLinkId,
        'csrf_token' => $ownerCsrf,
    ]));
    $regenJson = json_decode($regenRes['body'], true);
    $newDayToken = (string)($regenJson['link']['token'] ?? '');

    $oldDayView = $guestClient->request($baseUrl . '?page=public-calendar&token=' . urlencode($dayToken));
    $newDayView = $guestClient->request($baseUrl . '?page=public-calendar&token=' . urlencode($newDayToken));
    checkShareTest(
        '12. Tạo lại link mới: link cũ mất hiệu lực (404), link mới xem được bình thường',
        $newDayToken !== '' && $newDayToken !== $dayToken
            && $oldDayView['code'] === 404
            && $newDayView['code'] === 200
            && str_contains($newDayView['body'], 'Họp buổi sáng')
    );

    // Thu hồi link ngày -> truy cập lập tức báo không còn khả dụng
    $revokeRes = $ownerClient->request($baseUrl . '?page=api-share-link-revoke', 'POST', json_encode([
        'id'         => $dayLinkId,
        'csrf_token' => $ownerCsrf,
    ]));
    $revokedView = $guestClient->request($baseUrl . '?page=public-calendar&token=' . urlencode($newDayToken));
    checkShareTest(
        '13. Thu hồi link: link bị chặn ngay lập tức (HTTP 404 + thông báo không còn khả dụng)',
        !empty(json_decode($revokeRes['body'], true)['success'])
            && $revokedView['code'] === 404
            && str_contains($revokedView['body'], 'Đường dẫn chia sẻ không còn khả dụng')
    );

    // Truy cập bằng token không hợp lệ
    $badTok1 = $guestClient->request($baseUrl . '?page=public-calendar&token=se_00000000000000000000000000000000');
    $badTok2 = $guestClient->request($baseUrl . '?page=public-calendar&token=123');
    checkShareTest(
        '14. Truy cập bằng token sai hoặc giả bị từ chối (HTTP 404)',
        $badTok1['code'] === 404 && str_contains($badTok1['body'], 'Đường dẫn chia sẻ không còn khả dụng')
            && $badTok2['code'] === 404
    );

    // Khách chưa đăng nhập KHÔNG thể thêm/sửa/xóa hoặc vào Dashboard
    $guestTryDash = $guestClient->request($baseUrl . '?page=dashboard');
    $guestTrySave = $guestClient->request($baseUrl . '?page=api-event-save', 'POST', json_encode([
        'title'      => 'Hack Event',
        'start_time' => '2026-12-10 10:00:00',
        'end_time'   => '2026-12-10 11:00:00',
    ]));
    checkShareTest(
        '15. Khách không đăng nhập bị chặn khỏi Dashboard (302) và API ghi (401)',
        $guestTryDash['code'] === 302 && str_contains($guestTryDash['headers'], 'page=login')
            && $guestTrySave['code'] === 401
    );

    // Chống IDOR: Người dùng khác KHÔNG thể tạo link cho sự kiện của Owner hoặc thu hồi link của Owner
    $idorCreate = $attackerClient->request($baseUrl . '?page=api-share-link-create', 'POST', json_encode([
        'share_type' => 'event',
        'event_id'   => $evDay2Id,
        'csrf_token' => $attackerCsrf,
    ]));
    $idorRevoke = $attackerClient->request($baseUrl . '?page=api-share-link-revoke', 'POST', json_encode([
        'id'         => $dayLinkId,
        'csrf_token' => $attackerCsrf,
    ]));
    checkShareTest(
        '16. Chống IDOR: Tài khoản khác KHÔNG thể tạo hoặc thu hồi link chia sẻ của chủ sở hữu',
        $idorCreate['code'] === 404 && $idorRevoke['code'] === 404
    );

    // Kiểm tra trang Quản lý chia sẻ (?page=share) hiển thị danh sách link đã tạo + nút Xóa tất cả
    $shareMgmtPage = $ownerClient->request($baseUrl . '?page=share');
    checkShareTest(
        '17. Trang Quản lý Chia sẻ lịch hiển thị danh sách đường dẫn và nút Xóa tất cả (đã bỏ input ngày & nút Chia sẻ ngày này)',
        $shareMgmtPage['code'] === 200
            && str_contains($shareMgmtPage['body'], 'Đường dẫn chia sẻ sự kiện')
            && str_contains($shareMgmtPage['body'], 'Lịch ngày 10/12/2026')
            && str_contains($shareMgmtPage['body'], 'Đã thu hồi')
            && str_contains($shareMgmtPage['body'], 'id="btnDeleteAllScopedLinks"')
            && !str_contains($shareMgmtPage['body'], 'id="sharePageDayInput"')
            && !str_contains($shareMgmtPage['body'], 'id="btnCreateDayShareFromPage"')
    );

    // Kiểm tra trang Lịch có nút "Chia sẻ ngày này" và modal có nút "Chia sẻ lịch này"
    $calPage = $ownerClient->request($baseUrl . '?page=calendar');
    checkShareTest(
        '18. Trang Lịch có nút "Chia sẻ ngày này" và Modal Chi tiết có nút "Chia sẻ lịch này"',
        $calPage['code'] === 200
            && str_contains($calPage['body'], 'id="calBtnShareDay"')
            && str_contains($calPage['body'], 'id="btnDetailShareEvent"')
            && str_contains($calPage['body'], 'id="shareLinkModal"')
    );

    // Kiểm tra nút Xóa tất cả xóa toàn bộ link chia sẻ của Owner và không đụng dữ liệu người khác
    $attackerLinkRes = $attackerClient->request($baseUrl . '?page=api-share-link-create', 'POST', json_encode([
        'share_type' => 'day',
        'share_date' => $targetDay,
        'csrf_token' => $attackerCsrf,
    ]));
    $attackerLinkId = (int)(json_decode($attackerLinkRes['body'], true)['link']['id'] ?? 0);

    $delAllRes = $ownerClient->request($baseUrl . '?page=api-share-link-delete-all', 'POST', json_encode([
        'csrf_token' => $ownerCsrf,
    ]));
    $delAllJson = json_decode($delAllRes['body'], true);

    $ownerRemaining = (int)$db->query("SELECT COUNT(*) FROM share_links WHERE user_id = {$ownerId}")->fetchColumn();
    $attackerRemaining = (int)$db->query("SELECT COUNT(*) FROM share_links WHERE user_id = {$attackerId}")->fetchColumn();
    checkShareTest(
        '19. API Xóa tất cả xóa sạch link của Owner và giữ nguyên link của user khác',
        $delAllRes['code'] === 200
            && !empty($delAllJson['success'])
            && ($delAllJson['deleted_count'] ?? 0) >= 2
            && $ownerRemaining === 0
            && $attackerLinkId > 0
            && $attackerRemaining === 1
    );
} finally {
    if ($ownerId > 0) {
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$ownerId]);
    }
    if ($attackerId > 0) {
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$attackerId]);
    }
}

echo "\n====================================================\n";
echo "TỔNG KẾT SCOPED SHARE E2E: {$passCount} PASSED / {$failCount} FAILED\n";
echo "====================================================\n";
exit($failCount > 0 ? 1 : 0);
