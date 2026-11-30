<?php
require_perm('settlements.view');
$id = int_in('id');
$b = one('SELECT b.*, c.country_id, c.name AS courier_name, a.name AS account_name, u.name AS user_name FROM settlement_batches b JOIN couriers c ON c.id = b.courier_id LEFT JOIN accounts a ON a.id = b.account_id LEFT JOIN users u ON u.id = b.user_id WHERE b.id = ?', [$id]);
if (!$b || !user_can_country((int)$b['country_id'])) render_error(404, 'Settlement not found.');
if ((int)$b['country_id'] !== current_country_id()) current_country_id((int)$b['country_id']);
if (is_post() && str_in('action') === 'delete') {
    require_perm('settlements.manage');
    settlement_delete($id);
    flash('success', 'Settlement #' . $id . ' reversed; its orders are pending again.');
    redirect('settlements/courier', ['id' => $b['courier_id']]);
}
if (str_in('export')) {
    $rows = [['Order', 'Type', 'Date', 'Customer', 'Tracking', 'COD', 'Deductions', 'Net', 'Currency']];
    foreach (all('SELECT cc.*, o.order_no, o.customer_name, o.tracking_no, o.currency FROM cod_collections cc JOIN orders o ON o.id = cc.order_id WHERE cc.batch_id = ? ORDER BY cc.delivered_date', [$id]) as $r)
        $rows[] = [$r['order_no'], ($r['kind'] ?? 'delivery'), $r['delivered_date'], $r['customer_name'], $r['tracking_no'], $r['amount_collected'], $r['courier_fee'], r2($r['amount_collected'] - $r['courier_fee']), $r['currency']];
    send_table($rows, 'settlement-' . $id, str_in('export') === 'xlsx' ? 'xlsx' : 'csv');
}
$rows = all('SELECT cc.*, o.order_no, o.customer_name, o.tracking_no, o.currency FROM cod_collections cc JOIN orders o ON o.id = cc.order_id WHERE cc.batch_id = ? ORDER BY cc.delivered_date', [$id]);
ob_start(); ?>
<div class="page-head"><h1>Settlement #<?= (int)$b['id'] ?> · <?= e($b['courier_name']) ?></h1>
  <div class="btn-group"><a class="btn" data-no-pjax href="<?= e(url('settlements/batch', ['id' => $id, 'export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a><a class="btn" data-no-pjax href="<?= e(url('settlements/batch', ['id' => $id, 'export' => 'xlsx'])) ?>"><?= icon('download') ?>Excel</a>
  <?php if (can('settlements.manage')): ?><form method="post" action="<?= e(url('settlements/batch', ['id' => $id])) ?>" class="inline-form" data-confirm="Reverse this settlement? Orders go back to pending and ledger entries are removed."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-danger">Reverse</button></form><?php endif; ?></div></div>
<div class="kpis">
  <div class="kpi"><div class="k-label">Date</div><div class="k-val" style="font-size:1.05rem"><?= e(fmt_d($b['settled_date'])) ?></div><div class="k-sub"><?= e($b['reference'] ?? 'no reference') ?></div></div>
  <div class="kpi"><div class="k-label">Orders</div><div class="k-val"><?= (int)$b['order_count'] ?></div></div>
  <div class="kpi"><div class="k-label">COD collected</div><div class="k-val"><?= money($b['gross'], $b['currency']) ?></div></div>
  <div class="kpi"><div class="k-label">Deductions</div><div class="k-val"><?= money($b['fees'], $b['currency']) ?></div><?php $rf = (float)val("SELECT COALESCE(SUM(courier_fee),0) FROM cod_collections WHERE batch_id = ? AND kind = 'return'", [$id]); ?><div class="k-sub">delivery + COD % <?= money($b['fees'] - $rf, $b['currency']) ?><?= $rf ? ' · returns ' . money($rf, $b['currency']) : '' ?></div></div>
  <div class="kpi"><div class="k-label">Net received</div><div class="k-val pos"><?= money($b['net'], $b['currency']) ?></div><div class="k-sub">into <?= e($b['account_name'] ?? '—') ?></div></div>
</div>
<div class="card"><div class="table-wrap"><table class="t cards"><thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>Tracking</th><th class="num">COD</th><th class="num">Deductions</th><th class="num">Net</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td class="card-title" data-label="Order"><a href="<?= e(url('orders/view', ['id' => $r['order_id']])) ?>"><?= e($r['order_no']) ?></a><?= ($r['kind'] ?? '') === 'return' ? ' <span class="tag">return</span>' : '' ?></td><td data-label="Date"><?= e(fmt_d($r['delivered_date'])) ?></td><td data-label="Customer"><?= e($r['customer_name']) ?></td><td data-label="Tracking"><small><?= e($r['tracking_no'] ?? '') ?></small></td>
  <td class="num" data-label="Collected"><?= money($r['amount_collected'], $r['currency']) ?></td><td class="num" data-label="Fee"><?= money($r['courier_fee'], $r['currency']) ?></td><td class="num" data-label="Net"><?= money($r['amount_collected'] - $r['courier_fee'], $r['currency']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<p class="muted" style="font-size:.8rem">Recorded by <?= e($b['user_name'] ?? '—') ?> on <?= e(fmt_dt($b['created_at'])) ?><?= $b['note'] ? ' · ' . e($b['note']) : '' ?></p></div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Settlement #' . $id]);
