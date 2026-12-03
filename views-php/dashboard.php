<h1>My learning</h1>
<div class="stats">
  <div class="stat"><b><?= (int)$overall ?>%</b><span>Overall progress</span></div>
  <div class="stat"><b><?= (int)$rank ?></b><span>Leaderboard rank</span></div>
  <div class="stat"><b><?= (int)$available ?></b><span>Available courses</span></div>
</div>
<h2>My courses</h2>
<?php if (!$enr): ?><p>You have not enrolled in a course yet. <a href="/courses">Browse the catalogue</a>.</p><?php endif ?>
<?php foreach ($enr as $course): ?>
<section class="card">
  <h3><a href="/learn/<?= h($course['slug']) ?>"><?= h($course['title']) ?></a></h3>
  <p><?= (int)$course['done'] ?> of <?= (int)$course['total'] ?> lessons completed · <?= h($course['duration']) ?></p>
  <progress value="<?= (int)$course['done'] ?>" max="<?= max(1, (int)$course['total']) ?>"></progress>
  <?php if ($course['completed_at']): ?><p class="tag">Completed</p><?php else: ?><a class="btn sm" href="/learn/<?= h($course['slug']) ?>">Continue</a><?php endif ?>
</section>
<?php endforeach ?>
<?php if ($certs): ?><h2>Certificates</h2><div class="tablewrap"><table><thead><tr><th>Course</th><th>Status</th><th>Certificate</th></tr></thead><tbody><?php foreach ($certs as $cert): ?><tr><td><?= h($cert['title']) ?></td><td><?= h($cert['status']) ?></td><td><?php if ($cert['status'] === 'issued'): ?><a href="/certificate/<?= h($cert['code']) ?>/download">Download PDF</a><?php else: ?>Waiting for approval<?php endif ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<?php if ($badges): ?><h2>Badges</h2><p><?php foreach ($badges as $badge): ?><span class="tag"><?= h($badge['label']) ?></span> <?php endforeach ?></p><?php endif ?>
<?php if ($scores): ?><h2>Recent assessment results</h2><div class="tablewrap"><table><thead><tr><th>Course</th><th>Lesson</th><th>Score</th><th>Result</th></tr></thead><tbody><?php foreach ($scores as $score): ?><tr><td><?= h($score['course']) ?></td><td><?= h($score['lesson']) ?></td><td><?= (int)$score['score'] ?>%</td><td><?= dbBool($score['passed']) ? 'Passed' : 'Not passed' ?></td></tr><?php endforeach ?></tbody></table></div><?php endif ?>
<h2>Recommended courses</h2><div class="grid"><?php foreach ($recommended as $course) { require __DIR__ . '/partials/course_card.php'; } ?></div>
