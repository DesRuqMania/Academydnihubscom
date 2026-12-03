<?php
declare(strict_types=1);

function publicRoute(string $path, string $method): bool
{
    if ($path === '/' && $method === 'GET') {
        render('home', ['courses' => courseList('', '', 6)]);
        return true;
    }
    if ($path === '/courses' && $method === 'GET') {
        $search = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
        $category = mb_substr(trim((string)($_GET['cat'] ?? '')), 0, 60);
        render('courses', [
            'title' => 'Courses',
            'q' => $search,
            'cat' => $category,
            'cats' => all('SELECT * FROM categories ORDER BY name'),
            'courses' => courseList($search, $category),
        ]);
        return true;
    }
    if (preg_match('~^/courses/([a-z0-9-]+)$~', $path, $match) && $method === 'GET') {
        $course = one(
            'SELECT c.*, cat.name AS cat_name FROM courses c LEFT JOIN categories cat ON cat.id = c.category_id WHERE c.slug = :slug',
            ['slug' => $match[1]]
        );
        if (!$course || (!dbBool($course['published']) && !$GLOBALS['isStaff'])) {
            return false;
        }
        $modules = courseTree((int)$course['id']);
        $lessons = flatLessons($modules);
        $enrolled = $GLOBALS['user'] ? one(
            'SELECT * FROM enrolments WHERE user_id = :user AND course_id = :course',
            ['user' => $GLOBALS['user']['id'], 'course' => $course['id']]
        ) : null;
        $done = $GLOBALS['user'] ? doneSet((int)$GLOBALS['user']['id']) : [];
        $doneCount = count(array_filter($lessons, static fn(array $lesson): bool => isset($done[(int)$lesson['id']])));
        render('course', [
            'title' => $course['title'], 'c' => $course, 'mods' => $modules,
            'total' => count($lessons), 'enrolled' => $enrolled, 'doneCount' => $doneCount,
        ]);
        return true;
    }
    if ($path === '/register' && $method === 'GET') {
        if ($GLOBALS['user']) redirect('/dashboard');
        render('register', ['title' => 'Join DNI Hub Academy', 'errors' => [], 'v' => [], 'networks' => NETWORKS]);
        return true;
    }
    if ($path === '/register' && $method === 'POST') {
        if (setting('signup_open', '1') !== '1') {
            abortPage(403, 'Registration closed', 'New registrations are closed right now. Please check back later.');
        }
        $values = [
            'name' => mb_substr(preg_replace('/\s+/', ' ', trim((string)($_POST['name'] ?? ''))) ?? '', 0, 80),
            'phone' => trim((string)($_POST['phone'] ?? '')),
            'network' => trim((string)($_POST['network'] ?? '')),
            'email' => strtolower(trim((string)($_POST['email'] ?? ''))),
            'whatsapp' => isset($_POST['whatsapp']) ? '1' : '0',
        ];
        $password = (string)($_POST['password'] ?? '');
        $errors = [];
        if (count(preg_split('/\s+/', $values['name']) ?: []) < 2 || mb_strlen($values['name']) < 4) $errors[] = 'Enter your full name (first and last name).';
        $phone = normalizePhone($values['phone']);
        if (!$phone) $errors[] = 'Enter a valid Nigerian phone number, for example 0803 123 4567.';
        if (!in_array($values['network'], NETWORKS, true)) $errors[] = 'Choose your network provider.';
        if (!isEmail($values['email'])) $errors[] = 'Enter a valid email address.';
        if (strlen($password) < 8 || strlen($password) > 72) $errors[] = 'Use a password of 8 to 72 characters.';
        if ($password !== (string)($_POST['confirm'] ?? '')) $errors[] = 'The two passwords do not match.';
        if (!$errors && one('SELECT 1 FROM users WHERE LOWER(email) = :email', ['email' => $values['email']])) $errors[] = 'An account with this email already exists. Log in instead.';
        if ($errors) {
            http_response_code(400);
            render('register', ['title' => 'Join DNI Hub Academy', 'errors' => $errors, 'v' => $values, 'networks' => NETWORKS]);
            return true;
        }
        $id = insertAndGetId(
            'INSERT INTO users(name, phone, network, email, password_hash, whatsapp_optin)
             VALUES(:name, :phone, :network, :email, :password, :whatsapp)',
            [
                'name' => $values['name'], 'phone' => $phone, 'network' => $values['network'],
                'email' => $values['email'], 'password' => password_hash($password, PASSWORD_DEFAULT),
                'whatsapp' => $values['whatsapp'] === '1' ? 1 : 0,
            ]
        );
        logActivity($id, 'registered');
        startUserSession($id);
        flash('ok', 'Welcome, ' . explode(' ', $values['name'])[0] . '. Pick a course to get started.');
        redirect('/courses');
    }
    if ($path === '/login' && $method === 'GET') {
        if ($GLOBALS['user']) redirect('/dashboard');
        render('login', ['title' => 'Log in', 'error' => null, 'email' => '', 'next' => safeNext($_GET['next'] ?? null) ?? '']);
        return true;
    }
    if ($path === '/login' && $method === 'POST') {
        $email = strtolower(mb_substr(trim((string)($_POST['email'] ?? '')), 0, 120));
        $account = one('SELECT * FROM users WHERE LOWER(email) = :email', ['email' => $email]);
        $password = substr((string)($_POST['password'] ?? ''), 0, 72);
        $valid = password_verify($password, $account['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi.');
        $next = safeNext($_POST['next'] ?? null) ?? '';
        if (!$account || !$valid) {
            http_response_code(401);
            render('login', ['title' => 'Log in', 'error' => 'Email or password is not correct.', 'email' => $email, 'next' => $next]);
        } elseif (!dbBool($account['active'])) {
            http_response_code(403);
            render('login', ['title' => 'Log in', 'error' => 'This account is suspended. Contact DNI Hub for help.', 'email' => $email, 'next' => $next]);
        } else {
            startUserSession((int)$account['id']);
            logActivity((int)$account['id'], 'login');
            redirect($next ?: ($account['role'] === 'learner' ? '/dashboard' : '/admin'));
        }
        return true;
    }
    if ($path === '/logout' && $method === 'POST') {
        endUserSession($GLOBALS['user']);
        redirect('/');
    }
    if ($path === '/forgot' && $method === 'GET') {
        render('forgot', ['title' => 'Reset password', 'sent' => false]);
        return true;
    }
    if ($path === '/forgot' && $method === 'POST') {
        $account = one('SELECT id, email, name FROM users WHERE LOWER(email) = :email AND active = TRUE', [
            'email' => strtolower(mb_substr(trim((string)($_POST['email'] ?? '')), 0, 120)),
        ]);
        if ($account) {
            $token = bin2hex(random_bytes(32));
            query('INSERT INTO reset_tokens(token_hash, user_id, expires_at) VALUES(:hash, :user, :expires)', [
                'hash' => hash('sha256', $token), 'user' => $account['id'],
                'expires' => (int)floor(microtime(true) * 1000) + 3600000,
            ]);
            sendResetEmail($account, $token);
            logActivity((int)$account['id'], 'password_reset_requested');
        }
        render('forgot', ['title' => 'Reset password', 'sent' => true]);
        return true;
    }
    if (preg_match('~^/reset/([a-f0-9]{64})$~', $path, $match) && $method === 'GET') {
        if (!validResetToken($match[1])) abortPage(400, 'Link expired', 'This reset link has expired or was already used. Request a new one.');
        render('reset', ['title' => 'Choose a new password', 'token' => $match[1], 'error' => null]);
        return true;
    }
    if (preg_match('~^/reset/([a-f0-9]{64})$~', $path, $match) && $method === 'POST') {
        $reset = validResetToken($match[1]);
        if (!$reset) abortPage(400, 'Link expired', 'This reset link has expired or was already used. Request a new one.');
        $password = (string)($_POST['password'] ?? '');
        if (strlen($password) < 8 || strlen($password) > 72 || $password !== (string)($_POST['confirm'] ?? '')) {
            http_response_code(400);
            render('reset', ['title' => 'Choose a new password', 'token' => $match[1], 'error' => 'Use 8 to 72 characters and make sure both passwords match.']);
            return true;
        }
        db()->beginTransaction();
        try {
            query('UPDATE users SET password_hash = :password WHERE id = :id', ['password' => password_hash($password, PASSWORD_DEFAULT), 'id' => $reset['user_id']]);
            query('DELETE FROM reset_tokens WHERE user_id = :id', ['id' => $reset['user_id']]);
            query('DELETE FROM sessions WHERE user_id = :id', ['id' => $reset['user_id']]);
            db()->commit();
        } catch (Throwable $error) {
            db()->rollBack();
            throw $error;
        }
        logActivity((int)$reset['user_id'], 'password_reset');
        flash('ok', 'Password changed. Log in with your new password.');
        redirect('/login');
    }
    if ($path === '/verify' && $method === 'GET') {
        $code = strtoupper(mb_substr(trim((string)($_GET['code'] ?? '')), 0, 40));
        if ($code !== '') redirect('/verify/' . rawurlencode($code));
        render('verify', ['title' => 'Verify a certificate', 'cert' => null, 'code' => '', 'searched' => false]);
        return true;
    }
    if (preg_match('~^/verify/([^/]+)$~', $path, $match) && $method === 'GET') {
        $code = strtoupper(mb_substr(trim(rawurldecode($match[1])), 0, 40));
        $cert = one(
            "SELECT c.code, c.issued_at, c.status, u.name, co.title FROM certificates c
             JOIN users u ON u.id = c.user_id JOIN courses co ON co.id = c.course_id
             WHERE c.code = :code AND c.status IN ('issued', 'revoked')",
            ['code' => $code]
        );
        render('verify', ['title' => 'Verify a certificate', 'cert' => $cert, 'code' => $code, 'searched' => true]);
        return true;
    }
    if ($path === '/leaderboard' && $method === 'GET') {
        $rows = all(
            "SELECT u.id, u.name, u.points,
             (SELECT COUNT(*) FROM certificates c WHERE c.user_id = u.id AND c.status = 'issued') AS certs
             FROM users u WHERE u.role = 'learner' AND u.active = TRUE AND u.points > 0
             ORDER BY u.points DESC, u.id LIMIT 20"
        );
        foreach ($rows as &$row) $row['label'] = shortName($row['name']);
        unset($row);
        render('leaderboard', ['title' => 'Leaderboard', 'rows' => $rows]);
        return true;
    }
    if ($path === '/data-saver' && $method === 'POST') {
        $on = ($_COOKIE['ds'] ?? '') === '1';
        setcookie('ds', $on ? '0' : '1', [
            'expires' => time() + 365 * 86400, 'path' => '/',
            'secure' => config('COOKIE_SECURE') === 'true', 'httponly' => true, 'samesite' => 'Lax',
        ]);
        $referer = (string)($_SERVER['HTTP_REFERER'] ?? '/');
        $back = safeNext((string)(parse_url($referer, PHP_URL_PATH) ?: '/') . (!empty(parse_url($referer, PHP_URL_QUERY)) ? '?' . parse_url($referer, PHP_URL_QUERY) : '')) ?? '/';
        redirect($back);
    }
    if ($path === '/profile' && $method === 'GET') {
        requireAuth();
        render('profile', ['title' => 'My profile', 'errors' => [], 'networks' => NETWORKS]);
        return true;
    }
    if ($path === '/profile' && $method === 'POST') {
        requireAuth();
        $name = mb_substr(preg_replace('/\s+/', ' ', trim((string)($_POST['name'] ?? ''))) ?? '', 0, 80);
        $email = strtolower(mb_substr(trim((string)($_POST['email'] ?? '')), 0, 120));
        $phone = normalizePhone((string)($_POST['phone'] ?? ''));
        $network = (string)($_POST['network'] ?? '');
        $errors = [];
        if (count(preg_split('/\s+/', $name) ?: []) < 2) $errors[] = 'Enter your full name (first and last name).';
        if (!$phone) $errors[] = 'Enter a valid Nigerian phone number.';
        if (!in_array($network, NETWORKS, true)) $errors[] = 'Choose your network provider.';
        if (!isEmail($email)) $errors[] = 'Enter a valid email address.';
        elseif (one('SELECT id FROM users WHERE LOWER(email) = :email AND id <> :id', ['email' => $email, 'id' => $GLOBALS['user']['id']])) $errors[] = 'Another account already uses that email.';
        if ($errors) {
            http_response_code(400);
            render('profile', ['title' => 'My profile', 'errors' => $errors, 'networks' => NETWORKS]);
        } else {
            query('UPDATE users SET name=:name, phone=:phone, network=:network, email=:email, whatsapp_optin=:whatsapp WHERE id=:id', [
                'name' => $name, 'phone' => $phone, 'network' => $network, 'email' => $email,
                'whatsapp' => isset($_POST['whatsapp']) ? 1 : 0, 'id' => $GLOBALS['user']['id'],
            ]);
            flash('ok', 'Profile saved.');
            redirect('/profile');
        }
        return true;
    }
    if ($path === '/profile/password' && $method === 'POST') {
        requireAuth();
        $account = one('SELECT password_hash FROM users WHERE id = :id', ['id' => $GLOBALS['user']['id']]);
        $newPassword = (string)($_POST['password'] ?? '');
        if (!password_verify(substr((string)($_POST['current'] ?? ''), 0, 72), $account['password_hash'])) {
            flash('err', 'Your current password is not correct.');
        } elseif (strlen($newPassword) < 8 || strlen($newPassword) > 72 || $newPassword !== (string)($_POST['confirm'] ?? '')) {
            flash('err', 'Use 8 to 72 characters and make sure both new passwords match.');
        } else {
            query('UPDATE users SET password_hash = :password WHERE id = :id', ['password' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $GLOBALS['user']['id']]);
            query('DELETE FROM sessions WHERE user_id = :id AND token_hash <> :current', ['id' => $GLOBALS['user']['id'], 'current' => $GLOBALS['user']['token_hash']]);
            logActivity((int)$GLOBALS['user']['id'], 'password_changed');
            flash('ok', 'Password changed.');
        }
        redirect('/profile');
    }
    return false;
}

function validResetToken(string $token): ?array
{
    return one('SELECT * FROM reset_tokens WHERE token_hash = :hash AND expires_at > :now', [
        'hash' => hash('sha256', $token), 'now' => (int)floor(microtime(true) * 1000),
    ]);
}

function sendResetEmail(array $account, string $token): void
{
    $link = baseUrl() . '/reset/' . $token;
    $body = "Hello {$account['name']},\n\nUse this link within one hour to choose a new password:\n{$link}\n\nIf you did not ask for this, ignore this email.";
    $host = config('SMTP_HOST');
    if (!$host) {
        error_log("[mail not configured] To: {$account['email']} Reset link: {$link}");
        return;
    }
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) throw new RuntimeException('SMTP email dependencies are missing; run composer install.');
    require_once $autoload;
    if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) throw new RuntimeException('Install PHPMailer to enable SMTP password reset email.');
    $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mailer->isSMTP();
    $mailer->Host = $host;
    $mailer->Port = (int)config('SMTP_PORT', '587');
    $mailer->SMTPAuth = (bool)config('SMTP_USER');
    if ($mailer->SMTPAuth) {
        $mailer->Username = (string)config('SMTP_USER');
        $mailer->Password = (string)config('SMTP_PASS', '');
    }
    if (config('SMTP_SECURE') === 'true') $mailer->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
    elseif ($mailer->Port === 587) $mailer->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $from = (string)config('MAIL_FROM', 'DNI Hub Academy <no-reply@dnihubs.com>');
    if (preg_match('/^(.*?)\s*<([^>]+)>$/', $from, $match)) {
        $mailer->setFrom($match[2], trim($match[1], " \"'"));
    } else {
        $mailer->setFrom($from);
    }
    $mailer->addAddress($account['email'], $account['name']);
    $mailer->Subject = 'Reset your DNI Hub Academy password';
    $mailer->Body = $body;
    $mailer->send();
}
