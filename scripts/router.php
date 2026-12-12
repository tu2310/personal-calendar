<?php
declare(strict_types=1);

/**
 * Router cho PHP built-in dev server (php -S) nhằm chặn truy cập trực tiếp
 * các tệp nhạy cảm (.env, .htaccess, .git, app/, database/, scripts/, v.v.).
 */
$root = realpath(__DIR__ . '/..');
if ($root === false) {
    http_response_code(500);
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Server Error';
    return true;
}

$rawUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
if (str_starts_with($rawUri, '//')) {
    http_response_code(403);
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden';
    return true;
}

$uriPath = rawurldecode((string)(parse_url($rawUri, PHP_URL_PATH) ?: '/'));

if (str_contains($uriPath, '..') || str_contains($uriPath, "\0") || str_contains($uriPath, '\\') || preg_match('#/\.#', $uriPath) === 1) {
    http_response_code(403);
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden';
    return true;
}

if (str_starts_with($uriPath, '/public/')) {
    $uriExt = strtolower(pathinfo($uriPath, PATHINFO_EXTENSION));
    if (in_array($uriExt, ['php', 'phtml', 'phar', 'pht', 'phps', 'php5', 'php7', 'php8'], true)) {
        http_response_code(403);
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Forbidden';
        return true;
    }

    $publicRoot = realpath($root . DIRECTORY_SEPARATOR . 'public');
    $realFile = realpath($root . $uriPath);

    if ($realFile === false || !is_file($realFile)) {
        http_response_code(404);
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Not Found';
        return true;
    }

    $prefix = ($publicRoot !== false) ? ($publicRoot . DIRECTORY_SEPARATOR) : '';
    $inPublic = $prefix !== '' && (
        DIRECTORY_SEPARATOR === '\\'
            ? stripos($realFile, $prefix) === 0
            : str_starts_with($realFile, $prefix)
    );
    $ext = strtolower(pathinfo($realFile, PATHINFO_EXTENSION));

    if (!$inPublic || in_array($ext, ['php', 'phtml', 'phar', 'pht', 'phps', 'php5', 'php7', 'php8'], true)) {
        http_response_code(403);
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Forbidden';
        return true;
    }

    return false;
}

if ($uriPath === '/' || $uriPath === '/index.php') {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    require $root . DIRECTORY_SEPARATOR . 'index.php';
    return true;
}

if ($uriPath === '/favicon.ico') {
    http_response_code(204);
    header('X-Content-Type-Options: nosniff');
    return true;
}

http_response_code(403);
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/plain; charset=utf-8');
echo 'Forbidden';
return true;
