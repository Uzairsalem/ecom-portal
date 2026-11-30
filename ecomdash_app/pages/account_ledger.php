<?php
require_perm('accounts.view');
$id = int_in('id');
$acc = account($id);
if (!$acc || !user_can_country((int)$acc['country_id'])) render_error(404, 'Account not found.');
if ((int)$acc['country_id'] !== current_country_id()) current_country_id((int)$acc['country_id']);
$dr = date_range();
$L = account_ledger($id, $dr['from'], $dr['to']);
if (str_in('export')) {
    $rows = [['Date', 'Type', 'Description', 'Amount', 'Running balance', 'By']];
    $rows[] = [$dr['from'], 'opening', 'Opening balance', '', $L['opening'], ''];
    foreach ($L['rows'] as $r) $rows[] = [$r['entry_date'], $r['type'], $r['description'], $r['amount'], $r['running'], $r['user_name']];
    send_table($rows, 'ledger-' . preg_replace('/\W+/', '-', $acc['name']) . '-' . $dr['from'] . '_' . $dr['to'], str_in('export') === 'xlsx' ? 'xlsx' : 'csv');
}
$in = array_sum(array_map(fn($r) => max(0, (float)$r['amount']), $L['rows']));
$out = array_sum(array_map(fn($r) => min(0, (float)$r['amount']), $L['rows']));
$refLink = function ($r) {
    return match ($r['ref_type']) {
        'expense' => url('expenses/edit', ['id' => $r['ref_id']]),
        'settlement' => url('settlements/batch', ['id' => $r['ref_id']]),
        'cod' => ($oid = val('SELECT order_id FROM cod_collections WHERE id = ?', [$r['ref_id']])) ? url('orders/view', ['id' => $oid]) : null,
        default => null,
    };
};
ob_start(); ?>
<div class="page-head"><h1><?= e($acc['name']) ?> <small class="muted"><?= e($acc['currency']) ?></small></h1><div class="btn-group">
  <a class="btn" data-no-pjax href="<?= e(url('accounts/ledger', ['id' => $id, 'export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a><a class="btn" data-no-pjax href="<?= e(url('accounts/ledger', ['id' => $id, 'export' => 'xlsx'])) ?>"><?= icon('download') ?>Excel</a><a class="btn" href="<?= e(url('accounts')) ?>">← Accounts</a></div></div>
<?= render_partial('_filters', ['dr' => $dr, 'keep' => ['id' => $id], 'showStore' => false]) ?>
<div class="kpis">
  <div class="kpi"><div class="k-label">Opening</div><div class="k-val"><?= money($L['opening'], $acc['currency']) ?></div></div>
  <div class="kpi"><div class="k-label">Money in</div><div class="k-val pos"><?= money($in, $acc['currency']) ?></div></div>
  <div class="kpi"><div class="k-label">Money out</div><div class="k-val neg"><?= money($out, $acc['currency']) ?></div></div>
  <div class="kpi"><div class="k-label">Closing</div><div class="k-val"><?= money($L['closing'], $acc['currency']) ?></div></div>
</div>
<div class="card"><div class="table-wrap"><table class="t cards"><thead><tr><th>Date</th><th>Type</th><th>Description</th><th class="num">Amount</th><th class="num">Balance</th></tr></thead><tbody>
<tr class="muted-row"><td data-label="Date"><?= e(fmt_d($dr['from'])) ?></td><td data-label="Type">—</td><td data-label="Description">Opening balance</td><td class="num"></td><td class="num" data-label="Balance"><?= money($L['opening'], $acc['currency']) ?></td></tr>
<?php foreach ($L['rows'] as $r): $lnk = $refLink($r); ?><tr><td data-label="Date" class="nowrap"><?= e(fmt_d($r['entry_date'])) ?></td><td data-label="Type"><span class="tag"><?= e(str_replace('_', ' ', $r['type'])) ?></span></td>
  <td data-label="Description"><?= $lnk ? '<a href="' . e($lnk) . '">' . e($r['description']) . '</a>' : e($r['description']) ?></td>
  <td class="num <?= $r['amount'] < 0 ? 'neg' : 'pos' ?>" data-label="Amount"><?= money($r['amount'], $acc['currency']) ?></td><td class="num" data-label="Balance"><?= money($r['running'], $acc['currency']) ?></td></tr><?php endforeach; ?>
<?php if (!$L['rows']): ?><tr><td colspan="5" class="empty">No entries in this period.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => $acc['name']]);
