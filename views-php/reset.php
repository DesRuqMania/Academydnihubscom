<h1>Choose a new password</h1>
<?php if ($error): ?><p class="flash err"><?= h($error) ?></p><?php endif ?>
<form method="post" action="/reset/<?= h($token) ?>" class="form narrow">
  <?= csrfField() ?><label for="password">New password</label><input id="password" name="password" type="password" minlength="8" maxlength="72" required>
  <label for="confirm">Confirm new password</label><input id="confirm" name="confirm" type="password" required><p><button class="btn">Change password</button></p>
</form>
