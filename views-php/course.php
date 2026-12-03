<p class="crumb"><a href="/courses">Courses</a><?php if (!empty($c['cat_name'])): ?> / <?= h($c['cat_name']) ?><?php endif ?></p>
<h1><?= h($c['title']) ?></h1>
<?php if (!empty($c['image_path'])): ?><img class="course-image" src="<?= h($c['image_path']) ?>" alt=""><?php endif ?>
<p class="lead"><?= h($c['summary']) ?></p>
<?php if ($c['description'] !== $c['summary']): ?><div class="prose"><?= nl2br(h($c['description'])) ?></div><?php endif ?>
<p class="small muted"><?= h($c['duration']) ?> · <?= h($c['track']) ?> · <?= (int)$total ?> lessons</p>
<?php if ($c['objectives']): ?><h2>What you will learn</h2><ul><?php foreach (explode("\n", $c['objectives']) as $objective): if (trim($objective) !== ''): ?><li><?= h($objective) ?></li><?php endif; endforeach ?></ul><?php endif ?>
<?php if ($c['cohort_note']): ?><p class="flash ok"><?= h($c['cohort_note']) ?></p><?php endif ?>
<p><?php if ($user && $enrolled): ?><a class="btn" href="/learn/<?= h($c['slug']) ?>">Continue learning</a><?php elseif ($user): ?><form method="post" action="/courses/<?= h($c['slug']) ?>/enrol" class="inline"><?= csrfField() ?><button class="btn">Enrol now</button></form><?php else: ?><a class="btn" href="/login?next=<?= rawurlencode('/courses/' . $c['slug']) ?>">Log in to enrol</a><?php endif ?></p>
<h2>Course content</h2>
<?php foreach ($mods as $module): ?><section class="card"><h3><?= h($module['title']) ?></h3><ol><?php foreach ($module['lessons'] as $lesson): ?><li><?= h($lesson['title']) ?><?php if ($user && $enrolled): ?> <a href="/lesson/<?= (int)$lesson['id'] ?>">Open</a><?php endif ?></li><?php endforeach ?></ol></section><?php endforeach ?>
<?php if ($enrolled): ?><p><?= (int)$doneCount ?> of <?= (int)$total ?> lessons completed.</p><?php endif ?>
