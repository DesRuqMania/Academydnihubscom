<p class="crumb"><a href="/lesson/<?= (int)$lesson['id'] ?>"><?= h($lesson['title']) ?></a></p>
<h1><?= h($title) ?></h1>
<?php if ($deadline): ?><p data-deadline="<?= (int)$deadline ?>" id="timer" role="timer"></p><?php endif ?>
<form method="post" action="/lesson/<?= (int)$lesson['id'] ?>/quiz/submit" id="quiz" data-save="/lesson/<?= (int)$lesson['id'] ?>/quiz/save">
<?= csrfField() ?>
<?php foreach ($questions as $i => $question): ?>
<fieldset class="card"><legend><?= $i + 1 ?>. <?= h($question['prompt']) ?></legend>
<?php if ($question['type'] === 'mcq'): foreach (json_decode($question['options'], true) ?: [] as $option => $label): ?>
<label class="check"><input type="radio" name="q_<?= (int)$question['id'] ?>" value="<?= (int)$option ?>" <?= (string)($draft['q_' . $question['id']] ?? '') === (string)$option ? 'checked' : '' ?>> <span><?= h($label) ?></span></label>
<?php endforeach; elseif ($question['type'] === 'tf'): foreach (['true' => 'True', 'false' => 'False'] as $value => $label): ?>
<label class="check"><input type="radio" name="q_<?= (int)$question['id'] ?>" value="<?= $value ?>" <?= ($draft['q_' . $question['id']] ?? '') === $value ? 'checked' : '' ?>> <span><?= $label ?></span></label>
<?php endforeach; else: ?><label for="q<?= (int)$question['id'] ?>">Your answer</label><input id="q<?= (int)$question['id'] ?>" name="q_<?= (int)$question['id'] ?>" value="<?= h($draft['q_' . $question['id']] ?? '') ?>"><?php endif ?>
</fieldset>
<?php endforeach ?>
<button class="btn">Submit assessment</button>
</form>
