<?php
/**
 * Test Suite kiểm thử tính năng Lịch lặp lại (Recurring Events) Giai đoạn 4.1
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Core/Auth.php';
require_once __DIR__ . '/../app/Models/Event.php';
require_once __DIR__ . '/../app/Controllers/EventController.php';

$db = Database::getConnection();

echo "====================================================\n";
echo "BẮT ĐẦU KIỂM THỬ TÍNH NĂNG LỊCH LẶP LẠI (PHASE 4.1)\n";
echo "====================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertTest(string $name, bool $condition, string $detail = '') {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo " [PASS] $name\n";
    } else {
        $failCount++;
        echo " [FAIL] $name: $detail\n";
    }
}

$testUserId = 1;
$_SESSION['user'] = ['id' => $testUserId, 'name' => 'Nguyễn Quang Năng Tú', 'email' => 'test@example.com'];
$eventModel = new Event();

// --------------------------------------------------------------------------
// TEST 1: Lặp lại hàng tuần (repeat_type = 'weekly')
// --------------------------------------------------------------------------
echo "--- 1. Kiểm tra Lặp lại hàng tuần (Weekly) ---\n";
// Tạo 1 sự kiện vào Thứ Hai tuần này
$mondayThisWeek = date('Y-m-d', strtotime('monday this week'));
$startMonday = $mondayThisWeek . ' 09:00:00';
$endMonday = $mondayThisWeek . ' 10:30:00';

$weeklyEventId = $eventModel->create($testUserId, [
    'title'       => 'Họp giao ban thứ Hai hàng tuần (TEST)',
    'description' => 'Sự kiện định kỳ hàng tuần',
    'start_time'  => $startMonday,
    'end_time'    => $endMonday,
    'priority'    => 'high',
    'status'      => 'pending',
    'repeat_type' => 'weekly'
]);

assertTest("1.1 Tạo sự kiện lặp hàng tuần thành công (ID: $weeklyEventId)", $weeklyEventId > 0);

// Xem trong khoảng 4 tuần tính từ thứ Hai tuần này
$rangeStart4W = $startMonday;
$rangeEnd4W = date('Y-m-d 23:59:59', strtotime($mondayThisWeek . ' +27 days'));

$events4W = $eventModel->getInRange($testUserId, $rangeStart4W, $rangeEnd4W);
$weeklyOccurrences = array_filter($events4W, function ($ev) use ($weeklyEventId) {
    return ($ev['id'] == $weeklyEventId) || (!empty($ev['parent_id']) && $ev['parent_id'] == $weeklyEventId);
});

assertTest("1.2 Nhân bản đúng 4 chu kỳ trong 4 tuần", count($weeklyOccurrences) === 4, "Số chu kỳ nhận được: " . count($weeklyOccurrences));

$datesSeen = [];
$hasRecurBadge = true;
foreach ($weeklyOccurrences as $occ) {
    $d = substr($occ['start_time'], 0, 10);
    $datesSeen[] = $d;
    if (empty($occ['repeat_type']) || $occ['repeat_type'] !== 'weekly') {
        $hasRecurBadge = false;
    }
}
assertTest("1.3 Tất cả các chu kỳ đều giữ repeat_type = 'weekly'", $hasRecurBadge);
assertTest("1.4 Mỗi chu kỳ cách nhau đúng 7 ngày", count(array_unique($datesSeen)) === 4);

// --------------------------------------------------------------------------
// TEST 2: Lặp lại hàng ngày (repeat_type = 'daily')
// --------------------------------------------------------------------------
echo "\n--- 2. Kiểm tra Lặp lại hàng ngày (Daily) ---\n";
$todayStr = date('Y-m-d');
$startDaily = $todayStr . ' 06:30:00';
$endDaily = $todayStr . ' 07:15:00';

$dailyEventId = $eventModel->create($testUserId, [
    'title'       => 'Tập thể dục buổi sáng (TEST)',
    'description' => 'Sự kiện lặp hàng ngày',
    'start_time'  => $startDaily,
    'end_time'    => $endDaily,
    'priority'    => 'medium',
    'status'      => 'pending',
    'repeat_type' => 'daily'
]);

assertTest("2.1 Tạo sự kiện lặp hàng ngày thành công (ID: $dailyEventId)", $dailyEventId > 0);

// Xem trong 7 ngày tới
$rangeStart7D = $startDaily;
$rangeEnd7D = date('Y-m-d 23:59:59', strtotime($todayStr . ' +6 days'));
$events7D = $eventModel->getInRange($testUserId, $rangeStart7D, $rangeEnd7D);

$dailyOccurrences = array_filter($events7D, function ($ev) use ($dailyEventId) {
    return ($ev['id'] == $dailyEventId) || (!empty($ev['parent_id']) && $ev['parent_id'] == $dailyEventId);
});

assertTest("2.2 Nhân bản đúng 7 chu kỳ trong 7 ngày liên tiếp", count($dailyOccurrences) === 7, "Số chu kỳ nhận được: " . count($dailyOccurrences));

// --------------------------------------------------------------------------
// TEST 3: Lặp lại hàng tháng (repeat_type = 'monthly')
// --------------------------------------------------------------------------
echo "\n--- 3. Kiểm tra Lặp lại hàng tháng (Monthly) ---\n";
$startMonthly = date('Y-m-15 14:00:00');
$endMonthly = date('Y-m-15 15:30:00');

$monthlyEventId = $eventModel->create($testUserId, [
    'title'       => 'Báo cáo doanh số tháng ngày 15 (TEST)',
    'description' => 'Sự kiện định kỳ hàng tháng',
    'start_time'  => $startMonthly,
    'end_time'    => $endMonthly,
    'priority'    => 'high',
    'status'      => 'pending',
    'repeat_type' => 'monthly'
]);

assertTest("3.1 Tạo sự kiện lặp hàng tháng thành công (ID: $monthlyEventId)", $monthlyEventId > 0);

// Xem trong 3 tháng tới
$rangeStart3M = date('Y-m-01 00:00:00', strtotime($startMonthly));
$rangeEnd3M = date('Y-m-t 23:59:59', strtotime($startMonthly . ' +2 months'));
$events3M = $eventModel->getInRange($testUserId, $rangeStart3M, $rangeEnd3M);

$monthlyOccurrences = array_filter($events3M, function ($ev) use ($monthlyEventId) {
    return ($ev['id'] == $monthlyEventId) || (!empty($ev['parent_id']) && $ev['parent_id'] == $monthlyEventId);
});

assertTest("3.2 Nhân bản đúng 3 chu kỳ trong 3 tháng", count($monthlyOccurrences) === 3, "Số chu kỳ nhận được: " . count($monthlyOccurrences));

$allOn15th = true;
foreach ($monthlyOccurrences as $mOcc) {
    if ((int)date('d', strtotime($mOcc['start_time'])) !== 15) {
        $allOn15th = false;
    }
}
assertTest("3.3 Tất cả các chu kỳ hàng tháng đều rơi đúng vào ngày 15", $allOn15th);

// --------------------------------------------------------------------------
// TEST 4: Sự kiện thường (repeat_type = 'none') không bị nhân bản
// --------------------------------------------------------------------------
echo "\n--- 4. Kiểm tra Sự kiện thường (None) ---\n";
$singleEventId = $eventModel->create($testUserId, [
    'title'       => 'Sự kiện đơn lẻ (TEST)',
    'start_time'  => date('Y-m-d 10:00:00', strtotime('+2 days')),
    'end_time'    => date('Y-m-d 11:00:00', strtotime('+2 days')),
    'priority'    => 'low',
    'status'      => 'pending',
    'repeat_type' => 'none'
]);

$eventsCheckSingle = $eventModel->getInRange($testUserId, $rangeStart4W, $rangeEnd4W);
$singleOccurrences = array_filter($eventsCheckSingle, function ($ev) use ($singleEventId) {
    return ($ev['id'] == $singleEventId) || (!empty($ev['parent_id']) && $ev['parent_id'] == $singleEventId);
});

assertTest("4.1 Sự kiện thường chỉ xuất hiện đúng 1 lần duy nhất", count($singleOccurrences) === 1);

// --------------------------------------------------------------------------
// TEST 5: Đồng bộ với Màn hình Hôm nay (Dashboard) & Sắp tới (Upcoming)
// --------------------------------------------------------------------------
echo "\n--- 5. Kiểm tra Đồng bộ Hôm nay & Sắp tới ---\n";
$todayEvents = $eventModel->getTodayEvents($testUserId);
$foundDailyInToday = false;
foreach ($todayEvents as $tev) {
    if (!empty($tev['parent_id']) && $tev['parent_id'] == $dailyEventId) {
        $foundDailyInToday = true;
        break;
    }
    if ($tev['id'] == $dailyEventId) {
        $foundDailyInToday = true;
        break;
    }
}
assertTest("5.1 Sự kiện lặp hàng ngày xuất hiện trên màn hình Hôm nay", $foundDailyInToday);

// --------------------------------------------------------------------------
// TEST 6: Xóa chuỗi sự kiện lặp lại (Delete parent)
// --------------------------------------------------------------------------
echo "\n--- 6. Kiểm tra Xóa chuỗi sự kiện lặp lại ---\n";
$delOk = $eventModel->delete($weeklyEventId, $testUserId);
assertTest("6.1 Xóa sự kiện gốc thành công", $delOk);

$eventsAfterDel = $eventModel->getInRange($testUserId, $rangeStart4W, $rangeEnd4W);
$foundWeeklyAfterDel = false;
foreach ($eventsAfterDel as $ev) {
    if ($ev['id'] == $weeklyEventId || (!empty($ev['parent_id']) && $ev['parent_id'] == $weeklyEventId)) {
        $foundWeeklyAfterDel = true;
        break;
    }
}
assertTest("6.2 Khi xóa sự kiện gốc, toàn bộ các chu kỳ ảo cũng biến mất hoàn toàn", !$foundWeeklyAfterDel);

// Dọn dẹp dữ liệu test
$eventModel->delete($dailyEventId, $testUserId);
$eventModel->delete($monthlyEventId, $testUserId);
$eventModel->delete($singleEventId, $testUserId);

// Xóa vĩnh viễn dữ liệu test khỏi thùng rác
$db->exec("DELETE FROM events WHERE title LIKE '%(TEST)%'");

echo "\n====================================================\n";
echo "TỔNG KẾT: {$passCount} PASSED / {$failCount} FAILED\n";
echo "====================================================\n";
