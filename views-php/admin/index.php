<h1>Platform overview</h1>
<div class="stats">
<?php foreach (['learners' => 'Registered learners', 'active' => 'Active in last 30 days', 'enrolments' => 'Course enrolments', 'rate' => 'Completion rate', 'certs' => 'Certificates issued', 'pending' => 'Certificates pending'] as $key => $label): ?>
  <div class="stat"><b><?= (int)$stats[$key] ?><?= $key === 'rate' ? '%' : '' ?></b><span><?= h($label) ?></span></div>
<?php endforeach ?>
</div>
<h2>New registrations, last 14 days</h2><div class="tablewrap"><table><thead><tr><th>Date</th><th>Learners</th><th>Chart</th></tr></thead><tbody>
<?php foreach ($days as $day): ?><tr><td><?= h($day['d']) ?></td><td><?= (int)$day['c'] ?></td><td><progress value="<?= (int)$day['c'] ?>" max="<?= (int)$maxDay ?>"></progress></td></tr><?php endforeach ?>
</tbody></table></div>
