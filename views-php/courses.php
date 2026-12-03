<h1>Courses</h1>
<form method="get" action="/courses" class="search">
  <label for="q">Search courses</label><input id="q" name="q" value="<?= h($q) ?>" type="search">
  <label for="cat">Category</label><select id="cat" name="cat"><option value="">All categories</option><?php foreach ($cats as $category): ?><option value="<?= h($category['slug']) ?>" <?= $cat === $category['slug'] ? 'selected' : '' ?>><?= h($category['name']) ?></option><?php endforeach ?></select>
  <button class="btn">Search</button>
</form>
<div class="grid"><?php foreach ($courses as $course) { require __DIR__ . '/partials/course_card.php'; } ?></div>
<?php if (!$courses): ?><p>No courses match your search yet.</p><?php endif ?>
