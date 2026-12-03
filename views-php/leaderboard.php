<h1>Leaderboard</h1>
<p>Learning points are awarded for completing lessons, earning badges and finishing courses.</p>
<div class="tablewrap"><table><thead><tr><th>Rank</th><th>Learner</th><th>Points</th><th>Certificates</th></tr></thead><tbody>
<?php foreach ($rows as $i => $row): ?><tr><td><?= $i + 1 ?></td><td><?= h($row['label']) ?></td><td><?= (int)$row['points'] ?></td><td><?= (int)$row['certs'] ?></td></tr><?php endforeach ?>
</tbody></table></div>
