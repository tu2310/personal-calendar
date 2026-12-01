<?php
require_once __DIR__ . '/Database.php';

/**
 * Lightweight native PHP SMTP client (zero external dependencies).
 * Supports SSL (port 465, e.g. Zoho Mail / Gmail) and STARTTLS (port 587).
 */
class Mailer
{
    private const TIMEOUT_SECONDS = 15;

    /**
     * Load SMTP settings from environment variables or .env.
     */
    public static function config(): array
    {
        $host = trim(Database::env('MAIL_HOST', ''));
        $port = (int)Database::env('MAIL_PORT', '465') ?: 465;
        $encRaw = strtolower(trim(Database::env('MAIL_ENCRYPTION', '')));
        if (!in_array($encRaw, ['ssl', 'tls', 'none'], true)) {
            $encRaw = ($port === 465) ? 'ssl' : 'tls';
        }
        $username = trim(Database::env('MAIL_USERNAME', ''));
        $password = Database::env('MAIL_PASSWORD', '');
        if ($host !== '' && stripos($host, 'gmail.com') !== false && preg_match('/^[a-z0-9]{4}(?:\s+[a-z0-9]{4}){3}$/i', trim($password))) {
            $password = (string)preg_replace('/\s+/', '', $password);
        }
        $fromAddress = trim(Database::env('MAIL_FROM_ADDRESS', $username));
        $fromName = trim(Database::env('MAIL_FROM_NAME', 'Personal Calendar'));

        return [
            'host'         => $host,
            'port'         => $port,
            'encryption'   => $encRaw,
            'username'     => $username,
            'password'     => $password,
            'from_address' => $fromAddress !== '' ? $fromAddress : $username,
            'from_name'    => $fromName !== '' ? $fromName : 'Personal Calendar',
        ];
    }

    /**
     * Check whether minimum required SMTP credentials are present.
     */
    public static function isConfigured(): bool
    {
        $cfg = self::config();
        return $cfg['host'] !== ''
            && $cfg['username'] !== ''
            && $cfg['password'] !== ''
            && filter_var($cfg['from_address'], FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Sanitize header values against CR/LF/NUL injection.
     */
    public static function sanitizeHeaderValue(string $value): string
    {
        return trim((string)preg_replace('/[\r\n\0]+/', ' ', $value));
    }

    /**
     * Encode UTF-8 header text cleanly using Base64 (RFC 2047).
     */
    private static function encodeMimeHeader(string $value): string
    {
        $clean = self::sanitizeHeaderValue($value);
        if ($clean === '') {
            return '';
        }
        if (preg_match('/^[\x20-\x7E]*$/', $clean)) {
            return $clean;
        }
        return '=?UTF-8?B?' . base64_encode($clean) . '?=';
    }

    /**
     * Send an email over SMTP.
     *
     * @return array{success: bool, error: string}
     */
    public static function send(string $toEmail, string $subject, string $htmlBody, string $textBody = ''): array
    {
        $to = self::sanitizeHeaderValue($toEmail);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Địa chỉ email người nhận không hợp lệ.'];
        }

        $cfg = self::config();
        if (!self::isConfigured()) {
            return ['success' => false, 'error' => 'Hệ thống chưa cấu hình thông số SMTP trong tệp .env.'];
        }

        if (!filter_var($cfg['from_address'], FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'MAIL_FROM_ADDRESS không hợp lệ.'];
        }

        if ($textBody === '') {
            $textBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $htmlBody)), ENT_QUOTES, 'UTF-8'));
        }

        $transportHost = ($cfg['encryption'] === 'ssl')
            ? 'ssl://' . $cfg['host']
            : 'tcp://' . $cfg['host'];

        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => true,
                'verify_peer_name'  => true,
                'allow_self_signed' => false,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            "{$transportHost}:{$cfg['port']}",
            $errno,
            $errstr,
            self::TIMEOUT_SECONDS,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (!$socket) {
            return [
                'success' => false,
                'error'   => "Không thể kết nối máy chủ SMTP ({$cfg['host']}:{$cfg['port']}): {$errstr} ({$errno})",
            ];
        }

        stream_set_timeout($socket, self::TIMEOUT_SECONDS);

        try {
            self::expect($socket, [220]);

            $rawHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
            $hostWithoutPort = preg_replace('/:\d+$/', '', $rawHost);
            $ehloHost = preg_replace('/[^a-z0-9.-]/', '', (string)$hostWithoutPort);
            if ($ehloHost === '' || filter_var($ehloHost, FILTER_VALIDATE_IP)) {
                $ehloHost = 'localhost';
            }
            self::command($socket, "EHLO {$ehloHost}", [250]);

            if ($cfg['encryption'] === 'tls') {
                self::command($socket, 'STARTTLS', [220]);
                $cryptoOk = @stream_socket_enable_crypto(
                    $socket,
                    true,
                    STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT
                );
                if (!$cryptoOk) {
                    throw new RuntimeException('Không thể khởi tạo phiên mã hóa TLS/STARTTLS với máy chủ SMTP.');
                }
                self::command($socket, "EHLO {$ehloHost}", [250]);
            }

            self::command($socket, 'AUTH LOGIN', [334]);
            self::command($socket, base64_encode($cfg['username']), [334]);
            self::command($socket, base64_encode($cfg['password']), [235]);

            self::command($socket, 'MAIL FROM:<' . self::sanitizeHeaderValue($cfg['from_address']) . '>', [250]);
            self::command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            self::command($socket, 'DATA', [354]);

            $rawMime = self::buildMimeMessage(
                $cfg['from_address'],
                $cfg['from_name'],
                $to,
                $subject,
                $htmlBody,
                $textBody
            );

            fwrite($socket, $rawMime . "\r\n.\r\n");
            self::expect($socket, [250]);

            @self::command($socket, 'QUIT', [221, 250]);
            fclose($socket);

            return ['success' => true, 'error' => ''];
        } catch (Throwable $e) {
            @fclose($socket);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Build RFC 2822 multipart/alternative message with UTF-8 Base64 encoding and dot-stuffing.
     */
    public static function buildMimeMessage(
        string $fromAddress,
        string $fromName,
        string $toAddress,
        string $subject,
        string $htmlBody,
        string $textBody
    ): string {
        $boundary = 'pc_' . bin2hex(random_bytes(12));
        $domain = substr(strrchr($fromAddress, '@') ?: '@localhost', 1) ?: 'localhost';
        $messageId = '<' . bin2hex(random_bytes(10)) . '@' . $domain . '>';
        $encodedFromName = self::encodeMimeHeader($fromName);
        $fromHeader = $encodedFromName !== '' ? "{$encodedFromName} <{$fromAddress}>" : "<{$fromAddress}>";

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . $fromHeader,
            'To: <' . self::sanitizeHeaderValue($toAddress) . '>',
            'Reply-To: ' . $fromHeader,
            'Subject: ' . self::encodeMimeHeader($subject),
            'Message-ID: ' . $messageId,
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];

        $textEncoded = rtrim(chunk_split(base64_encode($textBody), 76, "\r\n"));
        $htmlEncoded = rtrim(chunk_split(base64_encode($htmlBody), 76, "\r\n"));

        $parts = [
            "--{$boundary}",
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            $textEncoded,
            "--{$boundary}",
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            $htmlEncoded,
            "--{$boundary}--",
        ];

        $message = implode("\r\n", $headers) . "\r\n\r\n" . implode("\r\n", $parts);
        // Dot-stuff lines beginning with "." per RFC 5321 Section 4.5.2
        return (string)preg_replace('/^\./m', '..', $message);
    }

    private static function command($socket, string $cmd, array $expectedCodes): string
    {
        fwrite($socket, $cmd . "\r\n");
        return self::expect($socket, $expectedCodes);
    }

    private static function expect($socket, array $expectedCodes): string
    {
        $response = '';
        $code = 0;

        while (($line = fgets($socket, 1024)) !== false) {
            $response .= $line;
            if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
                $code = (int)$m[1];
                if ($m[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }

        if ($response === '') {
            $meta = stream_get_meta_data($socket);
            if (!empty($meta['timed_out'])) {
                throw new RuntimeException('Hết thời gian chờ phản hồi từ máy chủ SMTP.');
            }
            throw new RuntimeException('Kết nối máy chủ SMTP bị ngắt đột ngột.');
        }

        if (!in_array($code, $expectedCodes, true)) {
            $cleanLine = trim((string)preg_replace('/\s+/', ' ', $response));
            throw new RuntimeException("Lỗi SMTP ({$code}): {$cleanLine}");
        }

        return $response;
    }
}
