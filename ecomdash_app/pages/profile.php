<?php
require_login();
$u = current_user();
if (is_post()) {
    try {
        if (!password_verify((string)($_POST['current'] ?? ''), $u['password_hash'])) throw new InvalidArgumentException('Current password is wrong.');
        if (($_POST['new'] ?? '') !== ($_POST['confirm'] ?? '')) throw new InvalidArgumentException('New passwords do not match.');
        user_set_password((int)$u['id'], (string)$_POST['new']);
        $_SESSION['sv'] = (int)val('SELECT session_version FROM users WHERE id = ?', [$u['id']]);
        session_regenerate_id(true);
        remember_issue(current_user() ? array_merge($u, ['session_version' => $_SESSION['sv']]) : $u);   // this browser stays signed in with a fresh token
        log_activity('user.password_changed', 'user', (int)$u['id']);
        flash('success', 'Password changed. Other sessions were signed out.');
        redirect('profile');
    } catch (InvalidArgumentException $e) { flash('error', $e->getMessage()); redirect('profile'); }
}
ob_start(); ?>
<div class="page-head"><h1>My profile</h1></div>
<div class="grid g2">
  <div class="card"><h2>Account</h2>
    <dl class="dl"><dt>Name</dt><dd><?= e($u['name']) ?></dd><dt>Email</dt><dd><?= e($u['email']) ?></dd><dt>Role</dt><dd><?= e(roles()[$u['role']]) ?></dd>
    <dt>Stores</dt><dd><?= user_store_ids() === null ? 'All stores' : e(implode(', ', array_column(allowed_stores(), 'name'))) ?></dd>
    <dt>Last login</dt><dd><?= e(fmt_dt($u['last_login_at'])) ?></dd></dl>
  </div>
  <form class="card" method="post" action="<?= e(url('profile')) ?>"><h2>Change password</h2><?= csrf_field() ?>
    <div class="field"><label>Current password</label><input type="password" name="current" required autocomplete="current-password"></div>
    <div class="field" style="margin-top:.6rem"><label>New password (min 8)</label><input type="password" name="new" minlength="8" required autocomplete="new-password"></div>
    <div class="field" style="margin-top:.6rem"><label>Confirm new password</label><input type="password" name="confirm" minlength="8" required autocomplete="new-password"></div>
    <div class="form-actions"><button class="btn btn-primary">Update password</button></div>
  </form>
</div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'My profile']);
