<article class="card course">
  <?php if (!empty($course['image_path'])): ?><a href="/courses/<?= h($course['slug']) ?>"><img class="course-image" src="<?= h($course['image_path']) ?>" alt=""></a><?php endif ?>
  <?php if (!empty($course['cat_name'])): ?><p class="tag"><?= h($course['cat_name']) ?></p><?php endif ?>
  <h3><a href="/courses/<?= h($course['slug']) ?>"><?= h($course['title']) ?></a></h3>
  <p><?= h($course['summary']) ?></p>
  <p class="small muted"><?= h($course['duration'] ?? '') ?> · <?= (int)($course['lesson_count'] ?? 0) ?> lessons</p>
</article>
