<?php
declare(strict_types=1);

function adminRoute(string $path, string $method): bool
{
    if (!str_starts_with($path, '/admin')) return false;
    requireRole(['admin', 'instructor']);
    $adminOnly = static function (): void {
        requireRole(['admin']);
    };

    if ($path === '/admin' && $method === 'GET') {
        $count = static fn(string $sql): int => (int)(one($sql)['c'] ?? 0);
        $registered = all(
            "SELECT DATE_FORMAT(DATE(created_at), '%Y-%m-%d') AS d, COUNT(*) AS c
             FROM users WHERE role = 'learner' AND created_at >= CURRENT_DATE - INTERVAL 13 DAY
             GROUP BY DATE(created_at)"
        );
        $byDay = array_column($registered, 'c', 'd');
        $days = [];
        for ($offset = 13; $offset >= 0; $offset--) {
            $date = date('Y-m-d', strtotime("-{$offset} days"));
            $days[] = ['d' => $date, 'c' => (int)($byDay[$date] ?? 0)];
        }
        $learners = $count("SELECT COUNT(*) AS c FROM users WHERE role = 'learner'");
        $enrolments = $count('SELECT COUNT(*) AS c FROM enrolments');
        $completions = $count('SELECT COUNT(*) AS c FROM enrolments WHERE completed_at IS NOT NULL');
        render('admin/index', [
            'title' => 'Admin', 'days' => $days, 'maxDay' => max(1, ...array_column($days, 'c')),
            'stats' => [
                'learners' => $learners,
                'active' => $count("SELECT COUNT(*) AS c FROM users WHERE role = 'learner' AND last_seen >= CURRENT_TIMESTAMP - INTERVAL 30 DAY"),
                'enrolments' => $enrolments,
                'completions' => $completions,
                'rate' => $enrolments ? (int)round($completions * 100 / $enrolments) : 0,
                'certs' => $count("SELECT COUNT(*) AS c FROM certificates WHERE status = 'issued'"),
                'pending' => $count("SELECT COUNT(*) AS c FROM certificates WHERE status = 'pending'"),
            ],
        ]);
        return true;
    }

    if ($path === '/admin/courses' && $method === 'GET') {
        render('admin/courses', [
            'title' => 'Courses',
            'courses' => all(
                'SELECT c.*, cat.name AS cat_name,
                 (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lessons,
                 (SELECT COUNT(*) FROM enrolments e WHERE e.course_id = c.id) AS enrolled
                 FROM courses c LEFT JOIN categories cat ON cat.id = c.category_id ORDER BY c.id DESC'
            ),
            'cats' => all('SELECT * FROM categories ORDER BY name'),
        ]);
        return true;
    }
    if ($path === '/admin/categories' && $method === 'POST') {
        $name = adminText($_POST['name'] ?? '', 60);
        if ($name !== '') {
            try {
                query('INSERT INTO categories(name, slug) VALUES(:name, :slug)', ['name' => $name, 'slug' => uniqueSlug('categories', $name)]);
                flash('ok', 'Category added.');
            } catch (PDOException $error) {
                if ($error->getCode() !== '23000') throw $error;
                flash('err', 'That category already exists.');
            }
        }
        redirect('/admin/courses');
    }
    if ($path === '/admin/courses' && $method === 'POST') {
        $title = adminText($_POST['title'] ?? '', 120);
        $image = uploadCourseImage();
        if (!$title) {
            discardUploadedImage($image);
            flash('err', 'Enter a course title.');
            redirect('/admin/courses');
        }
        $courseId = insertAndGetId(
            "INSERT INTO courses(title, slug, category_id, description, objectives, track, image_path)
             VALUES(:title, :slug, :category, '', '', :track, :image)",
            [
                'title' => $title, 'slug' => uniqueSlug('courses', $title),
                'category' => positiveInt($_POST['category_id'] ?? null),
                'track' => ($_POST['track'] ?? '') === 'structured' ? 'structured' : 'self-paced',
                'image' => $image['url'] ?? '',
            ]
        );
        createFinalAssessment($courseId);
        logActivity((int)$GLOBALS['user']['id'], 'course_created', $title);
        redirect('/admin/courses/' . $courseId);
    }
    if (preg_match('~^/admin/courses/(\d+)$~', $path, $match) && $method === 'GET') {
        $course = one('SELECT * FROM courses WHERE id = :id', ['id' => (int)$match[1]]);
        if (!$course) return false;
        render('admin/course', [
            'title' => 'Edit ' . $course['title'], 'c' => $course,
            'mods' => courseTree((int)$course['id']), 'cats' => all('SELECT * FROM categories ORDER BY name'),
            'finalAssessment' => finalAssessment((int)$course['id']),
        ]);
        return true;
    }
    if (preg_match('~^/admin/courses/(\d+)$~', $path, $match) && $method === 'POST') {
        $course = one('SELECT * FROM courses WHERE id = :id', ['id' => (int)$match[1]]);
        if (!$course) return false;
        $title = adminText($_POST['title'] ?? '', 120);
        $image = uploadCourseImage();
        if (!$title) {
            discardUploadedImage($image);
            flash('err', 'Enter a course title.');
            redirect('/admin/courses/' . (int)$course['id']);
        }
        $final = finalAssessment((int)$course['id']);
        $blocked = isset($_POST['published']) && (!$final || (int)$final['question_count'] === 0);
        $imagePath = $image['url'] ?? $course['image_path'];
        query(
            'UPDATE courses SET title=:title, slug=:slug, category_id=:category, summary=:summary,
             description=:description, objectives=:objectives, duration=:duration, instructor=:instructor,
             track=:track, cohort_note=:cohort, published=:published, image_path=:image WHERE id=:id',
            [
                'title' => $title, 'slug' => uniqueSlug('courses', $title, (int)$course['id']),
                'category' => positiveInt($_POST['category_id'] ?? null),
                'summary' => adminText($_POST['summary'] ?? '', 300), 'description' => adminLong($_POST['description'] ?? ''),
                'objectives' => adminLong($_POST['objectives'] ?? ''), 'duration' => adminText($_POST['duration'] ?? '', 60),
                'instructor' => adminText($_POST['instructor'] ?? '', 120),
                'track' => ($_POST['track'] ?? '') === 'structured' ? 'structured' : 'self-paced',
                'cohort' => adminText($_POST['cohort_note'] ?? '', 300),
                'published' => isset($_POST['published']) && !$blocked ? 1 : 0,
                'image' => $imagePath, 'id' => $course['id'],
            ]
        );
        if ($image && $imagePath !== $course['image_path']) removeCourseImage((string)$course['image_path']);
        logActivity((int)$GLOBALS['user']['id'], 'course_updated', $title);
        flash($blocked ? 'err' : 'ok', $blocked
            ? 'Course saved as a draft. Add at least one final assessment question before publishing.'
            : 'Course saved.');
        redirect('/admin/courses/' . (int)$course['id']);
    }
    if (preg_match('~^/admin/courses/(\d+)/delete$~', $path, $match) && $method === 'POST') {
        $adminOnly();
        $course = one('SELECT * FROM courses WHERE id = :id', ['id' => (int)$match[1]]);
        if (!$course) return false;
        query('DELETE FROM courses WHERE id = :id', ['id' => $course['id']]);
        removeCourseImage((string)$course['image_path']);
        logActivity((int)$GLOBALS['user']['id'], 'course_deleted', (string)$course['id']);
        flash('ok', 'Course deleted.');
        redirect('/admin/courses');
    }
    if (preg_match('~^/admin/courses/(\d+)/modules$~', $path, $match) && $method === 'POST') {
        $courseId = (int)$match[1];
        $title = adminText($_POST['title'] ?? '', 120);
        if ($title) query(
            'INSERT INTO modules(course_id, title, position)
             SELECT :course, :title, COALESCE(MAX(position), 0) + 1 FROM modules WHERE course_id = :course_for_max',
            ['course' => $courseId, 'title' => $title, 'course_for_max' => $courseId]
        );
        redirect('/admin/courses/' . $courseId);
    }
    if (preg_match('~^/admin/modules/(\d+)$~', $path, $match) && $method === 'POST') {
        $module = one('SELECT * FROM modules WHERE id = :id', ['id' => (int)$match[1]]);
        if (!$module) return false;
        query('UPDATE modules SET title = :title, position = :position WHERE id = :id', [
            'title' => adminText($_POST['title'] ?? '', 120) ?: $module['title'],
            'position' => boundedInt($_POST['position'] ?? null, 0, 999, (int)$module['position']),
            'id' => $module['id'],
        ]);
        redirect('/admin/courses/' . (int)$module['course_id']);
    }
    if (preg_match('~^/admin/modules/(\d+)/delete$~', $path, $match) && $method === 'POST') {
        $module = one('SELECT * FROM modules WHERE id = :id', ['id' => (int)$match[1]]);
        if (!$module) return false;
        if (one('SELECT id FROM lessons WHERE module_id = :id AND is_final_assessment = TRUE LIMIT 1', ['id' => $module['id']])) {
            flash('err', 'The final assessment module cannot be deleted.');
            redirect('/admin/courses/' . (int)$module['course_id']);
        }
        query('DELETE FROM modules WHERE id = :id', ['id' => $module['id']]);
        redirect('/admin/courses/' . (int)$module['course_id']);
    }
    if (preg_match('~^/admin/modules/(\d+)/lessons$~', $path, $match) && $method === 'POST') {
        $module = one('SELECT * FROM modules WHERE id = :id', ['id' => (int)$match[1]]);
        if (!$module) return false;
        $title = adminText($_POST['title'] ?? '', 120);
        if (!$title) redirect('/admin/courses/' . (int)$module['course_id']);
        $position = (int)(one('SELECT COALESCE(MAX(position), 0) + 1 AS p FROM lessons WHERE module_id = :id', ['id' => $module['id']])['p'] ?? 1);
        $lessonId = insertAndGetId(
            'INSERT INTO lessons(module_id, course_id, title, body, resources, position, pass_mark)
             VALUES(:module, :course, :title, :body, :resources, :position, :mark)',
            ['module' => $module['id'], 'course' => $module['course_id'], 'title' => $title, 'body' => '', 'resources' => '', 'position' => $position, 'mark' => (int)setting('default_pass_mark', '60')]
        );
        redirect('/admin/lessons/' . $lessonId);
    }
    if (preg_match('~^/admin/lessons/(\d+)$~', $path, $match) && $method === 'GET') {
        $lesson = adminLesson((int)$match[1]);
        if (!$lesson) return false;
        render('admin/lesson', [
            'title' => 'Edit ' . $lesson['title'], 'l' => $lesson,
            'modules' => all('SELECT * FROM modules WHERE course_id = :course ORDER BY position, id', ['course' => $lesson['course_id']]),
            'questions' => all('SELECT * FROM questions WHERE lesson_id = :lesson ORDER BY position, id', ['lesson' => $lesson['id']]),
        ]);
        return true;
    }
    if (preg_match('~^/admin/lessons/(\d+)$~', $path, $match) && $method === 'POST') {
        $lesson = adminLesson((int)$match[1]);
        if (!$lesson) return false;
        $video = adminText($_POST['video_url'] ?? '', 500);
        if ($video && !parseVideoUrl($video)) {
            flash('err', 'That video link is not supported. Paste a YouTube or Facebook video link.');
            redirect('/admin/lessons/' . (int)$lesson['id']);
        }
        $moduleId = positiveInt($_POST['module_id'] ?? null);
        $module = $moduleId ? one('SELECT id FROM modules WHERE id = :id AND course_id = :course', ['id' => $moduleId, 'course' => $lesson['course_id']]) : null;
        query(
            'UPDATE lessons SET title=:title, module_id=:module, video_url=:video, body=:body, resources=:resources,
             position=:position, pass_mark=:mark, time_limit=:time, max_attempts=:attempts, show_feedback=:feedback WHERE id=:id',
            [
                'title' => adminText($_POST['title'] ?? '', 120) ?: $lesson['title'],
                'module' => $module['id'] ?? $lesson['module_id'], 'video' => $video,
                'body' => adminLong($_POST['body'] ?? ''), 'resources' => adminLong($_POST['resources'] ?? ''),
                'position' => boundedInt($_POST['position'] ?? null, 0, 999, (int)$lesson['position']),
                'mark' => boundedInt($_POST['pass_mark'] ?? null, 0, 100, 60),
                'time' => boundedInt($_POST['time_limit'] ?? null, 0, 300, 0),
                'attempts' => boundedInt($_POST['max_attempts'] ?? null, 0, 50, 0),
                'feedback' => isset($_POST['show_feedback']) ? 1 : 0, 'id' => $lesson['id'],
            ]
        );
        flash('ok', 'Lesson saved.');
        redirect('/admin/lessons/' . (int)$lesson['id']);
    }
    if (preg_match('~^/admin/lessons/(\d+)/delete$~', $path, $match) && $method === 'POST') {
        $lesson = adminLesson((int)$match[1]);
        if (!$lesson) return false;
        if (dbBool($lesson['is_final_assessment'])) {
            flash('err', 'The final course assessment cannot be deleted.');
            redirect('/admin/courses/' . (int)$lesson['course_id']);
        }
        query('DELETE FROM lessons WHERE id = :id', ['id' => $lesson['id']]);
        redirect('/admin/courses/' . (int)$lesson['course_id']);
    }
    if (preg_match('~^/admin/lessons/(\d+)/questions$~', $path, $match) && $method === 'POST') {
        $lesson = adminLesson((int)$match[1]);
        if (!$lesson) return false;
        $type = in_array($_POST['type'] ?? '', ['mcq', 'tf', 'short'], true) ? (string)$_POST['type'] : '';
        $prompt = adminText($_POST['prompt'] ?? '', 500);
        $options = [];
        $answer = '';
        if ($type === 'mcq') {
            $options = array_slice(
                array_values(array_filter(array_map('trim', explode("\n", (string)($_POST['options'] ?? ''))), static fn(string $option): bool => $option !== '')),
                0,
                8
            );
            $index = (int)($_POST['correct_mcq'] ?? 0) - 1;
            if (count($options) < 2 || $index < 0 || $index >= count($options)) {
                flash('err', 'Multiple choice needs at least two options and a valid correct option number.');
                redirect('/admin/lessons/' . (int)$lesson['id']);
            }
            $answer = (string)$index;
        } elseif ($type === 'tf') {
            $answer = ($_POST['correct_tf'] ?? '') === 'true' ? 'true' : 'false';
        } elseif ($type === 'short') {
            $answer = adminText($_POST['correct_short'] ?? '', 300);
        }
        if (!$type || !$prompt || !$answer) {
            flash('err', 'Enter the question and its correct answer.');
            redirect('/admin/lessons/' . (int)$lesson['id']);
        }
        $position = (int)(one('SELECT COALESCE(MAX(position), 0) + 1 AS p FROM questions WHERE lesson_id = :id', ['id' => $lesson['id']])['p'] ?? 1);
        query(
            'INSERT INTO questions(lesson_id, type, prompt, options, answer, explanation, position)
             VALUES(:lesson, :type, :prompt, :options, :answer, :explanation, :position)',
            [
                'lesson' => $lesson['id'], 'type' => $type, 'prompt' => $prompt,
                'options' => json_encode($options, JSON_THROW_ON_ERROR), 'answer' => $answer,
                'explanation' => adminText($_POST['explanation'] ?? '', 400), 'position' => $position,
            ]
        );
        flash('ok', 'Question added.');
        redirect('/admin/lessons/' . (int)$lesson['id']);
    }
    if (preg_match('~^/admin/questions/(\d+)/delete$~', $path, $match) && $method === 'POST') {
        $question = one('SELECT * FROM questions WHERE id = :id', ['id' => (int)$match[1]]);
        if (!$question) return false;
        $lesson = adminLesson((int)$question['lesson_id']);
        $count = (int)(one('SELECT COUNT(*) AS c FROM questions WHERE lesson_id = :id', ['id' => $lesson['id']])['c'] ?? 0);
        if (dbBool($lesson['is_final_assessment']) && $count === 1) {
            flash('err', 'A final course assessment must keep at least one question.');
            redirect('/admin/lessons/' . (int)$lesson['id']);
        }
        query('DELETE FROM questions WHERE id = :id', ['id' => $question['id']]);
        redirect('/admin/lessons/' . (int)$lesson['id']);
    }

    if ($path === '/admin/learners' && $method === 'GET') {
        $adminOnly();
        $search = adminText($_GET['q'] ?? '', 80);
        render('admin/learners', [
            'title' => 'Learners', 'q' => $search,
            'rows' => all(
                "SELECT u.*,
                 (SELECT COUNT(*) FROM enrolments e WHERE e.user_id = u.id) AS enrolled,
                 (SELECT COUNT(*) FROM certificates c WHERE c.user_id = u.id AND c.status = 'issued') AS certs
                 FROM users u WHERE (:q = '' OR u.name LIKE CONCAT('%', :name_q, '%')
                 OR u.email LIKE CONCAT('%', :email_q, '%') OR u.phone LIKE CONCAT('%', :phone_q, '%'))
                 ORDER BY u.id DESC LIMIT 300",
                ['q' => $search, 'name_q' => $search, 'email_q' => $search, 'phone_q' => $search]
            ),
        ]);
        return true;
    }
    if (preg_match('~^/admin/learners/(\d+)/toggle$~', $path, $match) && $method === 'POST') {
        $adminOnly();
        $id = (int)$match[1];
        if ($id === (int)$GLOBALS['user']['id']) {
            flash('err', 'You cannot suspend your own account.');
            redirect('/admin/learners');
        }
        query('UPDATE users SET active = NOT active WHERE id = :id', ['id' => $id]);
        query('DELETE FROM sessions WHERE user_id = :id', ['id' => $id]);
        logActivity((int)$GLOBALS['user']['id'], 'user_toggled', (string)$id);
        redirect('/admin/learners');
    }
    if (preg_match('~^/admin/learners/(\d+)/role$~', $path, $match) && $method === 'POST') {
        $adminOnly();
        $id = (int)$match[1];
        $role = (string)($_POST['role'] ?? '');
        if (!in_array($role, ['learner', 'instructor', 'admin'], true) || $id === (int)$GLOBALS['user']['id']) {
            flash('err', 'You cannot change your own role.');
            redirect('/admin/learners');
        }
        query('UPDATE users SET role = :role WHERE id = :id', ['role' => $role, 'id' => $id]);
        logActivity((int)$GLOBALS['user']['id'], 'role_changed', $id . ' -> ' . $role);
        redirect('/admin/learners');
    }
    if (preg_match('~^/admin/learners/(\d+)/reset-link$~', $path, $match) && $method === 'POST') {
        $adminOnly();
        $token = bin2hex(random_bytes(32));
        query('INSERT INTO reset_tokens(token_hash, user_id, expires_at) VALUES(:hash, :user, :expires)', [
            'hash' => hash('sha256', $token), 'user' => (int)$match[1],
            'expires' => (int)floor(microtime(true) * 1000) + 3600000,
        ]);
        logActivity((int)$GLOBALS['user']['id'], 'reset_link_created', $match[1]);
        flash('ok', 'Reset link (valid for 1 hour): ' . baseUrl() . '/reset/' . $token);
        redirect('/admin/learners');
    }

    if ($path === '/admin/reports' && $method === 'GET') {
        render('admin/reports', [
            'title' => 'Reports',
            'courses' => all(
                'SELECT c.title, COUNT(e.user_id) AS enrolled,
                 SUM(CASE WHEN e.completed_at IS NOT NULL THEN 1 ELSE 0 END) AS completed,
                 (SELECT ROUND(AVG(a.score)) FROM attempts a JOIN lessons l ON l.id = a.lesson_id
                  WHERE l.course_id = c.id AND a.submitted_at IS NOT NULL) AS avg_score
                 FROM courses c LEFT JOIN enrolments e ON e.course_id = c.id GROUP BY c.id ORDER BY c.id'
            ),
            'attempts' => all(
                'SELECT a.score, a.passed, a.timed_out, a.submitted_at, u.name, l.title AS lesson, c.title AS course
                 FROM attempts a JOIN users u ON u.id = a.user_id JOIN lessons l ON l.id = a.lesson_id
                 JOIN courses c ON c.id = l.course_id WHERE a.submitted_at IS NOT NULL ORDER BY a.id DESC LIMIT 40'
            ),
            'activity' => all('SELECT a.*, u.name FROM activity a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 40'),
        ]);
        return true;
    }
    if ($path === '/admin/reports/learners.csv' && $method === 'GET') {
        $adminOnly();
        $rows = all(
            "SELECT u.name, u.email, u.phone, u.network, u.role, u.points, u.created_at,
             (SELECT COUNT(*) FROM enrolments e WHERE e.user_id = u.id) AS enrolled,
             (SELECT COUNT(*) FROM certificates c WHERE c.user_id = u.id AND c.status = 'issued') AS certs
             FROM users u ORDER BY u.id"
        );
        sendCsv('learners.csv', ['Name','Email','Phone','Network','Role','Points','Joined','Enrolments','Certificates'], $rows);
    }
    if ($path === '/admin/reports/results.csv' && $method === 'GET') {
        $rows = all(
            "SELECT u.name, u.email, c.title AS course, l.title AS lesson, a.score,
             CASE WHEN a.passed THEN 'Pass' ELSE 'Fail' END AS result,
             DATE_FORMAT(FROM_UNIXTIME(a.submitted_at / 1000.0), '%Y-%m-%d %H:%i:%s') AS submitted
             FROM attempts a JOIN users u ON u.id = a.user_id JOIN lessons l ON l.id = a.lesson_id
             JOIN courses c ON c.id = l.course_id WHERE a.submitted_at IS NOT NULL ORDER BY a.id"
        );
        sendCsv('assessment-results.csv', ['Learner','Email','Course','Lesson','Score','Result','Submitted (UTC)'], $rows);
    }
    if ($path === '/admin/certificates' && $method === 'GET') {
        $adminOnly();
        render('admin/certificates', [
            'title' => 'Certificates',
            'rows' => all(
                "SELECT c.*, u.name, u.phone, u.whatsapp_optin, co.title
                 FROM certificates c JOIN users u ON u.id = c.user_id JOIN courses co ON co.id = c.course_id
                 ORDER BY (c.status = 'pending') DESC, c.id DESC LIMIT 300"
            ),
        ]);
        return true;
    }
    if (preg_match('~^/admin/certificates/(\d+)/(approve|revoke|reinstate)$~', $path, $match) && $method === 'POST') {
        $adminOnly();
        $status = ['approve' => 'issued', 'revoke' => 'revoked', 'reinstate' => 'issued'][$match[2]];
        query('UPDATE certificates SET status = :status WHERE id = :id', ['status' => $status, 'id' => (int)$match[1]]);
        logActivity((int)$GLOBALS['user']['id'], 'certificate_' . $match[2], $match[1]);
        redirect('/admin/certificates');
    }
    if ($path === '/admin/jobs' && $method === 'GET') {
        $adminOnly();
        render('admin/jobs', [
            'title' => 'Alumni jobs', 'employmentTypes' => employmentTypes(),
            'jobs' => all(
                'SELECT j.*, u.name AS posted_by, COUNT(a.id) AS applications FROM jobs j
                 JOIN users u ON u.id = j.created_by LEFT JOIN job_applications a ON a.job_id = j.id
                 GROUP BY j.id, u.name ORDER BY j.id DESC'
            ),
            'applications' => all(
                "SELECT a.*, j.id AS job_id, j.title AS job_title, u.name, u.email, u.phone,
                 (SELECT GROUP_CONCAT(CONCAT(s.skill, ' (', s.proficiency, ')') SEPARATOR ', ')
                  FROM job_application_skills s WHERE s.application_id = a.id) AS skills
                 FROM job_applications a JOIN jobs j ON j.id = a.job_id JOIN users u ON u.id = a.user_id
                 ORDER BY a.submitted_at DESC"
            ),
        ]);
        return true;
    }
    if ($path === '/admin/jobs' && $method === 'POST') {
        $adminOnly();
        $title = adminText($_POST['title'] ?? '', 120);
        $company = adminText($_POST['company'] ?? '', 120);
        $description = adminLong($_POST['description'] ?? '');
        $employment = (string)($_POST['employment_type'] ?? '');
        $deadline = adminText($_POST['deadline'] ?? '', 10);
        if (!$title || !$company || !$description || !in_array($employment, employmentTypes(), true) || !validDeadline($deadline)) {
            flash('err', 'Enter a job title, company, description and valid deadline.');
            redirect('/admin/jobs');
        }
        $jobId = insertAndGetId(
            'INSERT INTO jobs(title, company, location, employment_type, skill_requirements, description, requirements, deadline, created_by)
             VALUES(:title, :company, :location, :employment, :skills, :description, :requirements, :deadline, :user)',
            [
                'title' => $title, 'company' => $company, 'location' => adminText($_POST['location'] ?? '', 120),
                'employment' => $employment, 'skills' => adminText($_POST['skill_requirements'] ?? '', 500),
                'description' => $description, 'requirements' => adminLong($_POST['requirements'] ?? ''),
                'deadline' => $deadline, 'user' => $GLOBALS['user']['id'],
            ]
        );
        logActivity((int)$GLOBALS['user']['id'], 'job_posted', $title);
        flash('ok', 'Job posted to the alumni forum.');
        redirect('/admin/jobs#job-' . $jobId);
    }
    if (preg_match('~^/admin/jobs/(\d+)/toggle$~', $path, $match) && $method === 'POST') {
        $adminOnly();
        $job = one('SELECT * FROM jobs WHERE id = :id', ['id' => (int)$match[1]]);
        if (!$job) return false;
        query('UPDATE jobs SET is_open = NOT is_open WHERE id = :id', ['id' => $job['id']]);
        logActivity((int)$GLOBALS['user']['id'], dbBool($job['is_open']) ? 'job_closed' : 'job_reopened', $job['title']);
        redirect('/admin/jobs#job-' . (int)$job['id']);
    }
    if (preg_match('~^/admin/jobs/(\d+)/applications/(\d+)/status$~', $path, $match) && $method === 'POST') {
        $adminOnly();
        $status = (string)($_POST['status'] ?? '');
        if (!in_array($status, ['pending', 'in_review', 'shortlisted', 'rejected'], true)) {
            flash('err', 'Choose a valid application status.');
            redirect('/admin/jobs');
        }
        query('UPDATE job_applications SET status = :status WHERE id = :id AND job_id = :job', [
            'status' => $status, 'id' => (int)$match[2], 'job' => (int)$match[1],
        ]);
        flash('ok', 'Application status updated.');
        redirect('/admin/jobs#applications-' . (int)$match[1]);
    }
    if ($path === '/admin/settings' && $method === 'GET') {
        $adminOnly();
        render('admin/settings', ['title' => 'Settings']);
        return true;
    }
    if ($path === '/admin/settings' && $method === 'POST') {
        $adminOnly();
        setSetting('signup_open', isset($_POST['signup_open']) ? '1' : '0');
        setSetting('cert_approval', ($_POST['cert_approval'] ?? '') === 'manual' ? 'manual' : 'auto');
        setSetting('default_pass_mark', (string)boundedInt($_POST['default_pass_mark'] ?? null, 0, 100, 60));
        setSetting('signatory_name', adminText($_POST['signatory_name'] ?? '', 80) ?: 'Hub Founder');
        setSetting('signatory_title', adminText($_POST['signatory_title'] ?? '', 120));
        flash('ok', 'Settings saved.');
        redirect('/admin/settings');
    }
    return false;
}

function adminText($value, int $max = 500): string
{
    return mb_substr(trim((string)($value ?? '')), 0, $max);
}

function adminLong($value): string
{
    return mb_substr(trim((string)($value ?? '')), 0, 20000);
}

function positiveInt($value): ?int
{
    $number = filter_var($value, FILTER_VALIDATE_INT);
    return $number !== false && $number > 0 ? $number : null;
}

function boundedInt($value, int $min, int $max, int $default): int
{
    $number = filter_var($value, FILTER_VALIDATE_INT);
    return $number === false ? $default : max($min, min($max, $number));
}

function adminLesson(int $id): ?array
{
    return one('SELECT l.*, c.title AS course_title, c.slug AS course_slug
        FROM lessons l JOIN courses c ON c.id = l.course_id WHERE l.id = :id', ['id' => $id]);
}

function createFinalAssessment(int $courseId): int
{
    $existing = one('SELECT id FROM lessons WHERE course_id = :course AND is_final_assessment = TRUE', ['course' => $courseId]);
    if ($existing) return (int)$existing['id'];
    $moduleId = insertAndGetId(
        "INSERT INTO modules(course_id, title, position)
         SELECT :course, 'Final assessment', COALESCE(MAX(position), 0) + 1 FROM modules WHERE course_id = :course_max",
        ['course' => $courseId, 'course_max' => $courseId]
    );
    return insertAndGetId(
        "INSERT INTO lessons(module_id, course_id, title, body, resources, position, pass_mark, is_final_assessment)
         VALUES(:module, :course, 'Final course assessment', 'Pass this assessment to complete the course.', '', 1, :mark, TRUE)",
        ['module' => $moduleId, 'course' => $courseId, 'mark' => (int)setting('default_pass_mark', '60')]
    );
}

function finalAssessment(int $courseId): ?array
{
    return one(
        'SELECT l.*, COUNT(q.id) AS question_count FROM lessons l LEFT JOIN questions q ON q.lesson_id = l.id
         WHERE l.course_id = :course AND l.is_final_assessment = TRUE GROUP BY l.id',
        ['course' => $courseId]
    );
}

function uploadCourseImage(): ?array
{
    if (!isset($_FILES['image']) || ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $file = $_FILES['image'];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
        abortPage(400, 'Image upload failed', 'Course images must be valid PNG, JPEG or WebP files no larger than 5 MB.');
    }
    $info = getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) {
        abortPage(400, 'Invalid course image', 'The uploaded file is not a valid PNG, JPEG or WebP image.');
    }
    $directory = dirname(__DIR__) . '/public/img/courses';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the course image directory.');
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $types[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $filename)) {
        throw new RuntimeException('Unable to save the uploaded course image.');
    }
    return ['url' => '/img/courses/' . $filename, 'file' => $directory . '/' . $filename];
}

function discardUploadedImage(?array $image): void
{
    if ($image && is_file($image['file'])) unlink($image['file']);
}

function removeCourseImage(string $imagePath): void
{
    if (!preg_match('~^/img/courses/([a-f0-9]{32}\.(?:jpg|png|webp))$~', $imagePath, $match)) return;
    $file = dirname(__DIR__) . '/public/img/courses/' . $match[1];
    if (is_file($file)) unlink($file);
}

function sendCsv(string $filename, array $header, array $rows): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $stream = fopen('php://output', 'wb');
    fputcsv($stream, $header);
    foreach ($rows as $row) {
        $cells = array_map(static function ($value): string {
            $text = (string)($value ?? '');
            return preg_match('/^[=+\-@\t\r]/', $text) ? "'" . $text : $text;
        }, array_values($row));
        fputcsv($stream, $cells);
    }
    fclose($stream);
    exit;
}

function employmentTypes(): array
{
    return ['Full-time', 'Part-time', 'Contract', 'Internship', 'Remote', 'Apprenticeship'];
}

function validDeadline(string $deadline): bool
{
    if ($deadline === '') return true;
    $date = DateTime::createFromFormat('!Y-m-d', $deadline);
    return $date && $date->format('Y-m-d') === $deadline;
}
