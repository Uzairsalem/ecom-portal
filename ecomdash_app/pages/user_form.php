<?php
require_perm('users.manage');
$id = int_in('id');
$u = $id ? one('SELECT * FROM users WHERE id = ?', [$id]) : null;
if ($id && !$u) render_error(404, 'User not found.');
$allCountries = countries(false);
$allStores = lookup('stores', false);
if (is_post()) {
    try {
        $role = str_in('role');
        if (!isset(roles()[$role])) throw new ValidationError(['Invalid role.']);
        if ($u && (int)$u['id'] === (int)current_user()['id'] && $role !== 'admin') throw new ValidationError(['You cannot remove your own admin role.']);
        $email = mb_strtolower(str_in('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new ValidationError(['Enter a valid email address.']);
        if (one('SELECT id FROM users WHERE email = ?' . ($u ? ' AND id <> ?' : ''), $u ? [$email, $id] : [$email])) throw new ValidationError(['A user with this email already exists.']);
        tx(function () use (&$id, $u, $role, $email, $allCountries, $allStores) {
            if ($u) {
                update('users', ['name' => str_in('name') ?: $email, 'email' => $email, 'role' => $role, 'can_add_expenses' => isset($_POST['can_add_expenses']) ? 1 : 0], 'id = ?', [$id]);
                if (str_in('password') !== '') user_set_password($id, str_in('password'));
                if ($u['role'] !== $role) q('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [$id]);
            } else {
                $id = user_create(['name' => str_in('name'), 'email' => $email, 'password' => str_in('password'), 'role' => $role, 'can_add_expenses' => isset($_POST['can_add_expenses'])]);
            }
            q('DELETE FROM user_countries WHERE user_id = ?', [$id]);
            q('DELETE FROM user_stores WHERE user_id = ?', [$id]);
            if ($role !== 'admin') {
                foreach ((array)($_POST['countries'] ?? []) as $c) if (isset($allCountries[(int)$c])) insert('user_countries', ['user_id' => $id, 'country_id' => (int)$c]);
                foreach ((array)($_POST['stores'] ?? []) as $s) if (isset($allStores[(int)$s])) insert('user_stores', ['user_id' => $id, 'store_id' => (int)$s]);
            }
            log_activity($u ? 'user.update' : 'user.create', 'user', $id, ['email' => $email, 'role' => $role, 'countries' => $_POST['countries'] ?? 'all', 'stores' => $_POST['stores'] ?? 'all']);
        });
        flash('success', 'User saved.');
        redirect('users');
    } catch (ValidationError $e) { flash('error', implode(' ', $e->errors)); }
    catch (InvalidArgumentException $e) { flash('error', $e->getMessage()); }
    redirect('users/edit', $id ? ['id' => $id] : []);
}
$myC = $u ? array_map('intval', array_column(all('SELECT country_id FROM user_countries WHERE user_id = ?', [$id]), 'country_id')) : [];
$myS = $u ? array_map('intval', array_column(all('SELECT store_id FROM user_stores WHERE user_id = ?', [$id]), 'store_id')) : [];
ob_start(); ?>
<div class="page-head"><h1><?= $u ? 'Edit user' : 'Add user' ?></h1><a class="btn" href="<?= e(url('users')) ?>">← Users</a></div>
<form class="card" method="post" action="<?= e(url('users/edit', $id ? ['id' => $id] : [])) ?>" style="max-width:900px"><?= csrf_field() ?>
  <div class="form-grid">
    <div class="field"><label class="req">Name</label><input type="text" name="name" value="<?= e($u['name'] ?? '') ?>" required></div>
    <div class="field"><label class="req">Email (login)</label><input type="email" name="email" value="<?= e($u['email'] ?? '') ?>" required></div>
    <div class="field"><label>Role</label><select name="role"><?php foreach (roles() as $k => $v): ?><option value="<?= $k ?>" <?= ($u['role'] ?? 'agent') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
      <div class="hint">Admin: everything. Manager: orders, stock, expenses, reports, settlements view. Agent: orders &amp; calls.</div></div>
    <div class="field"><label class="<?= $u ? '' : 'req' ?>"><?= $u ? 'Reset password (leave empty to keep)' : 'Password (min 8)' ?></label><input type="password" name="password" minlength="8" autocomplete="new-password" <?= $u ? '' : 'required' ?>></div>
    <div class="field span2"><label class="check"><input type="checkbox" name="can_add_expenses" value="1" <?= !empty($u['can_add_expenses']) ? 'checked' : '' ?>> Agent may add expenses (sees only their own)</label></div>
  </div>
  <h2 style="margin-top:1rem">Access <small class="muted">(ignored for admins)</small></h2>
  <p class="hint">Countries: none ticked = all countries. Stores: none ticked in a country = all stores of that country.</p>
  <?php foreach ($allCountries as $c): $cs = array_filter($allStores, fn($s) => (int)$s['country_id'] === (int)$c['id']); ?>
  <div class="card" style="padding:.7rem .9rem;margin-bottom:.6rem">
    <label class="check"><input type="checkbox" name="countries[]" value="<?= $c['id'] ?>" <?= in_array((int)$c['id'], $myC, true) ? 'checked' : '' ?>> <b><?= e(($c['flag'] ?: $c['iso2']) . ' ' . $c['name']) ?></b> <small class="muted"><?= e($c['currency_code']) ?></small></label>
    <?php if ($cs): ?><div class="btn-group" style="margin:.4rem 0 0 1.6rem"><?php foreach ($cs as $s): ?><label class="check tag" style="padding:.3rem .6rem"><input type="checkbox" name="stores[]" value="<?= $s['id'] ?>" <?= in_array((int)$s['id'], $myS, true) ? 'checked' : '' ?>> <?= e($s['name']) ?></label><?php endforeach; ?></div><?php endif; ?>
  </div>
  <?php endforeach; ?>
  <div class="form-actions"><a class="btn" href="<?= e(url('users')) ?>">Cancel</a><button class="btn btn-primary">Save user</button></div>
</form>
<?php view('raw', ['html' => ob_get_clean(), 'title' => $u ? 'Edit user' : 'Add user']);
