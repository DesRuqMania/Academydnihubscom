<?php
declare(strict_types=1);

function learningRoute(string $path, string $method): bool
{
    if ($path === '/dashboard' && $method === 'GET') {
        requireAuth();
        $uid = (int)$GLOBALS['user']['id'];
        $enrolments = all(
            'SELECT c.id, c.title, c.slug, c.duration, c.track, e.enrolled_at, e.completed_at,
             (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS total,
             (SELECT COUNT(*) FROM progress p JOIN lessons l ON l.id = p.lesson_id
              WHERE p.user_id = e.user_id AND l.course_id = c.id) AS done
             FROM enrolments e JOIN courses c ON c.id = e.course_id
             WHERE e.user_id = :user ORDER BY e.enrolled_at DESC',
            ['user' => $uid]
        );
        $total = array_sum(array_map(static fn(array $row): int => (int)$row['total'], $enrolments));
        $done = array_sum(array_map(static fn(array $row): int => (int)$row['done'], $enrolments));
        $enrolledIds = array_fill_keys(array_map('intval', array_column($enrolments, 'id')), true);
        $recommended = array_values(array_filter(courseList(), static fn(array $course): bool => !isset($enrolledIds[(int)$course['id']])));
        render('dashboard', [
            'title' => 'My learning',
            'enr' => $enrolments,
            'available' => (int)(one('SELECT COUNT(*) AS c FROM courses WHERE published = TRUE')['c'] ?? 0),
            'overall' => $total ? (int)round($done * 100 / $total) : 0,
            'recommended' => array_slice($recommended, 0, 3),
            'certs' => all(
                "SELECT cert.*, c.title FROM certificates cert JOIN courses c ON c.id = cert.course_id
                 WHERE cert.user_id = :user AND cert.status <> 'revoked' ORDER BY cert.id DESC",
                ['user' => $uid]
            ),
            'scores' => all(
                'SELECT a.score, a.passed, a.submitted_at, l.title AS lesson, c.title AS course
                 FROM attempts a JOIN lessons l ON l.id = a.lesson_id JOIN courses c ON c.id = l.course_id
                 WHERE a.user_id = :user AND a.submitted_at IS NOT NULL ORDER BY a.id DESC LIMIT 6',
                ['user' => $uid]
            ),
            'badges' => all('SELECT * FROM badges WHERE user_id = :user ORDER BY awarded_at', ['user' => $uid]),
            'rank' => (int)(one("SELECT COUNT(*) + 1 AS n FROM users WHERE role = 'learner' AND active = TRUE AND points > :points", ['points' => $GLOBALS['user']['points']])['n'] ?? 1),
        ]);
        return true;
    }

    if (preg_match('~^/courses/([a-z0-9-]+)/enrol$~', $path, $match) && $method === 'POST') {
        requireAuth();
        $course = one('SELECT * FROM courses WHERE slug = :slug AND published = TRUE', ['slug' => $match[1]]);
        if (!$course) return false;
        $insert = query(
            'INSERT INTO enrolments(user_id, course_id) VALUES(:user, :course)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)',
            ['user' => $GLOBALS['user']['id'], 'course' => $course['id']]
        );
        if ($insert->rowCount()) logActivity((int)$GLOBALS['user']['id'], 'enrolled', $course['title']);
        redirect('/learn/' . rawurlencode($course['slug']));
    }

    if (preg_match('~^/learn/([a-z0-9-]+)$~', $path, $match) && $method === 'GET') {
        requireAuth();
        $course = one('SELECT * FROM courses WHERE slug = :slug', ['slug' => $match[1]]);
        if (!$course) return false;
        $enrolled = one('SELECT 1 FROM enrolments WHERE user_id = :user AND course_id = :course', [
            'user' => $GLOBALS['user']['id'], 'course' => $course['id'],
        ]);
        if (!$enrolled && !$GLOBALS['isStaff']) redirect('/courses/' . rawurlencode($course['slug']));
        $lessons = flatLessons(courseTree((int)$course['id']));
        if (!$lessons) {
            flash('err', 'This course has no lessons yet.');
            redirect('/courses/' . rawurlencode($course['slug']));
        }
        $done = doneSet((int)$GLOBALS['user']['id']);
        foreach ($lessons as $lesson) {
            if (!isset($done[(int)$lesson['id']])) {
                redirect('/lesson/' . (int)$lesson['id']);
            }
        }
        redirect('/lesson/' . (int)$lessons[0]['id']);
    }

    if (preg_match('~^/lesson/(\d+)$~', $path, $match) && $method === 'GET') {
        requireAuth();
        $lesson = lessonRow((int)$match[1]);
        if (!$lesson) return false;
        if (!canAccessLesson($lesson)) {
            flash('err', 'Enrol in this course to open its lessons.');
            redirect('/courses/' . rawurlencode($lesson['course_slug']));
        }
        $uid = (int)$GLOBALS['user']['id'];
        $open = settleOpenAttempt($uid, $lesson);
        $attempts = all('SELECT * FROM attempts WHERE user_id = :user AND lesson_id = :lesson AND submitted_at IS NOT NULL ORDER BY id DESC', ['user' => $uid, 'lesson' => $lesson['id']]);
        $modules = courseTree((int)$lesson['course_id']);
        $allLessons = flatLessons($modules);
        $index = 0;
        foreach ($allLessons as $i => $item) if ((int)$item['id'] === (int)$lesson['id']) $index = $i;
        $done = doneSet($uid);
        $doneCount = count(array_filter($allLessons, static fn(array $row): bool => isset($done[(int)$row['id']])));
        render('lesson', [
            'title' => $lesson['title'], 'lesson' => $lesson, 'doneCount' => $doneCount,
            'total' => count($allLessons), 'prev' => $allLessons[$index - 1] ?? null,
            'next' => $allLessons[$index + 1] ?? null, 'video' => parseVideoUrl($lesson['video_url']),
            'open' => $open, 'attempts' => $attempts, 'used' => count($attempts),
            'best' => max(array_map(static fn(array $row): int => (int)($row['score'] ?? 0), $attempts) ?: [0]),
        ]);
        return true;
    }
    if (preg_match('~^/lesson/(\d+)/complete$~', $path, $match) && $method === 'POST') {
        requireAuth();
        $lesson = lessonRow((int)$match[1]);
        if (!$lesson) return false;
        if (!canAccessLesson($lesson)) redirect('/courses/' . rawurlencode($lesson['course_slug']));
        if ((int)$lesson['qcount'] > 0) {
            flash('err', 'Pass the assessment to complete this lesson.');
            redirect('/lesson/' . (int)$lesson['id']);
        }
        $certificate = completeLesson((int)$GLOBALS['user']['id'], $lesson);
        if ($certificate) {
            flash('ok', $certificate['status'] === 'issued' ? 'Course complete. Your certificate is ready.' : 'Course complete. Your certificate will be available after approval.');
            redirect('/dashboard');
        }
        $allLessons = flatLessons(courseTree((int)$lesson['course_id']));
        foreach ($allLessons as $i => $item) if ((int)$item['id'] === (int)$lesson['id']) {
            redirect('/lesson/' . (int)($allLessons[$i + 1]['id'] ?? $lesson['id']));
        }
        redirect('/lesson/' . (int)$lesson['id']);
    }
    if (preg_match('~^/lesson/(\d+)/quiz/start$~', $path, $match) && $method === 'POST') {
        requireAuth();
        $lesson = lessonRow((int)$match[1]);
        if (!$lesson) return false;
        if (!canAccessLesson($lesson)) redirect('/courses/' . rawurlencode($lesson['course_slug']));
        if (!questionsFor((int)$lesson['id'])) redirect('/lesson/' . (int)$lesson['id']);
        $attempt = settleOpenAttempt((int)$GLOBALS['user']['id'], $lesson);
        if (!$attempt) {
            $used = (int)(one('SELECT COUNT(*) AS c FROM attempts WHERE user_id = :user AND lesson_id = :lesson AND submitted_at IS NOT NULL', [
                'user' => $GLOBALS['user']['id'], 'lesson' => $lesson['id'],
            ])['c'] ?? 0);
            if ((int)$lesson['max_attempts'] && $used >= (int)$lesson['max_attempts']) {
                flash('err', 'You have used all attempts for this assessment.');
                redirect('/lesson/' . (int)$lesson['id']);
            }
            query('INSERT INTO attempts(user_id, lesson_id, started_at, draft) VALUES(:user, :lesson, :started, :draft)', [
                'user' => $GLOBALS['user']['id'], 'lesson' => $lesson['id'],
                'started' => (int)floor(microtime(true) * 1000), 'draft' => '{}',
            ]);
        }
        redirect('/lesson/' . (int)$lesson['id'] . '/quiz');
    }
    if (preg_match('~^/lesson/(\d+)/quiz$~', $path, $match) && $method === 'GET') {
        requireAuth();
        $lesson = lessonRow((int)$match[1]);
        if (!$lesson) return false;
        if (!canAccessLesson($lesson)) redirect('/courses/' . rawurlencode($lesson['course_slug']));
        $attempt = settleOpenAttempt((int)$GLOBALS['user']['id'], $lesson);
        if (!$attempt) redirect('/lesson/' . (int)$lesson['id']);
        $questions = questionsFor((int)$lesson['id']);
        $draft = json_decode((string)$attempt['draft'], true) ?: [];
        render('quiz', [
            'title' => $lesson['title'] . ' assessment', 'lesson' => $lesson, 'questions' => $questions,
            'draft' => $draft, 'deadline' => (int)$lesson['time_limit'] ? (int)$attempt['started_at'] + (int)$lesson['time_limit'] * 60000 : 0,
        ]);
        return true;
    }
    if (preg_match('~^/lesson/(\d+)/quiz/save$~', $path, $match) && $method === 'POST') {
        requireAuth();
        $attempt = openAttempt((int)$GLOBALS['user']['id'], (int)$match[1]);
        if ($attempt) {
            query('UPDATE attempts SET draft = :draft WHERE id = :id', [
                'draft' => json_encode(pickAnswers($_POST), JSON_THROW_ON_ERROR), 'id' => $attempt['id'],
            ]);
        }
        http_response_code(204);
        return true;
    }
    if (preg_match('~^/lesson/(\d+)/quiz/submit$~', $path, $match) && $method === 'POST') {
        requireAuth();
        $lesson = lessonRow((int)$match[1]);
        if (!$lesson) return false;
        if (!canAccessLesson($lesson)) redirect('/courses/' . rawurlencode($lesson['course_slug']));
        $attempt = openAttempt((int)$GLOBALS['user']['id'], (int)$lesson['id']);
        if (!$attempt) redirect('/lesson/' . (int)$lesson['id']);
        $late = (int)$lesson['time_limit'] && (int)floor(microtime(true) * 1000) > (int)$attempt['started_at'] + (int)$lesson['time_limit'] * 60000 + 30000;
        $answers = $late ? (json_decode((string)$attempt['draft'], true) ?: []) : pickAnswers($_POST);
        finalizeAttempt($attempt, $lesson, $answers, (bool)$late);
        redirect('/lesson/' . (int)$lesson['id'] . '/quiz/result/' . (int)$attempt['id']);
    }
    if (preg_match('~^/lesson/(\d+)/quiz/result/(\d+)$~', $path, $match) && $method === 'GET') {
        requireAuth();
        $lesson = lessonRow((int)$match[1]);
        $attempt = $lesson ? one('SELECT * FROM attempts WHERE id = :id AND user_id = :user AND lesson_id = :lesson AND submitted_at IS NOT NULL', [
            'id' => (int)$match[2], 'user' => $GLOBALS['user']['id'], 'lesson' => $lesson['id'],
        ]) : null;
        if (!$attempt) return false;
        $allLessons = flatLessons(courseTree((int)$lesson['course_id']));
        $next = null;
        foreach ($allLessons as $i => $item) if ((int)$item['id'] === (int)$lesson['id']) $next = $allLessons[$i + 1] ?? null;
        $answers = json_decode((string)$attempt['answers'], true) ?: [];
        render('quiz_result', [
            'title' => 'Assessment result', 'lesson' => $lesson, 'attempt' => $attempt,
            'grade' => gradeQuestions(questionsFor((int)$lesson['id']), $answers), 'next' => $next,
            'feedback' => dbBool($lesson['show_feedback']),
            'certificate' => one("SELECT * FROM certificates WHERE user_id = :user AND course_id = :course AND status <> 'revoked'", [
                'user' => $GLOBALS['user']['id'], 'course' => $lesson['course_id'],
            ]),
        ]);
        return true;
    }
    if (preg_match('~^/certificate/([A-Za-z0-9-]+)/download$~', $path, $match) && $method === 'GET') {
        requireAuth();
        $certificate = one(
            'SELECT c.*, u.name AS user_name, co.title AS course_title
             FROM certificates c JOIN users u ON u.id = c.user_id JOIN courses co ON co.id = c.course_id
             WHERE c.code = :code',
            ['code' => strtoupper($match[1])]
        );
        if (!$certificate || ((int)$certificate['user_id'] !== (int)$GLOBALS['user']['id'] && !$GLOBALS['isAdmin'])) return false;
        if ($certificate['status'] !== 'issued' && !$GLOBALS['isAdmin']) {
            abortPage(403, 'Certificate not available', $certificate['status'] === 'pending'
                ? 'Your certificate is waiting for approval from DNI Hub.' : 'This certificate is no longer valid.');
        }
        renderCertificatePdf($certificate, $GLOBALS['cfg']);
        return true;
    }
    return false;
}

function lessonRow(int $id): ?array
{
    return one(
        'SELECT l.*, m.title AS module_title, c.title AS course_title, c.slug AS course_slug, c.published,
         (SELECT COUNT(*) FROM questions q WHERE q.lesson_id = l.id) AS qcount
         FROM lessons l JOIN modules m ON m.id = l.module_id JOIN courses c ON c.id = l.course_id WHERE l.id = :id',
        ['id' => $id]
    );
}

function canAccessLesson(array $lesson): bool
{
    return $GLOBALS['isStaff'] || (
        dbBool($lesson['published']) &&
        one('SELECT 1 FROM enrolments WHERE user_id = :user AND course_id = :course', [
            'user' => $GLOBALS['user']['id'], 'course' => $lesson['course_id'],
        ]) !== null
    );
}

function questionsFor(int $lessonId): array
{
    return all('SELECT * FROM questions WHERE lesson_id = :id ORDER BY position, id', ['id' => $lessonId]);
}

function openAttempt(int $userId, int $lessonId): ?array
{
    return one('SELECT * FROM attempts WHERE user_id = :user AND lesson_id = :lesson AND submitted_at IS NULL ORDER BY id DESC LIMIT 1', [
        'user' => $userId, 'lesson' => $lessonId,
    ]);
}

function settleOpenAttempt(int $userId, array $lesson): ?array
{
    $attempt = openAttempt($userId, (int)$lesson['id']);
    if ($attempt && (int)$lesson['time_limit'] && (int)floor(microtime(true) * 1000) > (int)$attempt['started_at'] + (int)$lesson['time_limit'] * 60000 + 30000) {
        finalizeAttempt($attempt, $lesson, json_decode((string)$attempt['draft'], true) ?: [], true);
        return null;
    }
    return $attempt;
}

function pickAnswers(array $body): array
{
    $answers = [];
    foreach ($body as $key => $value) {
        if (preg_match('/^q_\d+$/', (string)$key) && is_string($value)) {
            $answers[$key] = mb_substr($value, 0, 300);
        }
    }
    return $answers;
}

function normalizeAnswer(string $answer): string
{
    $answer = mb_strtolower($answer);
    $answer = preg_replace('/[^\p{L}\p{N}\s]/u', '', $answer) ?? '';
    return trim(preg_replace('/\s+/', ' ', $answer) ?? '');
}

function gradeQuestions(array $questions, array $answers): array
{
    $right = 0;
    $detail = [];
    foreach ($questions as $question) {
        $given = (string)($answers['q_' . $question['id']] ?? '');
        if ($question['type'] === 'short') {
            $accepted = array_map('normalizeAnswer', explode('|', $question['answer']));
            $correct = $given !== '' && in_array(normalizeAnswer($given), $accepted, true);
        } else {
            $correct = $given !== '' && strtolower($given) === strtolower((string)$question['answer']);
        }
        if ($correct) $right++;
        $detail[] = ['question' => $question, 'given' => $given, 'ok' => $correct];
    }
    $total = count($questions);
    return ['score' => $total ? (int)round($right * 100 / $total) : 0, 'right' => $right, 'total' => $total, 'detail' => $detail];
}

function correctText(array $question): string
{
    if ($question['type'] === 'mcq') {
        $options = json_decode((string)$question['options'], true) ?: [];
        return (string)($options[(int)$question['answer']] ?? '');
    }
    return $question['type'] === 'tf' ? ($question['answer'] === 'true' ? 'True' : 'False') : explode('|', $question['answer'])[0];
}

function finalizeAttempt(array $attempt, array $lesson, array $answers, bool $timedOut): void
{
    $grade = gradeQuestions(questionsFor((int)$lesson['id']), $answers);
    $passed = $grade['score'] >= (int)$lesson['pass_mark'];
    db()->beginTransaction();
    try {
        $priorPass = one('SELECT 1 FROM attempts WHERE user_id = :user AND lesson_id = :lesson AND passed = TRUE LIMIT 1', [
            'user' => $attempt['user_id'], 'lesson' => $lesson['id'],
        ]);
        query(
            'UPDATE attempts SET submitted_at = :submitted, answers = :answers,
             score = :score, passed = :passed, timed_out = :timed_out WHERE id = :id',
            [
                'submitted' => (int)floor(microtime(true) * 1000),
                'answers' => json_encode($answers, JSON_THROW_ON_ERROR),
                'score' => $grade['score'], 'passed' => $passed ? 1 : 0,
                'timed_out' => $timedOut ? 1 : 0, 'id' => $attempt['id'],
            ]
        );
        logActivity((int)$attempt['user_id'], 'assessment_submitted', $lesson['title'] . ': ' . $grade['score'] . '%');
        if ($passed) {
            if (!$priorPass) addPoints((int)$attempt['user_id'], 20);
            if ($grade['score'] === 100) awardBadge((int)$attempt['user_id'], 'perfect-score', 'Scored 100% on an assessment');
            completeLesson((int)$attempt['user_id'], $lesson);
        }
        db()->commit();
    } catch (Throwable $error) {
        db()->rollBack();
        throw $error;
    }
}

function completeLesson(int $userId, array $lesson): ?array
{
    $work = static function () use ($userId, $lesson): ?array {
        $insert = query(
            'INSERT INTO progress(user_id, lesson_id) VALUES(:user, :lesson)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)',
            ['user' => $userId, 'lesson' => $lesson['id']]
        );
        if ($insert->rowCount()) {
            addPoints($userId, 10);
            logActivity($userId, 'lesson_completed', $lesson['title']);
            awardBadge($userId, 'first-step', 'First lesson completed');
        }
        $total = (int)(one('SELECT COUNT(*) AS c FROM lessons WHERE course_id = :course', ['course' => $lesson['course_id']])['c'] ?? 0);
        $done = (int)(one('SELECT COUNT(*) AS c FROM progress p JOIN lessons l ON l.id = p.lesson_id WHERE p.user_id = :user AND l.course_id = :course', [
            'user' => $userId, 'course' => $lesson['course_id'],
        ])['c'] ?? 0);
        if (!$total || $done < $total) return null;
        $enrolment = one('SELECT completed_at FROM enrolments WHERE user_id = :user AND course_id = :course FOR UPDATE', [
            'user' => $userId, 'course' => $lesson['course_id'],
        ]);
        if (!$enrolment || $enrolment['completed_at']) return null;
        query('UPDATE enrolments SET completed_at = CURRENT_TIMESTAMP WHERE user_id = :user AND course_id = :course', [
            'user' => $userId, 'course' => $lesson['course_id'],
        ]);
        addPoints($userId, 100);
        awardBadge($userId, 'graduate', 'Completed a course');
        $status = setting('cert_approval', 'auto') === 'manual' ? 'pending' : 'issued';
        $code = 'DNIA-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(6)), 0, 8));
        query(
            'INSERT INTO certificates(code, user_id, course_id, status) VALUES(:code, :user, :course, :status)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)',
            ['code' => $code, 'user' => $userId, 'course' => $lesson['course_id'], 'status' => $status]
        );
        logActivity($userId, 'course_completed', 'course ' . $lesson['course_id'] . ', certificate ' . $status);
        return ['status' => $status, 'code' => $code];
    };

    if (db()->inTransaction()) return $work();
    db()->beginTransaction();
    try {
        $result = $work();
        db()->commit();
        return $result;
    } catch (Throwable $error) {
        db()->rollBack();
        throw $error;
    }
}

function parseVideoUrl(string $input): ?array
{
    $url = parse_url(trim($input));
    if (!$url || !in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true)) return null;
    $host = strtolower(preg_replace('/^(www\.|m\.)/', '', $url['host'] ?? '') ?? '');
    parse_str($url['query'] ?? '', $query);
    $youtube = static function (?string $id): ?array {
        return $id && preg_match('/^[\w-]{11}$/', $id)
            ? ['provider' => 'youtube', 'src' => 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0'] : null;
    };
    if ($host === 'youtu.be') return $youtube(explode('/', trim($url['path'] ?? '', '/'))[0] ?? null);
    if (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
        if (($url['path'] ?? '') === '/watch') return $youtube($query['v'] ?? null);
        if (preg_match('~^/(?:embed|shorts|live)/([\w-]{11})~', $url['path'] ?? '', $match)) return $youtube($match[1]);
    }
    if (in_array($host, ['facebook.com', 'fb.watch'], true)) {
        $href = ($url['path'] ?? '') === '/plugins/video.php' ? ($query['href'] ?? '') : $input;
        if ($href) return ['provider' => 'facebook', 'src' => 'https://www.facebook.com/plugins/video.php?show_text=false&width=560&href=' . rawurlencode($href)];
    }
    return null;
}

function renderCertificatePdf(array $certificate, array $settings): never
{
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        error_log('Certificate rendering dependencies are missing; run composer install.');
        abortPage(503, 'Certificates unavailable', 'PDF certificates are not available yet. Please contact DNI Hub.');
    }
    require_once $autoload;
    if (!class_exists(\Dompdf\Dompdf::class) || !class_exists(\Endroid\QrCode\QrCode::class)) {
        error_log('Install the configured PDF and QR Composer packages before downloading certificates.');
        abortPage(503, 'Certificates unavailable', 'PDF certificates are not available yet. Please contact DNI Hub.');
    }
    $url = baseUrl() . '/verify/' . rawurlencode($certificate['code']);
    $qr = \Endroid\QrCode\QrCode::create($url)->setSize(180)->setMargin(6);
    $qrData = (new \Endroid\QrCode\Writer\PngWriter())->write($qr)->getDataUri();
    $logoPath = dirname(__DIR__) . '/public/img/logo.jpeg';
    if (!is_file($logoPath)) $logoPath = dirname(__DIR__) . '/public/img/logo.png';
    $logo = is_file($logoPath) ? 'data:image/' . (str_ends_with($logoPath, '.png') ? 'png' : 'jpeg') . ';base64,' . base64_encode((string)file_get_contents($logoPath)) : '';
    $signaturePath = dirname(__DIR__) . '/public/img/signature.png';
    $signature = is_file($signaturePath) ? 'data:image/png;base64,' . base64_encode((string)file_get_contents($signaturePath)) : '';
    $html = '<!doctype html><html><meta charset="UTF-8"><style>
      @page{margin:0}body{font-family:DejaVu Sans,sans-serif;color:#10231c;text-align:center;padding:35px}
      .border{border:4px solid #0B5D45;padding:30px;height:690px}.inner{border:1px solid #F2A71B;height:100%;padding:22px}
      .brand{color:#0B5D45;font-weight:bold;letter-spacing:3px;margin:10px}.muted{color:#4F645B}
      h1{font-size:36px;margin:24px}.name{font-size:30px;font-weight:bold;margin:22px}
      .course{font-size:23px;color:#0B5D45;font-weight:bold;margin:20px}
      img.logo{height:55px}img.qr{height:105px;width:105px}img.signature{height:34px;max-width:180px}.sign{position:absolute;right:60px;bottom:55px;width:230px}
      .date{position:absolute;left:65px;bottom:65px;width:220px}
    </style><div class="border"><div class="inner">'
      . ($logo ? '<img class="logo" src="' . $logo . '">' : '')
      . '<div class="brand">DNI HUB ACADEMY</div><div class="muted">Digital Nasarawa Innovation Hub</div>
      <h1>Certificate of Completion</h1><p class="muted">This certifies that</p><div class="name">' . h($certificate['user_name'])
      . '</div><p class="muted">has successfully completed the course</p><div class="course">' . h($certificate['course_title'])
      . '</div><img class="qr" src="' . $qrData . '"><p class="muted">Scan to verify · ' . h($certificate['code'])
      . '</p><div class="date"><b>' . h(fmtDate($certificate['issued_at'])) . '</b><hr>Date of completion</div>
      <div class="sign">' . ($signature ? '<img class="signature" src="' . $signature . '">' : '')
      . '<b>' . h($settings['signatory_name'] ?? 'Hub Founder') . '</b><hr>'
      . h($settings['signatory_title'] ?? 'Digital Nasarawa Innovation Hub') . '</div></div></div></html>';
    $pdf = new \Dompdf\Dompdf();
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4', 'landscape');
    $pdf->render();
    logActivity((int)$GLOBALS['user']['id'], 'certificate_downloaded', $certificate['code']);
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="DNI-Hub-Academy-' . $certificate['code'] . '.pdf"');
    echo $pdf->output();
    exit;
}
