<?php
if (!cfg('installer_enabled', true)) render_error(404, 'Installer disabled.');
$dbOk = true; $dbErr = '';
try { db(); } catch (Throwable $e) { $dbOk = false; $dbErr = $e->getMessage(); }
if ($dbOk && tables_exist() && is_installed()) {
    flash('info', 'Already installed. Sign in below.');
    redirect('login');
}
$errors = [];
if (is_post() && $dbOk) {
    try {
        install_schema();
        user_create(['name' => str_in('name') ?: 'Admin', 'email' => str_in('email'), 'password' => (string)($_POST['password'] ?? ''), 'role' => 'admin']);
        if (str_in('business_name') !== '') set_setting('business_name', str_in('business_name'));
        @file_put_contents(storage_path('installed.lock'), date('c'));
        [$ok] = attempt_login(str_in('email'), (string)$_POST['password']);
        flash('success', 'Installation complete. Welcome to ' . app_name() . '!');
        redirect('');
    } catch (InvalidArgumentException $e) { $errors[] = $e->getMessage(); }
}
$checks = [
    'PHP ≥ 8.1' => version_compare(PHP_VERSION, '8.1.0', '>='),
    'PDO ' . cfg('db.driver', 'mysql') => extension_loaded('pdo_' . (cfg('db.driver') === 'sqlite' ? 'sqlite' : 'mysql')),
    'mbstring' => extension_loaded('mbstring'),
    'zlib (xlsx import/export)' => function_exists('gzinflate'),
    'SimpleXML (xlsx import)' => extension_loaded('simplexml'),
    'fileinfo (upload checks)' => extension_loaded('fileinfo'),
    'Storage writable' => is_writable(storage_path()),
    'Database connection' => $dbOk,
];
ob_start(); ?>
<h2 style="text-align:center">Installer</h2>
<table class="t" style="margin-bottom:1rem"><tbody>
<?php foreach ($checks as $k => $ok): ?><tr><td><?= e($k) ?></td><td class="num"><?= $ok ? '<span class="pos">✔ OK</span>' : '<span class="neg">✖ Missing</span>' ?></td></tr><?php endforeach; ?>
</tbody></table>
<?php if (!$dbOk): ?><div class="alert alert-error">Database connection failed. Edit <code>config.php</code> in the app folder. <br><small><?= e(cfg('debug') ? $dbErr : 'Enable debug in config.php to see details.') ?></small></div><?php endif; ?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
<?php if ($dbOk): ?>
<form method="post" action="<?= e(url('install')) ?>">
  <?= csrf_field() ?>
  <div class="field"><label>Business name</label><input type="text" name="business_name" value="<?= e(str_in('business_name', '')) ?>"></div>
  <div class="field"><label class="req">Admin name</label><input type="text" name="name" value="<?= e(str_in('name')) ?>" required></div>
  <div class="field"><label class="req">Admin email</label><input type="email" name="email" value="<?= e(str_in('email')) ?>" required></div>
  <div class="field"><label class="req">Password (min 8 chars)</label><input type="password" name="password" minlength="8" required autocomplete="new-password"></div>
  <button class="btn btn-primary" style="width:100%">Create tables &amp; admin</button>
  <p class="auth-foot">After installing you can set <code>'installer_enabled' =&gt; false</code> in config.php.</p>
</form>
<?php endif;
view('raw', ['html' => ob_get_clean(), 'title' => 'Install', 'tagline' => 'First-time setup'], 'layout_bare');
