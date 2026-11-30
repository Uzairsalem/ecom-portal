<?php
require_perm('activity.view');
$dr = date_range();
$uid = int_in('user');
$act = str_in('act');
$scope = str_in('scope', 'ws');
$p = [$dr['from'] . ' 00:00:00', $dr['to'] . ' 23:59:59'];
$w = ' WHERE a.created_at >= ? AND a.created_at <= ?';
if ($scope !== 'all') { $w .= ' AND (a.country_id = ? OR a.country_id IS NULL)'; $p[] = current_country_id(); }
if ($uid) { $w .= ' AND a.user_id = ?'; $p[] = $uid; }
if ($act !== '') { $w .= ' AND a.action LIKE ?'; $p[] = $act . '%'; }
$total = (int)val("SELECT COUNT(*) FROM activity_log a $w", $p);
$pg = paginate($total, 100, int_in('page', 1));
$rows = all("SELECT a.*, u.name AS user_name, c.flag, c.iso2 FROM activity_log a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN countries c ON c.id = a.country_id $w ORDER BY a.id DESC LIMIT 100 OFFSET " . (int)$pg['offset'], $p);
$groups = ['' => 'All actions', 'order' => 'Orders', 'delete' => 'Deletions', 'data.' => 'Data management', 'settings' => 'Settings', 'settlement' => 'Settlements', 'expense' => 'Expenses', 'user' => 'Users', 'login' => 'Sign-ins', 'demo' => 'Demo data'];
$keep = ['user' => $uid ?: null, 'act' => $act ?: null, 'scope' => $scope !== 'ws' ? $scope : null];
$link = function (array $a): ?string {
    return match ($a['entity']) { 'order' => $a['entity_id'] && one('SELECT id FROM orders WHERE id = ?', [$a['entity_id']]) ? url('orders/view', ['id' => $a['entity_id']]) : null,
        'settlement' => $a['entity_id'] ? url('settlements/batch', ['id' => $a['entity_id']]) : null, default => null };
};
ob_start(); ?>
<div class="page-head"><h1>Activity log</h1></div>
<?= render_partial('_filters', ['dr' => $dr, 'keep' => $keep, 'showStore' => false, 'extra' => '<form method="get" action="' . e(url('activity')) . '" data-pjax data-autosubmit class="btn-group">' . (cfg('pretty_urls', true) ? '' : '<input type="hidden" name="r" value="activity">')
    . '<select name="user" aria-label="User"><option value="">All users</option>' . implode('', array_map(fn($u) => '<option value="' . $u['id'] . '"' . ($uid === (int)$u['id'] ? ' selected' : '') . '>' . e($u['name']) . '</option>', users_list(false))) . '</select>'
    . '<select name="act" aria-label="Action">' . implode('', array_map(fn($k, $v) => '<option value="' . e($k) . '"' . ($act === $k ? ' selected' : '') . '>' . e($v) . '</option>', array_keys($groups), $groups)) . '</select>'
    . '<select name="scope" aria-label="Country"><option value="ws">' . e((ws()['flag'] ?? '') . ' ' . (ws()['name'] ?? '')) . '</option><option value="all"' . ($scope === 'all' ? ' selected' : '') . '>All countries</option></select></form>']) ?>
<div class="card"><div class="table-wrap"><table class="t cards"><thead><tr><th>When</th><th>Who</th><th>What</th><th>Details</th><th class="hide-sm">IP</th></tr></thead><tbody>
<?php foreach ($rows as $a): $l = $link($a); ?><tr>
  <td data-label="When" class="nowrap"><small><?= e(fmt_dt($a['created_at'])) ?></small> <?= $a['flag'] || $a['iso2'] ? '<span title="Workspace">' . e($a['flag'] ?: $a['iso2']) . '</span>' : '' ?></td>
  <td class="card-title" data-label="Who"><?= e($a['user_name'] ?? 'System') ?></td>
  <td data-label="What"><?= $l ? '<a href="' . e($l) . '">' . e(activity_label($a)) . '</a>' : e(activity_label($a)) ?></td>
  <td data-label="Details"><small class="muted"><?= e(mb_strimwidth((string)$a['details'], 0, 160, '…')) ?></small></td>
  <td class="hide-sm" data-label="IP"><small class="faint"><?= e($a['ip'] ?? '') ?></small></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="5" class="empty">No activity in this period.</td></tr><?php endif; ?>
</tbody></table></div>
<div class="pager"><span><?= number_format($total) ?> entries · page <?= $pg['page'] ?> of <?= $pg['pages'] ?></span><span class="btn-group">
  <?php if ($pg['page'] > 1): ?><a class="btn btn-sm" href="<?= e(url('activity', $keep + ['page' => $pg['page'] - 1])) ?>">← Prev</a><?php endif; ?>
  <?php if ($pg['page'] < $pg['pages']): ?><a class="btn btn-sm" href="<?= e(url('activity', $keep + ['page' => $pg['page'] + 1])) ?>">Next →</a><?php endif; ?></span></div></div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Activity log']);
