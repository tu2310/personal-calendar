<?php
/**
 * Test Suite kiểm thử toàn diện tính năng Link chia sẻ công khai & Quản lý chia sẻ (Giai đoạn 4.1 - Tab 3)
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Core/Auth.php';
require_once __DIR__ . '/../app/Models/Share.php';
require_once __DIR__ . '/../app/Controllers/ShareController.php';

echo "====================================================\n";
echo "BẮT ĐẦU KIỂM THỬ PUBLIC CALENDAR & CHIA SẺ (PHASE 4.1)\n";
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
        echo " [FAIL] $name" . ($detail !== '' ? ": $detail\n" : "\n");
    }
}

$user1Id = 1;
$user2Id = 6;
$_SESSION['user'] = ['id' => $user1Id, 'name' => 'Test User', 'email' => 'test@example.com'];

$shareModel = new Share();

// 1. Lấy hoặc tạo public token bảo mật cho user 1
$pub1 = $shareModel->getOrCreatePublicShare($user1Id);
assertTest("1.1 Tạo public token hợp lệ cho User 1 (định dạng pc_ + 32 hex)",
    !empty($pub1['token']) && preg_match('/^pc_[a-f0-9]{32}$/', $pub1['token']) === 1);

// Kiểm tra không dùng MD5 dễ đoán của user_id
$predictableToken = 'pc_' . substr(md5((string)$user1Id), 0, 16);
assertTest("1.2 Token ngẫu nhiên CSPRNG, không dùng md5(user_id) dễ đoán",
    $pub1['token'] !== $predictableToken);

// 2. Tra cứu public share đang bật
$found1 = $shareModel->findActivePublicByToken($pub1['token']);
assertTest("2.1 Tra cứu công khai theo token thành công và chỉ lộ owner_name, không lộ mật khẩu/email",
    $found1 !== null
    && (int)$found1['user_id'] === $user1Id
    && !empty($found1['owner_name'])
    && !array_key_exists('password', $found1)
    && !array_key_exists('email', $found1));

// 3. Từ chối token sai / SQLi / chuỗi rỗng
assertTest("2.2 Từ chối token sai hoặc chuỗi SQL injection",
    $shareModel->findActivePublicByToken("' OR 1=1 --") === null
    && $shareModel->findActivePublicByToken('pc_00000000000000000000000000000000') === null
    && $shareModel->findActivePublicByToken('') === null);

// 4. Tắt chế độ công khai & chế độ ẩn chi tiết (Busy-only)
$disabledState = $shareModel->updatePublicSettings($user1Id, false, false);
assertTest("3.1 Tắt is_enabled=0 và show_details=0 thành công",
    $disabledState['is_enabled'] === false && $disabledState['show_details'] === false);
assertTest("3.2 Khi đã tắt chia sẻ, khách truy cập token cũ bị chặn (null)",
    $shareModel->findActivePublicByToken($pub1['token']) === null);

// Bật lại is_enabled=1, show_details=1
$reEnabledState = $shareModel->updatePublicSettings($user1Id, true, true);
assertTest("3.3 Bật lại chia sẻ công khai thành công",
    $reEnabledState['is_enabled'] === true && $shareModel->findActivePublicByToken($pub1['token']) !== null);

// 5. Đổi link mới (Rotate Token) vô hiệu hóa link cũ
$oldToken = $reEnabledState['token'];
$rotated = $shareModel->regeneratePublicToken($user1Id);
assertTest("4.1 Đổi token mới khác token cũ",
    !empty($rotated['token']) && $rotated['token'] !== $oldToken && preg_match('/^pc_[a-f0-9]{32}$/', $rotated['token']) === 1);
assertTest("4.2 Token cũ lập tức hết hiệu lực sau khi đổi link mới",
    $shareModel->findActivePublicByToken($oldToken) === null);
assertTest("4.3 Token mới hoạt động bình thường",
    $shareModel->findActivePublicByToken($rotated['token']) !== null);

// 6. Quản lý cộng tác viên (shares table) + IDOR
$testEmail = 'qa_collab_' . time() . '@example.com';
$addRes = $shareModel->addOrUpdateCollaborator($user1Id, $testEmail, 'view');
$collabId = (int)($addRes['record']['id'] ?? 0);
assertTest("5.1 Thêm cộng tác viên qua email vào bảng shares (ID: $collabId)",
    $addRes['action'] === 'created' && $collabId > 0 && $addRes['record']['role'] === 'view');

$updRes = $shareModel->addOrUpdateCollaborator($user1Id, $testEmail, 'edit');
$collabToken = (string)($updRes['record']['access_token'] ?? '');
assertTest("5.2 Cập nhật cộng tác viên trùng email (truyền 'edit') vẫn bị ép cứng sang 'view' và giữ access_token sc_",
    $updRes['action'] === 'updated'
    && (int)$updRes['record']['id'] === $collabId
    && $updRes['record']['role'] === 'view'
    && preg_match('/^sc_[a-f0-9]{32}$/', $collabToken) === 1
    && $collabToken === (string)($addRes['record']['access_token'] ?? ''));

$byToken = $shareModel->findCollaboratorByToken($collabToken);
assertTest("5.2b Tra cứu cộng tác viên theo token trả về đúng owner_id và ép cứng role='view' (read-only)",
    $byToken !== null && (int)$byToken['owner_id'] === $user1Id && $byToken['role'] === 'view');

// IDOR check: User 2 không được đọc hoặc thu hồi cộng tác viên của User 1
assertTest("5.3 IDOR: User 2 KHÔNG THỂ đọc bản ghi chia sẻ của User 1",
    $shareModel->findCollaboratorById($collabId, $user2Id) === null);
assertTest("5.4 IDOR: User 2 KHÔNG THỂ thu hồi quyền chia sẻ của User 1",
    !$shareModel->revokeCollaborator($collabId, $user2Id) && $shareModel->findCollaboratorById($collabId, $user1Id) !== null);

// Dọn dẹp cộng tác viên test
$revokeOk = $shareModel->revokeCollaborator($collabId, $user1Id);
assertTest("5.5 User 1 thu hồi quyền cộng tác viên test thành công và token bị vô hiệu hóa",
    $revokeOk && $shareModel->findCollaboratorById($collabId, $user1Id) === null && $shareModel->findCollaboratorByToken($collabToken) === null);

// 7. Kiểm tra ShareController::index()
$ctrlData = (new ShareController())->index();
assertTest("6.1 ShareController::index() trả về publicShare, shareUrl, shares, csrf_token",
    isset($ctrlData['publicShare'], $ctrlData['shareUrl'], $ctrlData['shares'], $ctrlData['csrf_token'])
    && str_contains($ctrlData['shareUrl'], 'page=public-calendar&token=' . $rotated['token']));

echo "\n====================================================\n";
echo "TỔNG KẾT: {$passCount} PASSED / {$failCount} FAILED\n";
echo "====================================================\n";
exit($failCount > 0 ? 1 : 0);
