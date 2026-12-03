<h1>Certificates</h1><div class="tablewrap"><table><thead><tr><th>Learner</th><th>Course</th><th>Code</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><?= h($row['name']) ?><br><?= h($row['phone']) ?></td><td><?= h($row['title']) ?></td><td><?= h($row['code']) ?></td><td><?= h($row['status']) ?></td><td>
<?php foreach (['pending' => ['approve','Approve'], 'issued' => ['revoke','Revoke'], 'revoked' => ['reinstate','Reinstate']] as $status => [$action, $label]): if ($row['status'] === $status): ?><form method="post" action="/admin/certificates/<?= (int)$row['id'] ?>/<?= $action ?>" class="inline"><?= csrfField() ?><button class="btn sm"><?= $label ?></button></form><?php endif; endforeach ?>
</td></tr><?php endforeach ?>
</tbody></table></div>
