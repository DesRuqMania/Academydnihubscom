<?php
declare(strict_types=1);

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && is_string($requestPath) && $requestPath !== '/index.php') {
    $staticFile = __DIR__ . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $requestPath), DIRECTORY_SEPARATOR);
    if (is_file($staticFile)) {
        return false;
    }
}

require_once dirname(__DIR__) . '/php/auth.php';
require_once dirname(__DIR__) . '/php/bootstrap.php';
require_once dirname(__DIR__) . '/php/public-routes.php';
require_once dirname(__DIR__) . '/php/learning-routes.php';
require_once dirname(__DIR__) . '/php/alumni-routes.php';
require_once dirname(__DIR__) . '/php/admin-routes.php';

function enforcePostRateLimit(string $path, string $method): void
{
    $routes = ['/login', '/register', '/forgot'];
    if ($method !== 'POST' || (!in_array($path, $routes, true) && !preg_match('~^/reset/[a-f0-9]{64}$~', $path))) return;
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $secret = (string)config('RATE_LIMIT_SECRET', 'dni-hub-rate-limit-change-me');
    $ipHash = hash_hmac('sha256', $ip, $secret);
    $now = (int)floor(microtime(true) * 1000);
    $cutoff = $now - 15 * 60 * 1000;
    query(
        'INSERT INTO request_limits(ip_hash, route, window_start, attempts)
         VALUES(:ip, :route, :now, LAST_INSERT_ID(1))
         ON DUPLICATE KEY UPDATE
           attempts = LAST_INSERT_ID(IF(request_limits.window_start < :cutoff, 1, request_limits.attempts + 1)),
           window_start = IF(request_limits.window_start < :cutoff_again, :now_again, request_limits.window_start)',
        ['ip' => $ipHash, 'route' => $path, 'now' => $now, 'cutoff' => $cutoff, 'cutoff_again' => $cutoff, 'now_again' => $now]
    );
    $row = one('SELECT LAST_INSERT_ID() AS attempts');
    if ((int)$row['attempts'] > 25) abortPage(429, 'Too many attempts', 'Too many attempts. Wait a few minutes and try again.');
}

ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => config('COOKIE_SECURE') === 'true',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; frame-src https://www.youtube-nocookie.com https://www.facebook.com; form-action 'self'; frame-ancestors 'self'; object-src 'none'; base-uri 'self'");
header('X-Powered-By:');

try {
    initializeApp();
    $GLOBALS['user'] = loadUser();
    $GLOBALS['isStaff'] = $GLOBALS['user'] && in_array($GLOBALS['user']['role'], ['admin', 'instructor'], true);
    $GLOBALS['isAdmin'] = $GLOBALS['user'] && $GLOBALS['user']['role'] === 'admin';
    $GLOBALS['cfg'] = array_column(all('SELECT `key`, value FROM settings'), 'value', 'key');
    $GLOBALS['isAlumni'] = $GLOBALS['user'] && $GLOBALS['user']['role'] === 'learner' && (bool)one(
        'SELECT 1 FROM enrolments WHERE user_id = :user AND completed_at IS NOT NULL LIMIT 1',
        ['user' => $GLOBALS['user']['id']]
    );
    csrfToken();
    checkCsrf();

    $path = requestPath();
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    enforcePostRateLimit($path, $method);
    if ($path === '/healthz' && $method === 'GET') {
        query('SELECT 1');
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'ok';
        exit;
    }

    if (publicRoute($path, $method) || learningRoute($path, $method) ||
        (function_exists('alumniRoute') && alumniRoute($path, $method)) ||
        (function_exists('adminRoute') && adminRoute($path, $method))) {
        exit;
    }
    abortPage(404, 'Page not found', 'We could not find that page. Check the link or go back to the home page.');
} catch (Throwable $error) {
    error_log((string)$error);
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (config('APP_DEBUG') === 'true') {
        echo '<pre>' . htmlspecialchars((string)$error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>';
    } else {
        render('error', ['title' => 'Something went wrong', 'message' => 'Something went wrong on our side. Try again in a moment.']);
    }
}
