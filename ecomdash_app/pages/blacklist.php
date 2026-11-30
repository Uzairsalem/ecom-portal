<?php
require_perm('blacklist.manage');
if (is_post()) {
    $a = str_in('action');
    if ($a === 'add') {
        $cid = int_in('country_id') ?: current_country_id();
        $p = normalize_phone(str_in('phone'), $cid);
        if (!$p || !is_valid_phone(str_in('phone'), $cid)) { flash('error', 'Enter a valid phone number.'); redirect('blacklist'); }
        if (one('SELECT id FROM blacklist WHERE phone = ?', [$p])) { flash('warn', 'That number is already blacklisted.'); redirect('blacklist'); }
        insert('blacklist', ['phone' => $p, 'reason' => mb_substr(str_in('reason'), 0, 255) ?: null, 'user_id' => current_user()['id'], 'created_at' => now()]);
        log_activity('blacklist.add', 'blacklist', null, ['phone' => $p]);
        flash('success', 'Number blacklisted.');
    } elseif (in_array($a, ['delete', 'bulk_delete'], true)) {
        $ids = $a === 'bulk_delete' ? array_map('intval', (array)($_POST['ids'] ?? [])) : [int_in('id')];
        $n = 0; foreach (array_filter($ids) as $i) $n += q('DELETE FROM blacklist WHERE id = ?', [$i])->rowCount();
        log_activity('blacklist.remove', 'blacklist', null, ['count' => $n]);
        flash('success', "$n number(s) removed from the blacklist.");
    }
    redirect('blacklist');
}
$q = str_in('q');
$rows = all('SELECT b.*, u.name AS user_name FROM blacklist b LEFT JOIN users u ON u.id = b.user_id' . ($q !== '' ? ' WHERE b.phone LIKE ? OR b.reason LIKE ?' : '') . ' ORDER BY b.id DESC LIMIT 500', $q !== '' ? ["%$q%", "%$q%"] : []);
ob_start(); ?>
<div class="page-head"><h1>Phone blacklist</h1></div>
<div class="grid g-2-1">
  <div class="card">
    <form method="get" action="<?= e(url('blacklist')) ?>" data-pjax data-autosubmit class="filterbar" style="margin:0 0 .6rem"><?php if (!cfg('pretty_urls', true)): ?><input type="hidden" name="r" value="blacklist"><?php endif; ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search phone or reason"></form>
    <div class="table-wrap"><table class="t cards"><thead><tr><th class="sel"><input type="checkbox" data-check-all aria-label="Select all"></th><th>Phone</th><th>Reason</th><th>Added</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td class="sel"><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Select"></td>
      <td class="card-title" data-label="Phone"><b><?= e($r['phone']) ?></b> <?= $r['is_demo'] ? '<span class="tag tag-demo">demo</span>' : '' ?></td><td data-label="Reason"><?= e($r['reason'] ?? '—') ?></td>
      <td data-label="Added"><small><?= e(fmt_dt($r['created_at'])) ?><?= $r['user_name'] ? ' · ' . e($r['user_name']) : '' ?></small></td>
      <td class="num"><form method="post" action="<?= e(url('blacklist')) ?>" class="inline-form" data-confirm="Remove this number from the blacklist?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Remove"><?= icon('trash') ?></button></form></td></tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="5" class="empty">No blacklisted numbers.</td></tr><?php endif; ?>
    </tbody></table></div></div>
  <form class="card" method="post" action="<?= e(url('blacklist')) ?>"><h2>Add number</h2><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="field"><label class="req">Phone</label><input type="tel" name="phone" required placeholder="<?= e(ws()['phone_example'] ?? '') ?>"></div>
    <div class="field"><label>Country format</label><select name="country_id"><?php foreach (allowed_countries() as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$c['id'] === current_country_id() ? 'selected' : '' ?>><?= e(($c['flag'] ?: '') . ' ' . $c['name'] . ' (+' . $c['phone_code'] . ')') ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Reason</label><input type="text" name="reason" maxlength="255" placeholder="e.g. refused 3 deliveries"></div>
    <div class="form-actions"><button class="btn btn-danger"><?= icon('ban') ?>Blacklist</button></div>
    <p class="hint">New orders from blacklisted numbers show a warning. Numbers are stored in international format, so the list covers every country.</p></form>
</div>
<div class="bulkbar no-print"><b><span class="bulk-count">0</span> selected</b>
  <form method="post" action="<?= e(url('blacklist')) ?>" data-bulk class="btn-group" data-confirm="Remove the selected numbers?"><?= csrf_field() ?><input type="hidden" name="action" value="bulk_delete"><button class="btn btn-sm btn-danger"><?= icon('trash') ?>Remove</button></form></div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Blacklist']);
