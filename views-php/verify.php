<h1>Verify a certificate</h1>
<form method="get" action="/verify" class="form narrow"><label for="code">Certificate number</label><input id="code" name="code" value="<?= h($code) ?>" maxlength="40" required><p><button class="btn">Verify</button></p></form>
<?php if ($searched): ?>
  <?php if ($cert): ?><section class="card"><h2><?= $cert['status'] === 'issued' ? 'Certificate verified' : 'Certificate revoked' ?></h2><p><?= h($cert['name']) ?> completed <strong><?= h($cert['title']) ?></strong>.</p><p>Certificate no. <?= h($cert['code']) ?> · <?= h(fmtDate($cert['issued_at'])) ?></p></section>
  <?php else: ?><p class="flash err">No matching certificate was found.</p><?php endif ?>
<?php endif ?>
