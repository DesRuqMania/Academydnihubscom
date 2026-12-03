<?php
declare(strict_types=1);

function alumniRoute(string $path, string $method): bool
{
    if (!str_starts_with($path, '/alumni')) return false;
    requireAuth();
    $uid = (int)$GLOBALS['user']['id'];
    $graduated = one('SELECT 1 FROM enrolments WHERE user_id = :user AND completed_at IS NOT NULL LIMIT 1', ['user' => $uid]);
    if ($GLOBALS['user']['role'] !== 'learner' || !$graduated) {
        abortPage(403, 'Alumni access required', 'Complete a course to access alumni jobs and applications.');
    }

    if ($path === '/alumni' && $method === 'GET') {
        $skills = all('SELECT skill, proficiency, updated_at FROM alumni_skills WHERE user_id = :user ORDER BY skill', ['user' => $uid]);
        $jobs = all(
            "SELECT j.*, a.id AS application_id, a.status AS application_status
             FROM jobs j LEFT JOIN job_applications a ON a.job_id = j.id AND a.user_id = :user
             WHERE j.is_open = TRUE AND CASE WHEN j.deadline = '' THEN TRUE ELSE CAST(j.deadline AS DATE) >= CURRENT_DATE END
             ORDER BY j.id DESC",
            ['user' => $uid]
        );
        render('alumni', ['title' => 'Alumni forum', 'jobs' => $jobs, 'skills' => $skills, 'proficiencies' => PROFICIENCIES]);
        return true;
    }
    if ($path === '/alumni/skills' && $method === 'POST') {
        $skill = mb_substr(preg_replace('/\s+/', ' ', trim((string)($_POST['skill'] ?? ''))) ?? '', 0, 80);
        $level = in_array($_POST['proficiency'] ?? '', PROFICIENCIES, true) ? (string)$_POST['proficiency'] : '';
        if (!$skill || !$level) {
            flash('err', 'Enter a skill and choose a proficiency level.');
            redirect('/alumni#skills');
        }
        $exists = one('SELECT skill FROM alumni_skills WHERE user_id = :user AND LOWER(skill) = LOWER(:skill)', ['user' => $uid, 'skill' => $skill]);
        $count = (int)(one('SELECT COUNT(*) AS c FROM alumni_skills WHERE user_id = :user', ['user' => $uid])['c'] ?? 0);
        if (!$exists && $count >= 50) {
            flash('err', 'You can list up to 50 skills.');
            redirect('/alumni#skills');
        }
        if ($exists) {
            query('UPDATE alumni_skills SET proficiency = :level, updated_at = CURRENT_TIMESTAMP WHERE user_id = :user AND skill = :skill', [
                'level' => $level, 'user' => $uid, 'skill' => $exists['skill'],
            ]);
        } else {
            query('INSERT INTO alumni_skills(user_id, skill, proficiency) VALUES(:user, :skill, :level)', [
                'user' => $uid, 'skill' => $skill, 'level' => $level,
            ]);
        }
        logActivity($uid, 'alumni_skill_updated', $skill . ': ' . $level);
        flash('ok', 'Skill profile updated.');
        redirect('/alumni#skills');
    }
    if ($path === '/alumni/skills/delete' && $method === 'POST') {
        $skill = mb_substr(trim((string)($_POST['skill'] ?? '')), 0, 80);
        if (!$skill) {
            flash('err', 'Choose a skill to remove.');
            redirect('/alumni#skills');
        }
        $deleted = query('DELETE FROM alumni_skills WHERE user_id = :user AND LOWER(skill) = LOWER(:skill)', ['user' => $uid, 'skill' => $skill]);
        if (!$deleted->rowCount()) {
            flash('err', 'That skill is no longer in your profile.');
            redirect('/alumni#skills');
        }
        flash('ok', 'Skill removed from your profile.');
        redirect('/alumni#skills');
    }
    if (preg_match('~^/alumni/jobs/(\d+)/apply$~', $path, $match) && $method === 'POST') {
        $jobId = (int)$match[1];
        $selected = $_POST['skills'] ?? [];
        if (!is_array($selected)) $selected = [$selected];
        $selected = array_values(array_unique(array_filter(array_map(
            static fn($value): string => is_string($value) ? mb_substr(trim($value), 0, 80) : '',
            $selected
        ))));
        if (!$selected || count($selected) > 30) {
            flash('err', 'Select between 1 and 30 skills from your profile before applying.');
            redirect('/alumni#job-' . $jobId);
        }
        $note = mb_substr(trim((string)($_POST['cover_note'] ?? '')), 0, 1200);
        db()->beginTransaction();
        try {
            $job = one(
                "SELECT id FROM jobs WHERE id = :id AND is_open = TRUE
                 AND CASE WHEN deadline = '' THEN TRUE ELSE CAST(deadline AS DATE) >= CURRENT_DATE END",
                ['id' => $jobId]
            );
            if (!$job) {
                $outcome = 'closed';
            } else {
                $skillConditions = [];
                $params = ['user' => $uid];
                foreach ($selected as $index => $skill) {
                    $key = 'skill' . $index;
                    $skillConditions[] = 'LOWER(skill) = LOWER(:' . $key . ')';
                    $params[$key] = $skill;
                }
                $savedSkills = all(
                    'SELECT skill, proficiency FROM alumni_skills WHERE user_id = :user AND (' . implode(' OR ', $skillConditions) . ')',
                    $params
                );
                if (count($savedSkills) !== count($selected)) {
                    $outcome = 'invalid-skills';
                } else {
                    $application = query(
                        'INSERT INTO job_applications(job_id, user_id, cover_note) VALUES(:job, :user, :note)
                         ON DUPLICATE KEY UPDATE id = id',
                        ['job' => $jobId, 'user' => $uid, 'note' => $note]
                    );
                    if (!$application->rowCount()) {
                        $outcome = 'duplicate';
                    } else {
                        $applicationId = (int)db()->lastInsertId();
                        foreach ($savedSkills as $savedSkill) {
                            query(
                                'INSERT INTO job_application_skills(application_id, skill, proficiency) VALUES(:application, :skill, :level)',
                                ['application' => $applicationId, 'skill' => $savedSkill['skill'], 'level' => $savedSkill['proficiency']]
                            );
                        }
                        $outcome = 'submitted';
                    }
                }
            }
            db()->commit();
        } catch (Throwable $error) {
            db()->rollBack();
            throw $error;
        }
        if ($outcome !== 'submitted') {
            $messages = [
                'closed' => 'This job is no longer accepting applications.',
                'invalid-skills' => 'Choose skills from your saved profile. Update your skills before applying.',
                'duplicate' => 'You have already applied for this job.',
            ];
            flash('err', $messages[$outcome]);
            redirect('/alumni#job-' . $jobId);
        }
        logActivity($uid, 'job_application_submitted', 'job ' . $jobId);
        flash('ok', 'Your application has been sent to the DNI Hub admin team.');
        redirect('/alumni#job-' . $jobId);
    }
    return false;
}
