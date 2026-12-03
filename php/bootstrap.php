<?php
declare(strict_types=1);

require_once __DIR__ . '/core.php';

function initializeApp(bool $force = false): void
{
    if (!one("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'settings'")) {
        $schema = dirname(__DIR__) . '/database/schema.sql';
        $statements = explode(';', (string)file_get_contents($schema));
        foreach ($statements as $statement) {
            if (trim($statement) !== '') db()->exec($statement);
        }
        $force = true;
    }
    if (!$force && setting('app_initialized') === '1') {
        return;
    }
    db()->exec(
        'CREATE TABLE IF NOT EXISTS request_limits (
            ip_hash CHAR(64) NOT NULL, route VARCHAR(255) NOT NULL, window_start BIGINT NOT NULL,
            attempts INTEGER NOT NULL, PRIMARY KEY (ip_hash, route)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    foreach ([
        ['Digital Skills', 'digital-skills'],
        ['Cybersecurity', 'cybersecurity'],
        ['Marketing & Content', 'marketing-content'],
        ['Entrepreneurship', 'entrepreneurship'],
    ] as [$name, $slug]) {
        query(
            'INSERT INTO categories(name, slug) VALUES(:name, :slug)
             ON DUPLICATE KEY UPDATE name = VALUES(name)',
            ['name' => $name, 'slug' => $slug]
        );
    }

    if (!one("SELECT id FROM users WHERE role = 'admin' LIMIT 1")) {
        $email = strtolower((string)config('ADMIN_EMAIL', 'admin@dnihubs.com'));
        $password = config('ADMIN_PASSWORD');
        if (!$password) {
            $password = bin2hex(random_bytes(8));
            error_log("Temporary DNI Hub Academy admin password: {$password}");
        }
        query(
            'INSERT INTO users(name, phone, network, email, password_hash, role)
             VALUES(:name, :phone, :network, :email, :password, :role)
             ON DUPLICATE KEY UPDATE email = VALUES(email)',
            [
                'name' => 'DNI Hub Admin',
                'phone' => '08000000000',
                'network' => 'MTN',
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'role' => 'admin',
            ]
        );
    }
    if (config('SEED_SAMPLE', 'true') !== 'false' && !one('SELECT id FROM courses LIMIT 1')) {
        seedCourses();
    }
    upgradeFinalAssessments();
    foreach ([
        ['Digital Skills Bootcamp', '/img/courses/digital-skills.svg'],
        ['Cybersecurity & Data Protection', '/img/courses/cybersecurity.svg'],
        ['Creative & Digital Marketing', '/img/courses/digital-marketing.svg'],
        ['Startup Incubation Studio', '/img/courses/startup-incubation.svg'],
        ['YouTube Mini Course: 10-Day Channel Growth', '/img/courses/channel-growth.svg'],
    ] as [$title, $image]) {
        query("UPDATE courses SET image_path = :image WHERE title = :title AND image_path = ''", ['image' => $image, 'title' => $title]);
    }
    setSetting('app_initialized', '1');
}

function upgradeFinalAssessments(): void
{
    $courses = all('SELECT id FROM courses ORDER BY id');
    foreach ($courses as $course) {
        $courseId = (int)$course['id'];
        db()->beginTransaction();
        try {
            one('SELECT id FROM courses WHERE id = :id FOR UPDATE', ['id' => $courseId]);
            if (one('SELECT id FROM lessons WHERE course_id = :course AND is_final_assessment = TRUE LIMIT 1', ['course' => $courseId])) {
                db()->commit();
                continue;
            }
            $moduleId = insertAndGetId(
                "INSERT INTO modules(course_id, title, position)
                 SELECT :course, 'Final assessment', COALESCE(MAX(position), 0) + 1
                 FROM modules WHERE course_id = :course_max",
                ['course' => $courseId, 'course_max' => $courseId]
            );
            $configured = (int)setting('default_pass_mark', '60');
            $passMark = $configured >= 0 && $configured <= 100 ? $configured : 60;
            $lessonId = insertAndGetId(
                "INSERT INTO lessons(module_id, course_id, title, body, resources, position, pass_mark, is_final_assessment)
                 VALUES(:module, :course, 'Final course assessment', 'Pass this assessment to complete the course.', '', 1, :mark, TRUE)",
                ['module' => $moduleId, 'course' => $courseId, 'mark' => $passMark]
            );
            query(
                'INSERT INTO questions(lesson_id, type, prompt, options, answer, explanation, position)
                 SELECT :lesson, q.type, q.prompt, q.options, q.answer, q.explanation,
                   CAST(ROW_NUMBER() OVER (ORDER BY q.id) AS SIGNED)
                 FROM questions q JOIN lessons l ON l.id = q.lesson_id
                 WHERE l.course_id = :course AND l.is_final_assessment = FALSE
                 ORDER BY q.id LIMIT 5',
                ['lesson' => $lessonId, 'course' => $courseId]
            );
            query(
                'INSERT INTO progress(user_id, lesson_id, completed_at)
                 SELECT user_id, :lesson, COALESCE(completed_at, CURRENT_TIMESTAMP)
                 FROM enrolments WHERE course_id = :course AND completed_at IS NOT NULL
                 ON DUPLICATE KEY UPDATE lesson_id = VALUES(lesson_id)',
                ['lesson' => $lessonId, 'course' => $courseId]
            );
            if (!one('SELECT id FROM questions WHERE lesson_id = :lesson LIMIT 1', ['lesson' => $lessonId])) {
                query('UPDATE courses SET published = FALSE WHERE id = :id', ['id' => $courseId]);
            }
            db()->commit();
        } catch (Throwable $error) {
            db()->rollBack();
            throw $error;
        }
    }
}

function seedCourses(): void
{
    $seeds = [
        ['Digital Skills Bootcamp', 'Digital Skills', 'digital-skills', 'Build confidence with digital tools, online communication, content creation and web basics.', '4 weeks'],
        ['Cybersecurity & Data Protection', 'Cybersecurity', 'cybersecurity', 'Learn safe digital behaviour: spot scams, protect your accounts and secure your phone.', '2 weeks'],
        ['Creative & Digital Marketing', 'Marketing & Content', 'digital-marketing', 'Learn to communicate brands and ideas effectively.', '3 weeks'],
        ['Startup Incubation Studio', 'Entrepreneurship', 'startup-incubation', 'Learn problem-solving, business modelling, pitching and customer validation.', '8 weeks'],
    ];
    foreach ($seeds as [$title, $category, $image, $summary, $duration]) {
        $cat = one('SELECT id FROM categories WHERE name = :name', ['name' => $category]);
        $slug = uniqueSlug('courses', $title);
        $courseId = insertAndGetId(
            'INSERT INTO courses(category_id, title, slug, summary, description, objectives, duration, instructor, track, published, image_path)
             VALUES(:category, :title, :slug, :summary, :summary, :objectives, :duration, :instructor, :track, TRUE, :image)',
            [
                'category' => $cat['id'],
                'title' => $title,
                'slug' => $slug,
                'summary' => $summary,
                'objectives' => '',
                'duration' => $duration,
                'instructor' => 'DNI Hub facilitators',
                'track' => $category === 'Entrepreneurship' ? 'structured' : 'self-paced',
                'image' => '/img/courses/' . $image . '.svg',
            ]
        );
        $moduleId = insertAndGetId(
            'INSERT INTO modules(course_id, title, position) VALUES(:course, :title, 1)',
            ['course' => $courseId, 'title' => 'Getting started']
        );
        query(
            'INSERT INTO lessons(module_id, course_id, title, body, resources, position)
             VALUES(:module, :course, :title, :body, \'\', 1)',
            [
                'module' => $moduleId,
                'course' => $courseId,
                'title' => 'Welcome to ' . $title,
                'body' => $summary . "\n\nWork through the lessons and complete the assessment to earn your certificate.",
            ]
        );
        $finalModuleId = insertAndGetId(
            "INSERT INTO modules(course_id, title, position) VALUES(:course, 'Final assessment', 2)",
            ['course' => $courseId]
        );
        $finalLessonId = insertAndGetId(
            "INSERT INTO lessons(module_id, course_id, title, body, resources, position, pass_mark, is_final_assessment)
             VALUES(:module, :course, 'Final course assessment', 'Pass this assessment to complete the course.', '', 1, 60, TRUE)",
            ['module' => $finalModuleId, 'course' => $courseId]
        );
        query(
            'INSERT INTO questions(lesson_id, type, prompt, options, answer, explanation, position)
             VALUES(:lesson, :type, :prompt, :options, :answer, :explanation, 1)',
            [
                'lesson' => $finalLessonId, 'type' => 'mcq',
                'prompt' => 'Complete the course materials before submitting the final assessment.',
                'options' => json_encode(['I have completed the lessons', 'I have not started'], JSON_THROW_ON_ERROR),
                'answer' => '0', 'explanation' => 'Review the course lessons, then confirm your completion.',
            ]
        );
    }
}

