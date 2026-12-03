<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $title ? h($title) . ' | ' : '' ?>DNI Hub Academy</title>
<meta name="description" content="Free digital skills courses with verifiable certificates from Digital Nasarawa Innovation Hub.">
<link rel="stylesheet" href="/style.css">
<script src="/app.js" defer></script>
</head>
<body class="<?= !empty($ds) ? 'ds' : '' ?>">
<a class="skip" href="#main">Skip to content</a>
<header class="top"><div class="wrap bar">
  <a class="brand" href="/"><?php if ($hasLogo): ?><img src="/img/logo.jpeg" alt="DNI Hub" width="32" height="32"><?php else: ?><span class="mark" aria-hidden="true"></span><?php endif ?><span>DNI Hub <b>Academy</b></span></a>
  <nav aria-label="Main">
    <a href="/courses">Courses</a><a href="/leaderboard">Leaderboard</a><a href="/verify">Verify certificate</a>
    <?php if ($user): ?>
      <a href="/dashboard">My learning</a>
      <?php if ($isStaff): ?><a href="/admin">Admin</a><?php endif ?>
      <?php if ($isAlumni): ?><a href="/alumni">Alumni forum</a><?php endif ?>
      <a href="/profile"><?= h(explode(' ', $user['name'])[0]) ?></a>
      <form method="post" action="/logout" class="inline"><?= csrfField() ?><button class="link">Log out</button></form>
    <?php else: ?>
      <a href="/login">Log in</a><a class="btn sm" href="/register">Join free</a>
    <?php endif ?>
  </nav>
</div></header>
<?php if ($isStaff && str_starts_with($path, '/admin')): ?>
<div class="subnav"><nav class="wrap" aria-label="Admin">
<?php
$links = [['/admin', 'Overview'], ['/admin/courses', 'Courses']];
if ($isAdmin) $links[] = ['/admin/jobs', 'Alumni jobs'];
$links[] = ['/admin/reports', 'Reports'];
if ($isAdmin) array_push($links, ['/admin/learners', 'Learners'], ['/admin/certificates', 'Certificates'], ['/admin/settings', 'Settings']);
foreach ($links as [$href, $label]):
?>
  <a href="<?= h($href) ?>" <?= ($path === $href || ($href !== '/admin' && str_starts_with($path, $href))) ? 'aria-current="page"' : '' ?>><?= h($label) ?></a>
<?php endforeach ?>
</nav></div>
<?php endif ?>
<main id="main" class="wrap">
<?php if ($flash): ?><p class="flash <?= h($flash['type']) ?>" role="status"><?= h($flash['msg']) ?></p><?php endif ?>
