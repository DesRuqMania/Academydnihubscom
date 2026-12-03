<h1>Courses</h1>
<div class="two">
<form method="post" action="/admin/courses" class="card" enctype="multipart/form-data"><?= csrfField() ?><h2>New course</h2>
<label for="title">Title</label><input id="title" name="title" required>
<label for="image">Course image</label><input id="image" name="image" type="file" accept="image/png,image/jpeg,image/webp"><p class="hint">PNG, JPEG or WebP. Maximum file size: 5 MB.</p>
<label for="cat">Category</label><select id="cat" name="category_id"><option value="">No category</option><?php foreach ($cats as $category): ?><option value="<?= (int)$category['id'] ?>"><?= h($category['name']) ?></option><?php endforeach ?></select>
<label for="track">Type</label><select id="track" name="track"><option value="self-paced">Self-paced course</option><option value="structured">Structured programme</option></select>
<p><button class="btn">Create course</button></p><p class="hint">A final assessment is added automatically. Add its questions before publishing.</p></form>
<form method="post" action="/admin/categories" class="card"><?= csrfField() ?><h2>New category</h2><label for="cname">Category name</label><input id="cname" name="name" required><p><button class="btn alt">Add category</button></p></form>
</div>
<h2>All courses</h2><div class="tablewrap"><table><thead><tr><th>Course</th><th>Category</th><th>Lessons</th><th>Enrolled</th><th>Status</th></tr></thead><tbody>
<?php foreach ($courses as $course): ?><tr><td><a href="/admin/courses/<?= (int)$course['id'] ?>"><?= h($course['title']) ?></a><br><span class="small muted"><?= h($course['track']) ?></span></td><td><?= h($course['cat_name']) ?></td><td><?= (int)$course['lessons'] ?></td><td><?= (int)$course['enrolled'] ?></td><td><?= dbBool($course['published']) ? 'Published' : 'Draft' ?></td></tr><?php endforeach ?>
</tbody></table></div>
