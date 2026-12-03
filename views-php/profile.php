<h1>My profile</h1>
<?php foreach ($errors as $error): ?><p class="flash err"><?= h($error) ?></p><?php endforeach ?>
<form method="post" action="/profile" class="form narrow"><?= csrfField() ?>
  <label for="name">Full name</label><input id="name" name="name" value="<?= h($user['name']) ?>" required>
  <label for="email">Email</label><input id="email" name="email" type="email" value="<?= h($user['email']) ?>" required>
  <label for="phone">Phone</label><input id="phone" name="phone" value="<?= h($user['phone']) ?>" required>
  <label for="network">Network provider</label><select id="network" name="network"><?php foreach ($networks as $network): ?><option <?= $user['network'] === $network ? 'selected' : '' ?>><?= h($network) ?></option><?php endforeach ?></select>
  <label class="check"><input type="checkbox" name="whatsapp" value="1" <?= $user['whatsapp_optin'] ? 'checked' : '' ?>> <span>WhatsApp contact opt-in</span></label><p><button class="btn">Save profile</button></p>
</form>
<h2>Change password</h2>
<form method="post" action="/profile/password" class="form narrow"><?= csrfField() ?>
  <label for="current">Current password</label><input id="current" name="current" type="password" required>
  <label for="new-password">New password</label><input id="new-password" name="password" type="password" minlength="8" maxlength="72" required>
  <label for="confirm">Confirm new password</label><input id="confirm" name="confirm" type="password" required><p><button class="btn">Change password</button></p>
</form>
