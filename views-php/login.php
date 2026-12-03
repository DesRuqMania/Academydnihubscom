<h1>Log in</h1>
<?php if ($error): ?><p class="flash err"><?= h($error) ?></p><?php endif ?>
<form method="post" action="/login" class="form narrow">
  <?= csrfField() ?><input type="hidden" name="next" value="<?= h($next) ?>">
  <label for="email">Email</label><input id="email" name="email" type="email" autocomplete="email" required value="<?= h($email) ?>">
  <label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required>
  <p><button class="btn">Log in</button></p><p><a href="/forgot">Forgot your password?</a></p>
</form>
