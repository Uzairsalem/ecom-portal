<?php
if (current_user()) redirect('');
$email = '';
if (is_post()) {
    $email = str_in('email');
    [$ok, $msg] = attempt_login($email, (string)($_POST['password'] ?? ''));
    if ($ok) {
        $to = $_SESSION['after_login'] ?? '';
        unset($_SESSION['after_login']);
        if ($to && str_starts_with($to, '/') && !str_starts_with($to, '//')) { header('Location: ' . $to); exit; }
        redirect('');
    }
    if (str_starts_with($msg, 'Too many')) http_response_code(429);
    flash('error', $msg);
}
ob_start(); ?>
<form method="post" action="<?= e(url('login')) ?>" autocomplete="on">
  <?= csrf_field() ?>
  <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username"></div>
  <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" required autocomplete="current-password"></div>
  <button class="btn btn-primary" style="width:100%;margin-top:.3rem">Sign in</button>
  <p class="auth-foot">Forgot your password? Ask an administrator to reset it.</p>
</form>
<?php
view('raw', ['html' => ob_get_clean(), 'title' => 'Sign in'], 'layout_bare');
