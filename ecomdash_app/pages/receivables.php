<?php
require_perm('accounts.view');
if (is_post()) {
    try {
        $a = str_in('action');
        if ($a === 'add') { receivable_save($_POST); flash('success', 'Receivable added.'); }
        elseif ($a === 'receive') { receivable_receive(int_in('id'), int_in('account_id'), str_in('date', today())); flash('success', 'Marked as received and posted to the account.'); }
        elseif ($a === 'cancel') { update('receivables', ['status' => 'cancelled'], 'id = ?', [int_in('id')]); log_activity('receivable.cancel', 'receivable', int_in('id')); flash('success', 'Receivable cancelled.'); }
    } catch (ValidationError $e) { flash('error', implode(' ', $e->errors)); }
    redirect('receivables');
}
$list = receivables_list();
$accs = array_filter(ws_lookup('accounts'), fn($a) => $a['type'] !== 'courier');
$cod = array_values(array_filter($list, fn($r) => $r['kind'] === 'cod'));
$manual = array_values(array_filter($list, fn($r) => $r['kind'] === 'manual'));
$wc = ws_currency();   // totals in the workspace currency (money() labels with it)
$codTotal = array_sum(array_map(fn($r) => convert_amount((float)$r['amount'], $r['currency'], $wc), $cod));
$manualTotal = array_sum(array_map(fn($r) => convert_amount((float)$r['amount'], $r['currency'], $wc), $manual));
$overdue = array_filter($list, fn($r) => $r['due_date'] && $r['due_date'] < today());
$days = (int)setting('cod_due_days', 7);
ob_start(); ?>
<div class="page-head"><h1>Receivables</h1><?php if (can('settlements.view')): ?><a class="btn btn-secondary" href="<?= e(url('settlements')) ?>"><?= icon('truck') ?>Courier COD</a><?php endif; ?></div>
<div class="kpis">
  <div class="kpi"><div class="k-label">Couriers owe you</div><div class="k-val"><?= money($codTotal, $wc) ?></div><div class="k-sub"><?= array_sum(array_column($cod, 'orders')) ?> orders, net of courier deductions</div></div>
  <div class="kpi"><div class="k-label">Other expected</div><div class="k-val"><?= money($manualTotal, $wc) ?></div><div class="k-sub"><?= count($manual) ?> open</div></div>
  <div class="kpi"><div class="k-label">Overdue</div><div class="k-val <?= $overdue ? 'neg' : '' ?>"><?= count($overdue) ?></div><div class="k-sub">COD is due <?= $days ?> days after delivery</div></div>
</div>

<section class="card" aria-labelledby="h-cod"><div class="card-head"><h2 id="h-cod">Owed by couriers</h2><small class="muted">added automatically when an order with a courier is marked Delivered · cleared when you record the courier's settlement</small></div>
  <?php if ($cod): ?><div class="owed-list">
  <?php foreach ($cod as $r): $od = $r['due_date'] && $r['due_date'] < today(); $rows = cod_pending_for((int)$r['id']); ?>
    <div class="owed" data-courier="<?= (int)$r['id'] ?>">
      <div class="owed-head">
        <div class="who"><b><?= e($r['counterparty']) ?></b><br><small class="muted"><?= (int)$r['orders'] ?> order<?= $r['orders'] == 1 ? '' : 's' ?> · COD <?= money($r['gross'], $r['currency']) ?> − delivery &amp; COD fees <?= money($r['delivery_fees'] ?? ($r['fees'] - ($r['return_fees'] ?? 0)), $r['currency']) ?><?= (float)($r['return_fees'] ?? 0) ? ' − return fees ' . money($r['return_fees'], $r['currency']) . ' (' . (int)($r['returns'] ?? 0) . ')' : '' ?> · <span class="<?= $od ? 'neg' : '' ?>">due <?= e(fmt_d($r['due_date'])) ?><?= $od ? ' (overdue)' : '' ?></span></small></div>
        <div class="amt" title="Net owed after courier fees"><?= money($r['amount'], $r['currency']) ?></div>
        <a class="btn btn-sm btn-primary" href="<?= e(url('settlements/courier', ['id' => $r['id']])) ?>"><?= can('settlements.manage') ? 'Record settlement' : 'Open' ?></a>
      </div>
      <details data-remember="recv-<?= (int)$r['id'] ?>"><summary>Show the <?= count($rows) ?> order<?= count($rows) === 1 ? '' : 's' ?></summary>
        <div class="table-wrap"><table class="t cards"><thead><tr><th>Order</th><th>Delivered</th><th>Customer</th><th class="num">COD</th><th class="num">Fee</th><th class="num">Net</th></tr></thead><tbody>
        <?php foreach ($rows as $p): ?><tr><td class="card-title" data-label="Order"><a href="<?= e(url('orders/view', ['id' => $p['order_id']])) ?>"><?= e($p['order_no']) ?></a></td><td data-label="Delivered"><?= e(fmt_d($p['delivered_date'])) ?></td><td data-label="Customer"><?= e($p['customer_name']) ?></td>
          <td class="num" data-label="COD"><?= money($p['amount_collected'], $p['currency']) ?></td><td class="num" data-label="Fee"><?= money($p['courier_fee'], $p['currency']) ?></td><td class="num" data-label="Net"><b><?= money($p['amount_collected'] - $p['courier_fee'], $p['currency']) ?></b></td></tr><?php endforeach; ?>
        </tbody></table></div>
      </details>
    </div>
  <?php endforeach; ?></div>
  <?php else: ?><p class="empty">No courier owes you anything right now. 🎉</p><?php endif; ?>
</section>

<section class="card" aria-labelledby="h-other"><div class="card-head"><h2 id="h-other">Other expected payments</h2></div>
<div class="table-wrap"><table class="t cards"><thead><tr><th>Due</th><th>What</th><th>From</th><th class="num">Amount</th><th></th></tr></thead><tbody>
<?php foreach ($manual as $r): $od = $r['due_date'] && $r['due_date'] < today(); ?><tr>
  <td data-label="Due" class="nowrap <?= $od ? 'neg' : '' ?>"><?= e(fmt_d($r['due_date'])) ?><?= $od ? ' · overdue' : '' ?></td>
  <td class="card-title" data-label="What"><?= e($r['title']) ?><?= !empty($r['note']) ? '<br><small class="muted">' . e($r['note']) . '</small>' : '' ?></td>
  <td data-label="From"><?= e($r['counterparty'] ?? '') ?></td>
  <td class="num" data-label="Amount"><b><?= money($r['amount'], $r['currency']) ?></b></td>
  <td class="num">
    <form method="post" action="<?= e(url('receivables')) ?>" class="btn-group"><?= csrf_field() ?><input type="hidden" name="action" value="receive"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <select name="account_id" aria-label="Into account" style="width:auto"><?php foreach ($accs as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select>
      <input type="hidden" name="date" value="<?= e(today()) ?>"><button class="btn btn-sm btn-primary">Received</button></form>
    <form method="post" action="<?= e(url('receivables')) ?>" class="inline-form" data-confirm="Cancel this receivable?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-ghost">Cancel</button></form>
  </td>
</tr><?php endforeach; if (!$manual): ?><tr><td colspan="5" class="empty">No other payments expected.</td></tr><?php endif; ?>
</tbody></table></div>
<details class="section inner" data-remember="recv-add"><summary>Add an expected payment</summary>
<form method="post" action="<?= e(url('receivables')) ?>" style="margin-top:1rem"><?= csrf_field() ?><input type="hidden" name="action" value="add">
  <div class="form-grid">
    <div class="field span2"><label class="req">Title</label><input type="text" name="title" required maxlength="150" placeholder="e.g. Supplier refund, marketplace payout"></div>
    <div class="field"><label>From (counterparty)</label><input type="text" name="counterparty" maxlength="150"></div>
    <div class="field"><label class="req">Amount</label><input type="number" name="amount" step="0.01" min="0.01" required></div>
    <input type="hidden" name="currency" value="<?= e(ws_currency()) ?>">
    <div class="field"><label>Due date</label><input type="date" name="due_date"></div>
    <div class="field span2"><label>Note</label><input type="text" name="note" maxlength="255"></div>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Add</button></div>
</form>
</details>
</section>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Receivables']);
