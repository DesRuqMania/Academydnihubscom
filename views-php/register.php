<h1>Join DNI Hub Academy</h1>
<?php foreach ($errors as $error): ?><p class="flash err"><?= h($error) ?></p><?php endforeach ?>
<form method="post" action="/register" class="form narrow">
  <?= csrfField() ?>
  <label for="name">Full name</label><input id="name" name="name" required maxlength="80" value="<?= h($v['name'] ?? '') ?>">
  <label for="phone">Nigerian phone number</label><input id="phone" name="phone" required value="<?= h($v['phone'] ?? '') ?>">
  <label for="network">Network provider</label><select id="network" name="network" required><option value="">Choose provider</option><?php foreach ($networks as $network): ?><option <?= ($v['network'] ?? '') === $network ? 'selected' : '' ?>><?= h($network) ?></option><?php endforeach ?></select>
  <label for="email">Email</label><input id="email" name="email" type="email" required maxlength="120" value="<?= h($v['email'] ?? '') ?>">
  <label for="password">Password</label><input id="password" name="password" type="password" minlength="8" maxlength="72" required>
  <label for="confirm">Confirm password</label><input id="confirm" name="confirm" type="password" required>
  <label class="check"><input type="checkbox" name="whatsapp" value="1" <?= !empty($v['whatsapp']) ? 'checked' : '' ?>> <span>I agree to be contacted on WhatsApp about learning opportunities.</span></label>
  <p><button class="btn">Create account</button></p>
</form>
