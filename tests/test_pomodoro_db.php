<?php
/**
 * Test Suite kiểm thử tính năng Pomodoro lưu CSDL MySQL (Giai đoạn 4.1 - Tab 2)
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Core/Auth.php';
require_once __DIR__ . '/../app/Models/PomodoroSession.php';
require_once __DIR__ . '/../app/Controllers/PomodoroController.php';

$db = Database::getConnection();

echo "====================================================\n";
echo "BẮT ĐẦU KIỂM THỬ POMODORO LƯU CSDL MYSQL (PHASE 4.1)\n";
echo "====================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertTest(string $name, bool $condition, string $detail = ''): void
{
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo " [PASS] $name\n";
    } else {
        $failCount++;
        echo " [FAIL] $name" . ($detail !== '' ? ": $detail" : '') . "\n";
    }
}

$user1Id = 1;
$user2Id = 6;
$_SESSION['user'] = ['id' => $user1Id, 'name' => 'Test User', 'email' => 'test@example.com'];

$pomoModel = new PomodoroSession();
$createdIds = [];

// 1. Lấy thống kê ban đầu
$beforeSummary = $pomoModel->getTodaySummary($user1Id);
$beforeCycles = $beforeSummary['cycles'];
$beforeMinutes = $beforeSummary['total_minutes'];

// 2. Lưu phiên focus 25 phút
$focusId = $pomoModel->create($user1Id, 25, 'focus');
if ($focusId > 0) $createdIds[] = $focusId;
assertTest("1.1 Lưu phiên tập trung 25 phút (ID: $focusId)", $focusId > 0);

$focusRow = $pomoModel->findById($focusId, $user1Id);
assertTest("1.2 Đọc lại phiên vừa lưu khớp mode='focus' và duration_minutes=25",
    $focusRow !== null && $focusRow['mode'] === 'focus' && (int)$focusRow['duration_minutes'] === 25);

// 3. Lưu phiên nghỉ ngắn 5 phút (không được cộng vào vòng tập trung)
$breakId = $pomoModel->create($user1Id, 5, 'short_break');
if ($breakId > 0) $createdIds[] = $breakId;
assertTest("1.3 Lưu phiên nghỉ ngắn 5 phút (ID: $breakId)", $breakId > 0);

// 4. Lưu phiên 'work' -> chuẩn hóa thành 'focus'
$workId = $pomoModel->create($user1Id, 30, 'work');
if ($workId > 0) $createdIds[] = $workId;
$workRow = $pomoModel->findById($workId, $user1Id);
assertTest("1.4 Chuẩn hóa mode='work' thành 'focus'", $workRow !== null && $workRow['mode'] === 'focus');

// 5. Kiểm tra thống kê hôm nay (tăng đúng +2 vòng, +55 phút, bỏ qua short_break)
$afterSummary = $pomoModel->getTodaySummary($user1Id);
assertTest("2.1 Tổng số vòng tập trung hôm nay tăng đúng +2 (từ $beforeCycles -> {$afterSummary['cycles']})",
    $afterSummary['cycles'] === ($beforeCycles + 2));
assertTest("2.2 Tổng số phút tập trung hôm nay tăng đúng +55 phút (từ $beforeMinutes -> {$afterSummary['total_minutes']})",
    $afterSummary['total_minutes'] === ($beforeMinutes + 55));

// 6. Kiểm tra danh sách lịch sử gần đây
$recent = $pomoModel->getRecentSessions($user1Id, 10);
$foundFocus = false;
$foundBreak = false;
foreach ($recent as $r) {
    if ((int)$r['id'] === $focusId) $foundFocus = true;
    if ((int)$r['id'] === $breakId) $foundBreak = true;
}
assertTest("3.1 Lịch sử phiên gần đây chứa đầy đủ các phiên vừa tạo", $foundFocus && $foundBreak);

// 7. Kiểm tra bảo mật IDOR: User 2 không thể đọc hoặc xóa phiên của User 1
$user2Read = $pomoModel->findById($focusId, $user2Id);
assertTest("4.1 IDOR: User 2 KHÔNG THỂ đọc phiên của User 1", $user2Read === null);

$user2Delete = $pomoModel->delete($focusId, $user2Id);
$stillExists = $pomoModel->findById($focusId, $user1Id);
assertTest("4.2 IDOR: User 2 KHÔNG THỂ xóa phiên của User 1", !$user2Delete && $stillExists !== null);

// 8. Kiểm tra Controller index()
$ctrl = new PomodoroController();
$ctrlData = $ctrl->index();
assertTest("5.1 PomodoroController::index() trả về đầy đủ summary, allTime, pomoCycles, sessions, csrf_token",
    isset($ctrlData['summary'], $ctrlData['allTime'], $ctrlData['pomoCycles'], $ctrlData['sessions'], $ctrlData['csrf_token']));

// 9. Xóa dọn dẹp dữ liệu test và kiểm tra hoàn tác thống kê
foreach ($createdIds as $cid) {
    $pomoModel->delete($cid, $user1Id);
}
$finalSummary = $pomoModel->getTodaySummary($user1Id);
assertTest("6.1 Xóa dữ liệu test khôi phục chính xác thống kê ban đầu",
    $finalSummary['cycles'] === $beforeCycles && $finalSummary['total_minutes'] === $beforeMinutes);

echo "\n====================================================\n";
echo "TỔNG KẾT: {$passCount} PASSED / {$failCount} FAILED\n";
echo "====================================================\n";
exit($failCount > 0 ? 1 : 0);
