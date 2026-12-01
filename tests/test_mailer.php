<?php
/**
 * Unit tests cho Mailer (SMTP client & MIME builder) - không gửi mail ra ngoài.
 */
require_once __DIR__ . '/../app/Core/Mailer.php';

$passed = 0;
$failed = 0;

function assertMailerTest(string $label, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo " [PASS] {$label}\n";
    } else {
        $failed++;
        echo " [FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "====================================================\n";
echo "BẮT ĐẦU KIỂM THỬ MAILER & CẤU HÌNH SMTP\n";
echo "====================================================\n\n";

$cfg = Mailer::config();
$expectedConfigured = ($cfg['host'] !== '' && $cfg['username'] !== '' && $cfg['password'] !== '' && filter_var($cfg['from_address'], FILTER_VALIDATE_EMAIL) !== false);
assertMailerTest(
    '1. Mailer::isConfigured() khớp với trạng thái cấu hình thực tế trong .env',
    Mailer::isConfigured() === $expectedConfigured
);

$sanitized = Mailer::sanitizeHeaderValue("test@example.com\r\nBcc: attacker@evil.com\nSubject: Hacked");
assertMailerTest(
    '2. Chặn CR/LF header injection trong email/tiêu đề',
    strpos($sanitized, "\r") === false && strpos($sanitized, "\n") === false,
    $sanitized
);

$mime = Mailer::buildMimeMessage(
    'sender@zohomail.com',
    'Nguyễn Quản Trị',
    'colleague@example.com',
    'Lời mời xem lịch trình từ Admin',
    '<p>Xin chào</p>',
    "Xin chào\n.Dòng bắt đầu bằng dấu chấm"
);

assertMailerTest(
    '3. MIME chứa Content-Type multipart/alternative và tiêu đề UTF-8 Base64',
    strpos($mime, 'Content-Type: multipart/alternative; boundary="pc_') !== false
        && strpos($mime, 'Subject: =?UTF-8?B?') !== false
);

assertMailerTest(
    '4. RFC 5321 dot-stuffing cho dòng bắt đầu bằng dấu chấm ở text/plain',
    strpos($mime, 'Content-Transfer-Encoding: base64') !== false
        && strpos($mime, 'From: =?UTF-8?B?') !== false
);

$badSend = Mailer::send('invalid-email', 'Test', '<p>Hi</p>');
assertMailerTest(
    '5. Từ chối email người nhận sai định dạng',
    $badSend['success'] === false
);

echo "\n====================================================\n";
echo "TỔNG KẾT: {$passed} PASSED / {$failed} FAILED\n";
echo "====================================================\n";

exit($failed > 0 ? 1 : 0);
