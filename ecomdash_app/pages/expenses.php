<?php
require_login();
if (!can('expenses.view') && !can('expenses.create')) render_error(403, 'No access.');
$own = !can('expenses.view'); // agents with expense permission see only their own entries
if (is_post() && in_array(str_in('action'), ['delete', 'bulk_delete'], true)) {
    require_perm('expenses.delete');
    $ids = str_in('action') === 'bulk_delete' ? array_map('intval', (array)($_POST['ids'] ?? [])) : [int_in('id')];
    $n = 0;
    foreach (array_filter($ids) as $xid) if ((int)val('SELECT country_id FROM expenses WHERE id = ?', [$xid]) === current_country_id()) { expense_delete($xid); $n++; }
    if (count($ids) > 1) log_activity('expenses.bulk_delete', 'expense', null, ['count' => $n]);
    flash('success', "$n expense(s) deleted.");
    redirect_back('expenses');
}
$dr = date_range();
$cat = int_in('category');
$store = selected_store();
$p = [$dr['from'], $dr['to']];
$w = ' WHERE e.expense_date >= ? AND e.expense_date <= ? AND e.country_id = ' . current_country_id();
if ($cat) { $w .= ' AND e.category_id = ?'; $p[] = $cat; }
if ($store) { $w .= ' AND e.store_id = ?'; $p[] = $store; }
elseif (user_store_ids() !== null) $w .= ' AND (e.store_id IN (' . implode(',', user_store_ids()) . '))';
if ($own) { $w .= ' AND e.user_id = ?'; $p[] = current_user()['id']; }
$rows = all("SELECT e.*, ec.name AS cat_name, ec.code, a.name AS account_name, s.name AS source_name, pr.name AS product_name, st.name AS store_name, u.name AS user_name
    FROM expenses e JOIN expense_categories ec ON ec.id = e.category_id LEFT JOIN accounts a ON a.id = e.account_id LEFT JOIN sources s ON s.id = e.source_id
    LEFT JOIN products pr ON pr.id = e.product_id LEFT JOIN stores st ON st.id = e.store_id LEFT JOIN users u ON u.id = e.user_id $w ORDER BY e.expense_date DESC, e.id DESC LIMIT 1000", $p);
if (str_in('export') && can('expenses.view')) {
    $out = [['Date', 'Category', 'Amount', 'Currency', 'Amount ' . ws_currency(), 'Account', 'Platform', 'Product', 'Campaign', 'Store', 'Note', 'By']];
    foreach ($rows as $r) $out[] = [$r['expense_date'], $r['cat_name'], $r['amount'], $r['currency'], r2($r['amount'] * $r['fx_rate']), $r['account_name'], $r['source_name'], $r['product_name'], $r['campaign'], $r['store_name'], $r['note'], $r['user_name']];
    send_table($out, 'expenses-' . $dr['from'] . '_' . $dr['to'], str_in('export') === 'xlsx' ? 'xlsx' : 'csv');
}
$byCat = [];
foreach ($rows as $r) $byCat[$r['cat_name']] = ($byCat[$r['cat_name']] ?? 0) + $r['amount'] * $r['fx_rate'];
arsort($byCat);
$fin = can('finance.totals');
ob_start(); ?>
<div class="page-head"><h1>Expenses</h1><div class="btn-group">
  <?php if (can('expenses.view')): ?><details class="menu"><summary class="btn"><?= icon('download') ?>Export<?= icon('chevron') ?></summary><div class="menu-list" role="menu"><a role="menuitem" data-no-pjax href="<?= e(url('expenses', ['export' => 'xlsx', 'category' => $cat ?: null])) ?>"><?= icon('download') ?>Excel (.xlsx)</a><a role="menuitem" data-no-pjax href="<?= e(url('expenses', ['export' => 'csv', 'category' => $cat ?: null])) ?>"><?= icon('download') ?>CSV</a></div></details><?php endif; ?>
  <?php if (can('expenses.create')): ?><a class="btn btn-primary" href="<?= e(url('expenses/edit')) ?>"><?= icon('plus') ?>Add expense</a><?php endif; ?></div></div>
<?= render_partial('_filters', ['dr' => $dr, 'keep' => ['category' => $cat ?: null], 'extra' => '<form method="get" action="' . e(url('expenses')) . '" data-pjax data-autosubmit><select name="category" aria-label="Category"><option value="">All categories</option>' . implode('', array_map(fn($c) => '<option value="' . $c['id'] . '"' . ($cat === (int)$c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>', expense_categories(false))) . '</select></form>']) ?>
<?php if ($fin && $byCat): ?>
<div class="grid g-2-1">
  <div class="card"><h2>By category (<?= e(ws_currency()) ?>)</h2><?= svg_hbars(array_map(fn($k, $v) => ['label' => $k, 'value' => round($v, 2)], array_keys($byCat), $byCat), 'money') ?></div>
  <div class="kpi" style="align-self:start"><div class="k-label">Total</div><div class="k-val"><?= money(array_sum($byCat)) ?></div><div class="k-sub"><?= count($rows) ?> entries</div></div>
</div>
<?php endif; ?>
<div class="card"><div class="table-wrap"><table class="t cards"><thead><tr><?php if (can('expenses.delete')): ?><th class="sel"><input type="checkbox" data-check-all aria-label="Select all"></th><?php endif; ?><th>Date</th><th>Category</th><th>Details</th><th>Account</th><th class="num">Amount</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
  <?php if (can('expenses.delete')): ?><td class="sel"><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Select"></td><?php endif; ?>
  <td data-label="Date" class="nowrap"><?= e(fmt_d($r['expense_date'])) ?></td>
  <td class="card-title" data-label="Category"><b><?= e($r['cat_name']) ?></b> <?= $r['is_demo'] ? '<span class="tag tag-demo">demo</span>' : '' ?></td>
  <td data-label="Details"><small><?= e(implode(' · ', array_filter([$r['source_name'], $r['product_name'], $r['campaign'], $r['store_name'], $r['note']]))) ?></small><?= $r['attachment_path'] ? ' <a href="' . e(url('expenses/file', ['id' => $r['id']])) . '" target="_blank">📎 ' . e($r['attachment_name']) . '</a>' : '' ?></td>
  <td data-label="Account"><?= e($r['account_name'] ?? '—') ?></td>
  <td class="num" data-label="Amount"><b><?= money($r['amount'], $r['currency']) ?></b></td>
  <td class="num"><div class="btn-group"><?php if (can('expenses.edit')): ?><a class="btn btn-sm" href="<?= e(url('expenses/edit', ['id' => $r['id']])) ?>">Edit</a><?php endif; ?>
    <?php if (can('expenses.delete')): ?><form method="post" action="<?= e(url('expenses')) ?>" class="inline-form" data-confirm="Delete this expense?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete"><?= icon('trash') ?></button></form><?php endif; ?></div></td>
</tr><?php endforeach; if (!$rows): ?><tr><td colspan="6" class="empty">No expenses in this period.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php if (can('expenses.delete')): ?>
<div class="bulkbar no-print"><b><span class="bulk-count">0</span> selected</b>
  <form method="post" action="<?= e(url('expenses')) ?>" data-bulk class="btn-group" data-confirm="Delete the selected expenses? Their ledger entries are removed too."><?= csrf_field() ?><input type="hidden" name="action" value="bulk_delete"><input type="hidden" name="_back" value="<?= e(base_url() . ($_SERVER['REQUEST_URI'] ?? '')) ?>"><button class="btn btn-sm btn-danger"><?= icon('trash') ?>Delete</button></form>
</div><?php endif; ?>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Expenses']);
