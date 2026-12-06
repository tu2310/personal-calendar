<?php
/**
 * E2E HTTP Test Suite cho phân quyền Admin & User Management
 * Chạy khi server dev đang lắng nghe tại http://127.0.0.1:8080
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../app/Core/Database.php';

$baseUrl = $argv[1] ?? 'http://127.0.0.1:8080/index.php';
$passCount = 0;
$failCount = 0;

function checkTest(string $label, bool $cond, string $detail = ''): void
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

class HttpClient
{
    private string $cookieFile;

    public function __construct()
    {
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'pc_admin_test_');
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
echo "KIỂM THỬ E2E PHÂN QUYỀN ADMIN & USER MANAGEMENT\n";
echo "====================================================\n\n";

$db = Database::getConnection();
$adminClient = new HttpClient();
$userClient = new HttpClient();

// Tạo sẵn 1 tài khoản admin phụ tạm thời để không phụ thuộc mật khẩu user 1 trên các máy khác nhau
$tempAdminEmail = 'e2e_admin_' . time() . '@example.com';
$tempAdminPwd = 'AdminPass@123';
$stmtAdmin = $db->prepare("INSERT INTO users (name, email, password, role, status, created_at) VALUES (?, ?, ?, 'admin', 'active', NOW())");
$stmtAdmin->execute(['E2E Admin', $tempAdminEmail, password_hash($tempAdminPwd, PASSWORD_DEFAULT)]);
$tempAdminId = (int)$db->lastInsertId();

$createdUserId = 0;
$createdSysCatId = 0;

try {
    // 1. Đăng nhập Admin
    $loginPage = $adminClient->request($baseUrl . '?page=login');
    $adminLoginCsrf = $adminClient->extractCsrf($loginPage['body']);
    checkTest('1. Tải trang login & lấy CSRF', $loginPage['code'] === 200 && $adminLoginCsrf !== '');

    $loginRes = $adminClient->request($baseUrl . '?page=login-post', 'POST', [
        'email'      => $tempAdminEmail,
        'password'   => $tempAdminPwd,
        'csrf_token' => $adminLoginCsrf,
    ]);
    checkTest('2. Admin đăng nhập thành công -> redirect dashboard', $loginRes['code'] === 302 && str_contains($loginRes['headers'], 'page=dashboard'));

    // 2. Admin truy cập 3 trang quản trị + thấy menu quản trị
    $adminUsersPage = $adminClient->request($baseUrl . '?page=admin-users');
    $adminCsrf = $adminClient->extractCsrf($adminUsersPage['body']);
    checkTest('3. Admin tải được trang Quản lý người dùng và thấy menu Quản trị viên', $adminUsersPage['code'] === 200 && str_contains($adminUsersPage['body'], 'Quản lý người dùng') && str_contains($adminUsersPage['body'], 'Quản trị viên') && $adminCsrf !== '');

    $adminOverviewPage = $adminClient->request($baseUrl . '?page=admin-overview');
    checkTest('4. Admin tải được trang Thống kê hệ thống', $adminOverviewPage['code'] === 200 && str_contains($adminOverviewPage['body'], 'adminTrendChart'));

    $adminCatPage = $adminClient->request($baseUrl . '?page=admin-categories');
    checkTest(
        '5. Admin tải được trang Danh mục hệ thống và hiển thị các danh mục hiện có',
        $adminCatPage['code'] === 200
            && str_contains($adminCatPage['body'], 'Danh mục hệ thống')
            && str_contains($adminCatPage['body'], 'Họp &amp; Khách hàng')
    );

    // 3. Đăng ký User thường và kiểm tra bị chặn khỏi Admin
    $regPage = $userClient->request($baseUrl . '?page=register');
    $regCsrf = $userClient->extractCsrf($regPage['body']);
    $testUserEmail = 'e2e_user_' . time() . '@example.com';
    $regPost = $userClient->request($baseUrl . '?page=register-post', 'POST', [
        'name'             => 'User Thường E2E',
        'email'            => $testUserEmail,
        'password'         => 'userpass123',
        'password_confirm' => 'userpass123',
        'csrf_token'       => $regCsrf,
    ]);
    checkTest('6. User thường đăng ký thành công', $regPost['code'] === 302 && str_contains($regPost['headers'], 'page=dashboard'));

    $stmtUid = $db->prepare("SELECT id, role, status FROM users WHERE email = ?");
    $stmtUid->execute([$testUserEmail]);
    $uRow = $stmtUid->fetch();
    $createdUserId = (int)($uRow['id'] ?? 0);
    checkTest('7. Tài khoản đăng ký mới có role=user, status=active', $createdUserId > 0 && $uRow['role'] === 'user' && $uRow['status'] === 'active');

    $userDash = $userClient->request($baseUrl . '?page=dashboard');
    $userCsrf = $userClient->extractCsrf($userDash['body']);
    checkTest('8. User thường KHÔNG thấy menu Quản trị viên trên Sidebar', $userDash['code'] === 200 && !str_contains($userDash['body'], 'page=admin-users'));

    $userTryAdminPage = $userClient->request($baseUrl . '?page=admin-users');
    checkTest('9. User thường truy cập trang admin-users bị đẩy về dashboard', $userTryAdminPage['code'] === 302 && str_contains($userTryAdminPage['headers'], 'page=dashboard'));

    $userTryAdminApi = $userClient->request($baseUrl . '?page=api-admin-user-status', 'POST', json_encode([
        'id'         => $tempAdminId,
        'csrf_token' => $userCsrf,
    ]));
    checkTest('10. User thường gọi API Admin bị chặn 403 Forbidden', $userTryAdminApi['code'] === 403);

    // 4. Admin không thể tự khóa hoặc tự hạ quyền chính mình
    $selfBan = $adminClient->request($baseUrl . '?page=api-admin-user-status', 'POST', json_encode([
        'id'         => $tempAdminId,
        'csrf_token' => $adminCsrf,
    ]));
    checkTest('11. Admin không thể tự khóa chính mình (HTTP 422)', $selfBan['code'] === 422);

    // 5. Admin đổi quyền User -> Admin -> User
    $promoteRes = $adminClient->request($baseUrl . '?page=api-admin-user-role', 'POST', json_encode([
        'id'         => $createdUserId,
        'csrf_token' => $adminCsrf,
    ]));
    $promoteJson = json_decode($promoteRes['body'], true);
    checkTest('12. Admin nâng quyền User lên Admin thành công', $promoteRes['code'] === 200 && ($promoteJson['role'] ?? '') === 'admin');

    $promotedAccess = $userClient->request($baseUrl . '?page=admin-users');
    checkTest('13. User sau khi được nâng quyền vào được trang Admin ngay lập tức', $promotedAccess['code'] === 200);

    $demoteRes = $adminClient->request($baseUrl . '?page=api-admin-user-role', 'POST', json_encode([
        'id'         => $createdUserId,
        'csrf_token' => $adminCsrf,
    ]));
    $demoteJson = json_decode($demoteRes['body'], true);
    checkTest('14. Admin hạ quyền Admin về User thành công', $demoteRes['code'] === 200 && ($demoteJson['role'] ?? '') === 'user');

    $demotedAccess = $userClient->request($baseUrl . '?page=admin-users');
    checkTest('15. User sau khi bị hạ quyền bị chặn truy cập Admin ngay lập tức', $demotedAccess['code'] === 302 && str_contains($demotedAccess['headers'], 'page=dashboard'));

    // 6. Admin khóa tài khoản User -> phiên đang chạy bị đá văng & đăng nhập lại bị chặn
    $banRes = $adminClient->request($baseUrl . '?page=api-admin-user-status', 'POST', json_encode([
        'id'         => $createdUserId,
        'csrf_token' => $adminCsrf,
    ]));
    $banJson = json_decode($banRes['body'], true);
    checkTest('16. Admin khóa tài khoản User thành công', $banRes['code'] === 200 && ($banJson['status'] ?? '') === 'banned');

    $bannedSessionHit = $userClient->request($baseUrl . '?page=dashboard');
    checkTest('17. Phiên đang đăng nhập của User bị khóa bị đăng xuất tức thì', $bannedSessionHit['code'] === 302 && str_contains($bannedSessionHit['headers'], 'page=login'));

    $bannedLoginPage = $userClient->request($baseUrl . '?page=login');
    $bannedCsrf = $userClient->extractCsrf($bannedLoginPage['body']);
    $bannedLoginAttempt = $userClient->request($baseUrl . '?page=login-post', 'POST', [
        'email'      => $testUserEmail,
        'password'   => 'userpass123',
        'csrf_token' => $bannedCsrf,
    ]);
    checkTest('18. Tài khoản bị khóa không thể đăng nhập lại', $bannedLoginAttempt['code'] === 302 && str_contains($bannedLoginAttempt['headers'], 'page=login'));

    // 7. Admin mở khóa & đặt lại mật khẩu cho User
    $unbanRes = $adminClient->request($baseUrl . '?page=api-admin-user-status', 'POST', json_encode([
        'id'         => $createdUserId,
        'csrf_token' => $adminCsrf,
    ]));
    checkTest('19. Admin mở khóa tài khoản User thành công', $unbanRes['code'] === 200 && (json_decode($unbanRes['body'], true)['status'] ?? '') === 'active');

    $resetPwdRes = $adminClient->request($baseUrl . '?page=api-admin-user-reset-password', 'POST', json_encode([
        'id'           => $createdUserId,
        'new_password' => 'NewPass@999',
        'csrf_token'   => $adminCsrf,
    ]));
    checkTest('20. Admin đặt lại mật khẩu cho User thành công', $resetPwdRes['code'] === 200 && !empty(json_decode($resetPwdRes['body'], true)['success']));

    $newLoginPage = $userClient->request($baseUrl . '?page=login');
    $newLoginCsrf = $userClient->extractCsrf($newLoginPage['body']);
    $newLoginRes = $userClient->request($baseUrl . '?page=login-post', 'POST', [
        'email'      => $testUserEmail,
        'password'   => 'NewPass@999',
        'csrf_token' => $newLoginCsrf,
    ]);
    checkTest('21. User đăng nhập thành công bằng mật khẩu mới được cấp', $newLoginRes['code'] === 302 && str_contains($newLoginRes['headers'], 'page=dashboard'));

    // 8. Admin tạo, sửa, xóa Danh mục hệ thống (user_id IS NULL)
    $catCreateRes = $adminClient->request($baseUrl . '?page=api-admin-category-save', 'POST', json_encode([
        'name'       => 'Danh mục hệ thống E2E',
        'color'      => '#c2410c',
        'icon'       => 'fa-star',
        'csrf_token' => $adminCsrf,
    ]));
    $catCreateJson = json_decode($catCreateRes['body'], true);
    $createdSysCatId = (int)($catCreateJson['id'] ?? 0);
    checkTest('22. Admin tạo danh mục hệ thống (user_id=NULL) thành công', $catCreateRes['code'] === 200 && $createdSysCatId > 0);

    $catEditRes = $adminClient->request($baseUrl . '?page=api-admin-category-save', 'POST', json_encode([
        'id'         => $createdSysCatId,
        'name'       => 'Danh mục hệ thống E2E Sửa',
        'color'      => '#10b981',
        'icon'       => 'fa-bookmark',
        'csrf_token' => $adminCsrf,
    ]));
    checkTest('22b. Admin sửa danh mục hệ thống thành công', $catEditRes['code'] === 200 && !empty(json_decode($catEditRes['body'], true)['success']));

    // User thường dùng được danh mục hệ thống khi tạo công việc, nhưng không thể xóa/sửa danh mục hệ thống
    $userDashAfter = $userClient->request($baseUrl . '?page=dashboard');
    $userCsrfAfter = $userClient->extractCsrf($userDashAfter['body']);
    $userUseSysCat = $userClient->request($baseUrl . '?page=api-task-save', 'POST', json_encode([
        'title'       => 'Task dùng danh mục hệ thống',
        'category_id' => $createdSysCatId,
        'csrf_token'  => $userCsrfAfter,
    ]));
    $userUseSysCatJson = json_decode($userUseSysCat['body'], true);
    checkTest('22c. User thường tạo công việc gắn danh mục hệ thống thành công', $userUseSysCat['code'] === 200 && !empty($userUseSysCatJson['success']));

    $userTamperCat = $userClient->request($baseUrl . '?page=api-category-delete', 'POST', json_encode([
        'id'         => $createdSysCatId,
        'csrf_token' => $userCsrfAfter,
    ]));
    checkTest('23. User thường KHÔNG THỂ xóa danh mục hệ thống (HTTP 403)', $userTamperCat['code'] === 403);

    $catDeleteRes = $adminClient->request($baseUrl . '?page=api-admin-category-delete', 'POST', json_encode([
        'id'         => $createdSysCatId,
        'csrf_token' => $adminCsrf,
    ]));
    checkTest('24. Admin xóa danh mục hệ thống thành công', $catDeleteRes['code'] === 200 && !empty(json_decode($catDeleteRes['body'], true)['success']));
    $createdSysCatId = 0;

    // 9. Admin xóa tài khoản User test
    $delUserRes = $adminClient->request($baseUrl . '?page=api-admin-user-delete', 'POST', json_encode([
        'id'         => $createdUserId,
        'csrf_token' => $adminCsrf,
    ]));
    checkTest('25. Admin xóa tài khoản User test thành công', $delUserRes['code'] === 200 && !empty(json_decode($delUserRes['body'], true)['success']));
    $createdUserId = 0;
} finally {
    if ($createdSysCatId > 0) {
        $db->prepare("DELETE FROM categories WHERE id = ?")->execute([$createdSysCatId]);
    }
    if ($createdUserId > 0) {
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$createdUserId]);
    }
    if ($tempAdminId > 0) {
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$tempAdminId]);
    }
}

echo "\n====================================================\n";
echo "TỔNG KẾT ADMIN E2E: {$passCount} PASSED / {$failCount} FAILED\n";
echo "====================================================\n";
exit($failCount > 0 ? 1 : 0);
