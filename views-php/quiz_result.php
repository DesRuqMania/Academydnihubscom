<h1>Assessment result</h1>
<p class="lead">You scored <?= (int)$attempt['score'] ?>% — <?= dbBool($attempt['passed']) ? 'Passed' : 'Not passed' ?>.</p>
<?php foreach ($grade['detail'] as $i => $item): ?><section class="q"><h2><?= $i + 1 ?>. <?= h($item['question']['prompt']) ?></h2><p><?= $item['ok'] ? 'Correct' : 'Incorrect' ?></p><?php if ($feedback): ?><p>Your answer: <?= h($item['given']) ?></p><p>Correct answer: <?= h(correctText($item['question'])) ?></p><?php if ($item['question']['explanation']): ?><p><?= h($item['question']['explanation']) ?></p><?php endif ?><?php endif ?></section><?php endforeach ?>
<p><a class="btn" href="<?= $next ? '/lesson/' . (int)$next['id'] : '/dashboard' ?>"><?= $next ? 'Next lesson' : 'My learning' ?></a></p>
<?php if ($certificate && dbBool($certificate['status'] === 'issued')): ?><p><a href="/certificate/<?= h($certificate['code']) ?>/download">Download certificate</a></p><?php endif ?>
