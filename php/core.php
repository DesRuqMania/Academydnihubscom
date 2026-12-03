<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

const NETWORKS = ['MTN', 'Airtel', 'Glo', '9mobile'];
const PROFICIENCIES = ['Beginner', 'Intermediate', 'Advanced', 'Expert'];

function h($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dbBool($value): bool
{
    return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
}

function requestPath(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    return rtrim(is_string($path) ? $path : '/', '/') ?: '/';
}

function redirect(string $url, int $status = 303): never
{
    header('Location: ' . $url, true, $status);
    exit;
}

function abortPage(int $status, string $title, string $message): never
{
    http_response_code($status);
    render('error', compact('title', 'message'));
    exit;
}

function render(string $view, array $data = []): void
{
    $viewFile = dirname(__DIR__) . '/views-php/' . $view . '.php';
    if (!is_file($viewFile)) {
        throw new RuntimeException('Missing PHP view: ' . $view);
    }

    $data += [
        'title' => '',
        'user' => $GLOBALS['user'] ?? null,
        'isStaff' => $GLOBALS['isStaff'] ?? false,
        'isAdmin' => $GLOBALS['isAdmin'] ?? false,
        'isAlumni' => $GLOBALS['isAlumni'] ?? false,
        'path' => requestPath(),
        'ds' => ($_COOKIE['ds'] ?? '') === '1',
        'hasLogo' => is_file(dirname(__DIR__) . '/public/img/logo.jpeg') || is_file(dirname(__DIR__) . '/public/img/logo.png'),
        'cfg' => $GLOBALS['cfg'] ?? [],
        'csrf' => csrfToken(),
        'flash' => takeFlash(),
        'fmt' => 'fmtDate',
        'baseUrl' => baseUrl(),
    ];
    extract($data, EXTR_SKIP);
    require dirname(__DIR__) . '/views-php/partials/head.php';
    require $viewFile;
    require dirname(__DIR__) . '/views-php/partials/foot.php';
}

function csrfToken(): string
{
    if (empty($_COOKIE['dni_csrf']) || !preg_match('/^[a-f0-9]{48}$/', (string)$_COOKIE['dni_csrf'])) {
        $token = bin2hex(random_bytes(24));
        setcookie('dni_csrf', $token, [
            'expires' => time() + 86400 * 14,
            'path' => '/',
            'secure' => config('COOKIE_SECURE') === 'true',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['dni_csrf'] = $token;
    }
    return (string)$_COOKIE['dni_csrf'];
}

function checkCsrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    $cookie = (string)($_COOKIE['dni_csrf'] ?? '');
    $field = (string)($_POST['_csrf'] ?? '');
    if ($cookie === '' || !hash_equals($cookie, $field)) {
        abortPage(403, 'Form expired', 'This form expired or was not valid. Go back, refresh the page and try again.');
    }
}

function csrfField(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(csrfToken()) . '">';
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $message];
}

function takeFlash(): ?array
{
    $value = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($value) ? $value : null;
}

function baseUrl(): string
{
    $configured = config('BASE_URL');
    if ($configured) {
        return rtrim($configured, '/');
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

function currentUrl(): string
{
    return $_SERVER['REQUEST_URI'] ?? '/';
}

function requireAuth(): void
{
    if (!$GLOBALS['user']) {
        redirect('/login?next=' . rawurlencode(currentUrl()));
    }
}

function requireRole(array $roles): void
{
    requireAuth();
    if (!in_array($GLOBALS['user']['role'], $roles, true)) {
        abortPage(403, 'Not allowed', 'You do not have access to this page.');
    }
}

function logActivity(?int $userId, string $action, string $detail = ''): void
{
    query('INSERT INTO activity(user_id, action, detail) VALUES(:uid, :action, :detail)', [
        'uid' => $userId,
        'action' => $action,
        'detail' => mb_substr($detail, 0, 300),
    ]);
}

function fmtDate($date): string
{
    if (!$date) {
        return '';
    }
    return (new DateTime((string)$date, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Africa/Lagos'))
        ->format('j M Y');
}

function slugify(string $text): string
{
    $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
    $slug = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $text), '-'));
    return $slug !== '' ? $slug : 'item';
}

function uniqueSlug(string $table, string $title, int $exceptId = 0): string
{
    if (!in_array($table, ['categories', 'courses'], true)) {
        throw new InvalidArgumentException('Unsupported slug table.');
    }
    $base = slugify($title);
    $candidate = $base;
    $suffix = 1;
    while (one("SELECT id FROM {$table} WHERE slug = :slug AND id <> :id", ['slug' => $candidate, 'id' => $exceptId])) {
        $candidate = $base . '-' . (++$suffix);
    }
    return $candidate;
}

function normalizePhone(string $phone): ?string
{
    $digits = preg_replace('/[\s\-()]/', '', $phone) ?? '';
    if (strpos($digits, '+234') === 0) {
        $digits = '0' . substr($digits, 4);
    } elseif (strpos($digits, '234') === 0) {
        $digits = '0' . substr($digits, 3);
    }
    return preg_match('/^0[789][01]\d{8}$/', $digits) ? $digits : null;
}

function isEmail(string $email): bool
{
    return strlen($email) <= 120 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function safeNext(?string $url): ?string
{
    return is_string($url) && preg_match('~^/(?![/\\\\])~', $url) ? $url : null;
}

function shortName(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    return count($parts) > 1 ? $parts[0] . ' ' . mb_substr($parts[count($parts) - 1], 0, 1) . '.' : ($parts[0] ?? '');
}

function courseList(string $search = '', string $category = '', int $limit = 100): array
{
    $where = ['c.published = TRUE'];
    $params = [];
    if ($search !== '') {
        $where[] = '(LOWER(c.title) LIKE LOWER(:title_search) OR LOWER(c.summary) LIKE LOWER(:summary_search))';
        $params['title_search'] = '%' . $search . '%';
        $params['summary_search'] = '%' . $search . '%';
    }
    if ($category !== '') {
        $where[] = 'cat.slug = :category';
        $params['category'] = $category;
    }
    $limit = max(1, $limit);
    return all(
        'SELECT c.*, cat.name AS cat_name, cat.slug AS cat_slug,
                (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count
         FROM courses c LEFT JOIN categories cat ON cat.id = c.category_id
         WHERE ' . implode(' AND ', $where) . ' ORDER BY c.id LIMIT ' . $limit,
        $params
    );
}

function courseTree(int $courseId): array
{
    $modules = all('SELECT * FROM modules WHERE course_id = :id ORDER BY position, id', ['id' => $courseId]);
    $lessons = all(
        'SELECT l.*, (SELECT COUNT(*) FROM questions q WHERE q.lesson_id = l.id) AS qcount
         FROM lessons l WHERE l.course_id = :id ORDER BY l.position, l.id',
        ['id' => $courseId]
    );
    foreach ($modules as &$module) {
        $module['lessons'] = array_values(array_filter($lessons, static fn(array $lesson): bool => (int)$lesson['module_id'] === (int)$module['id']));
    }
    unset($module);
    return $modules;
}

function flatLessons(array $modules): array
{
    $lessons = [];
    foreach ($modules as $module) {
        array_push($lessons, ...$module['lessons']);
    }
    return $lessons;
}

function doneSet(int $userId): array
{
    return array_fill_keys(array_map('intval', array_column(all('SELECT lesson_id FROM progress WHERE user_id = :id', ['id' => $userId]), 'lesson_id')), true);
}

function addPoints(int $userId, int $points): void
{
    query('UPDATE users SET points = points + :points WHERE id = :id', ['points' => $points, 'id' => $userId]);
}

function awardBadge(int $userId, string $code, string $label): void
{
    $added = query(
        'INSERT INTO badges(user_id, code, label) VALUES(:user, :code, :label)
         ON DUPLICATE KEY UPDATE code = VALUES(code)',
        ['user' => $userId, 'code' => $code, 'label' => $label]
    );
    if ($added->rowCount()) {
        addPoints($userId, 25);
    }
}

