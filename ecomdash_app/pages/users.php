<?php
require_perm('users.manage');
if (is_post()) {
    $ids = str_in('action') === 'bulk_delete' ? array_map('intval', (array)($_POST['ids'] ?? [])) : [int_in('id')];
    $mode = str_in('mode');
    $ok = 0; $msgs = [];
    foreach (array_filter($ids) as $uid) {
        $u = one('SELECT * FROM users WHERE id = ?', [$uid]);
        if (!$u) continue;
        try {
            if (str_in('action') === 'toggle') {
                if ($uid === (int)current_user()['id']) throw new ValidationError(['You cannot deactivate yourself.']);
                q('UPDATE users SET active = 1 - active, session_version = session_version + 1 WHERE id = ?', [$uid]);
                log_activity('user.toggle', 'user', $uid, ['name' => $u['name']]);
                $ok++; continue;
            }
            if ($g = entity_delete_guard('users', $uid)) throw new ValidationError([$g]);
            $usage = entity_usage('users', $uid);
            if ($usage && $mode === 'deactivate') { q('UPDATE users SET active = 0, session_version = session_version + 1 WHERE id = ?', [$uid]); $ok++; continue; }
            if ($usage && $mode !== 'cascade') { $msgs[] = $u['name'] . ' is linked to ' . usage_text($usage); $_SESSION['pending_user_delete'][] = $uid; continue; }
            entity_delete('users', $uid, true);
            $ok++;
        } catch (ValidationError $e) { $msgs[] = $u['name'] . ': ' . implode(' ', $e->errors); }
    }
    if ($ok) flash('success', "$ok user(s) updated.");
    if ($msgs) flash('warn', implode(' · ', array_slice($msgs, 0, 5)));
    redirect('users', !empty($_SESSION['pending_user_delete']) ? ['confirm' => 1] : []);
}
$rows = all('SELECT * FROM users ORDER BY active DESC, role, name');
$uc = []; foreach (all('SELECT uc.user_id, c.flag, c.iso2 FROM user_countries uc JOIN countries c ON c.id = uc.country_id') as $r) $uc[$r['user_id']][] = $r['flag'] ?: $r['iso2'];
$us = []; foreach (all('SELECT us.user_id, s.name FROM user_stores us JOIN stores s ON s.id = us.store_id') as $r) $us[$r['user_id']][] = $r['name'];
ob_start(); ?>
<div class="page-head"><h1>Users</h1><a class="btn btn-primary" href="<?= e(url('users/edit')) ?>"><?= icon('plus') ?>Add user</a></div>
<?php if (int_in('confirm') && !empty($_SESSION['pending_user_delete'])): $pend = array_unique($_SESSION['pending_user_delete']); unset($_SESSION['pending_user_delete']); ?>
<div class="card danger-zone"><h2><?= icon('alert') ?> These users have orders or expenses</h2><p class="muted">Deactivate keeps them in history (recommended). Cascade deletes the account; their orders/expenses stay but become unassigned.</p>
  <div class="btn-group">
    <form method="post" action="<?= e(url('users')) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="bulk_delete"><input type="hidden" name="mode" value="deactivate"><?php foreach ($pend as $x): ?><input type="hidden" name="ids[]" value="<?= (int)$x ?>"><?php endforeach; ?><button class="btn btn-primary">Deactivate instead</button></form>
    <form method="post" action="<?= e(url('users')) ?>" class="inline-form" data-confirm="Delete these users permanently?"><?= csrf_field() ?><input type="hidden" name="action" value="bulk_delete"><input type="hidden" name="mode" value="cascade"><?php foreach ($pend as $x): ?><input type="hidden" name="ids[]" value="<?= (int)$x ?>"><?php endforeach; ?><button class="btn btn-danger"><?= icon('trash') ?>Delete with cascade</button></form>
    <a class="btn" href="<?= e(url('users')) ?>">Cancel</a></div></div>
<?php endif; ?>
<div class="card"><div class="table-wrap"><table class="t cards"><thead><tr><th class="sel"><input type="checkbox" data-check-all aria-label="Select all"></th><th>Name</th><th>Email</th><th>Role</th><th>Countries</th><th>Stores</th><th>Last login</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr class="<?= $r['active'] ? '' : 'muted-row' ?>">
  <td class="sel"><?php if ((int)$r['id'] !== (int)current_user()['id']): ?><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Select"><?php endif; ?></td>
  <td class="card-title" data-label="Name"><b><?= e($r['name']) ?></b> <?= $r['is_demo'] ? '<span class="tag tag-demo">demo</span>' : '' ?><?= $r['active'] ? '' : ' <span class="tag">inactive</span>' ?></td>
  <td data-label="Email"><?= e($r['email']) ?></td><td data-label="Role"><?= e(roles()[$r['role']] ?? $r['role']) ?></td>
  <td data-label="Countries"><?= $r['role'] === 'admin' || empty($uc[$r['id']]) ? '<small class="muted">All</small>' : e(implode(' ', $uc[$r['id']])) ?></td>
  <td data-label="Stores"><small class="muted"><?= $r['role'] === 'admin' || empty($us[$r['id']]) ? 'All in their countries' : e(implode(', ', $us[$r['id']])) ?></small></td>
  <td data-label="Last login"><small><?= $r['last_login_at'] ? e(fmt_dt($r['last_login_at'])) : '—' ?></small></td>
  <td class="num"><div class="btn-group"><a class="btn btn-sm" href="<?= e(url('users/edit', ['id' => $r['id']])) ?>">Edit</a>
    <?php if ((int)$r['id'] !== (int)current_user()['id']): ?>
    <form method="post" action="<?= e(url('users')) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-ghost"><?= $r['active'] ? 'Deactivate' : 'Activate' ?></button></form>
    <form method="post" action="<?= e(url('users')) ?>" class="inline-form" data-confirm="Delete user <?= e($r['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete"><?= icon('trash') ?></button></form>
    <?php endif; ?></div></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<div class="bulkbar no-print"><b><span class="bulk-count">0</span> selected</b>
  <form method="post" action="<?= e(url('users')) ?>" data-bulk class="btn-group" data-confirm="Delete the selected users?"><?= csrf_field() ?><input type="hidden" name="action" value="bulk_delete"><button class="btn btn-sm btn-danger"><?= icon('trash') ?>Delete</button></form></div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Users']);
