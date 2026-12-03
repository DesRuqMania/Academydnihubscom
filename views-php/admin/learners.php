<h1>Learners</h1><form method="get" action="/admin/learners" class="search"><label>Search learners<input name="q" value="<?= h($q) ?>"></label><button class="btn">Search</button></form>
<div class="tablewrap"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Enrolled</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><?= h($row['name']) ?></td><td><?= h($row['email']) ?></td><td><?= h($row['role']) ?></td><td><?= (int)$row['enrolled'] ?></td><td><?= dbBool($row['active']) ? 'Active' : 'Suspended' ?></td><td>
<form method="post" action="/admin/learners/<?= (int)$row['id'] ?>/toggle" class="inline"><?= csrfField() ?><button class="btn sm"><?= dbBool($row['active']) ? 'Suspend' : 'Activate' ?></button></form>
<form method="post" action="/admin/learners/<?= (int)$row['id'] ?>/role" class="inline"><?= csrfField() ?><select name="role"><?php foreach (['learner','instructor','admin'] as $role): ?><option <?= $row['role'] === $role ? 'selected' : '' ?>><?= $role ?></option><?php endforeach ?></select><button class="btn sm">Set role</button></form>
<form method="post" action="/admin/learners/<?= (int)$row['id'] ?>/reset-link" class="inline"><?= csrfField() ?><button class="btn alt sm">Reset link</button></form></td></tr><?php endforeach ?>
</tbody></table></div>
