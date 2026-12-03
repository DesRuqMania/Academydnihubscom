<h1>Reset password</h1>
<?php if ($sent): ?><p class="flash ok">If an active account matches that email, password reset instructions have been sent.</p><?php else: ?>
<p>Enter your account email and we will send a reset link if it matches an active account.</p>
<form method="post" action="/forgot" class="form narrow"><?= csrfField() ?><label for="email">Email</label><input id="email" name="email" type="email" required><p><button class="btn">Send reset link</button></p></form>
<?php endif ?>
