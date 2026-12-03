<p class="crumb"><a href="/learn/<?= h($lesson['course_slug']) ?>"><?= h($lesson['course_title']) ?></a></p>
<h1><?= h($lesson['title']) ?></h1>
<p class="small muted"><?= (int)$doneCount ?> of <?= (int)$total ?> lessons completed</p>
<?php if ($video): ?><div class="video"><?php if ($ds): ?><button class="playbtn" data-src="<?= h($video['src']) ?>" data-title="Lesson video" aria-label="Load lesson video">Load video</button><?php else: ?><iframe src="<?= h($video['src']) ?>" title="Lesson video" loading="lazy" allowfullscreen></iframe><?php endif ?></div><?php endif ?>
<div class="prose"><?= nl2br(h($lesson['body'])) ?></div>
<?php if ($lesson['resources']): ?><h2>Resources</h2><ul><?php foreach (preg_split('/\r?\n/', $lesson['resources']) as $resource): $parts = array_map('trim', explode('|', $resource, 2)); if (!empty($parts[1]) && filter_var($parts[1], FILTER_VALIDATE_URL)): ?><li><a href="<?= h($parts[1]) ?>" rel="noopener"><?= h($parts[0] ?: $parts[1]) ?></a></li><?php elseif (trim($resource) !== ''): ?><li><?= h($resource) ?></li><?php endif; endforeach ?></ul><?php endif ?>
<h2>Assessment</h2>
<?php if ($open): ?><p>You have an assessment in progress.</p><a class="btn" href="/lesson/<?= (int)$lesson['id'] ?>/quiz">Continue assessment</a>
<?php elseif ($lesson['qcount']): ?><p><?= (int)$used ?> submitted attempt(s) · Best score <?= (int)$best ?>%</p><?php if (!$lesson['max_attempts'] || $used < $lesson['max_attempts']): ?><form method="post" action="/lesson/<?= (int)$lesson['id'] ?>/quiz/start"><?= csrfField() ?><button class="btn">Start assessment</button></form><?php else: ?><p>You have used all attempts.</p><?php endif ?>
<?php else: ?><form method="post" action="/lesson/<?= (int)$lesson['id'] ?>/complete"><?= csrfField() ?><button class="btn">Mark lesson complete</button></form><?php endif ?>
<p><?php if ($prev): ?><a href="/lesson/<?= (int)$prev['id'] ?>">← Previous lesson</a><?php endif ?><?php if ($next): ?> <a href="/lesson/<?= (int)$next['id'] ?>">Next lesson →</a><?php endif ?></p>
<?php if ($attempts): ?><h2>Previous attempts</h2><ul><?php foreach ($attempts as $attempt): ?><li><?= (int)$attempt['score'] ?>% — <?= dbBool($attempt['passed']) ? 'Passed' : 'Not passed' ?></li><?php endforeach ?></ul><?php endif ?>
