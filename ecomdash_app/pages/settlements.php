<?php
require_perm('settlements.view');
$cur = ws_currency();
$sum = courier_summary($cur);
$batches = all('SELECT b.*, c.name AS courier_name, a.name AS account_name FROM settlement_batches b JOIN couriers c ON c.id = b.courier_id LEFT JOIN accounts a ON a.id = b.account_id WHERE c.country_id = ? ORDER BY b.settled_date DESC, b.id DESC LIMIT 100', [current_country_id()]);
ob_start(); ?>
<div class="page-head"><h1>Courier COD settlement</h1></div>
<p class="muted fine" style="margin:-.75rem 0 1.25rem">Couriers keep their delivery fee, COD commission and return fees from the cash they collect and remit the rest. Record each remittance here; the net goes into the account you choose.</p>
<div class="card"><div class="card-head"><h2>What each courier owes</h2><small class="muted">amounts in <?= e($cur) ?></small></div>
  <div class="table-wrap"><table class="t cards"><thead><tr><th>Courier</th><th class="num">Pending orders</th><th class="num">COD</th><th class="num">Deductions</th><th class="num">Net owed</th><th>Oldest</th><th class="num">Settled to date</th><th></th></tr></thead><tbody>
  <?php $t = ['n' => 0, 'g' => 0, 'f' => 0, 'net' => 0]; foreach ($sum as $c): $t['n'] += $c['pending_count']; $t['g'] += $c['pending_gross']; $t['f'] += $c['pending_fees']; $t['net'] += $c['pending_net']; ?>
    <tr class="<?= $c['active'] ? '' : 'muted-row' ?>"><td class="card-title" data-label="Courier"><a href="<?= e(url('settlements/courier', ['id' => $c['id']])) ?>"><b><?= e($c['name']) ?></b></a></td>
      <td class="num" data-label="Pending"><?= $c['pending_count'] ?></td><td class="num" data-label="COD"><?= money($c['pending_gross'], $cur ?: null) ?></td><td class="num" data-label="Deductions"><?= money($c['pending_fees'], $cur ?: null) ?></td>
      <td class="num" data-label="Net owed"><b><?= money($c['pending_net'], $cur ?: null) ?></b></td>
      <td data-label="Oldest"><?php if ($c['oldest_pending']): $age = (int)((time() - strtotime($c['oldest_pending'])) / 86400); ?><span class="<?= $age > (int)setting('cod_due_days', 7) ? 'neg' : '' ?>"><?= e(fmt_d($c['oldest_pending'])) ?> (<?= $age ?>d)</span><?php else: ?>—<?php endif; ?></td>
      <td class="num" data-label="Settled"><?= money($c['settled_gross'], $cur ?: null) ?></td>
      <td class="num"><a class="btn btn-sm <?= $c['pending_count'] ? 'btn-primary' : '' ?>" href="<?= e(url('settlements/courier', ['id' => $c['id']])) ?>"><?= $c['pending_count'] && can('settlements.manage') ? 'Settle' : 'Open' ?></a></td></tr>
  <?php endforeach; ?>
  </tbody><tfoot><tr><td>Total</td><td class="num" data-label="Orders"><?= $t['n'] ?></td><td class="num" data-label="Collected"><?= money($t['g'], $cur ?: null) ?></td><td class="num" data-label="Fees"><?= money($t['f'], $cur ?: null) ?></td><td class="num" data-label="Net"><?= money($t['net'], $cur ?: null) ?></td><td colspan="3"></td></tr></tfoot></table></div>
</div>
<div class="card"><h2>Settlement batches</h2>
  <div class="table-wrap"><table class="t cards"><thead><tr><th>#</th><th>Date</th><th>Courier</th><th>Reference</th><th class="num">Orders</th><th class="num">Gross</th><th class="num">Fees</th><th class="num">Net</th><th>Paid into</th></tr></thead><tbody>
  <?php foreach ($batches as $b): ?><tr><td class="card-title" data-label="#"><a href="<?= e(url('settlements/batch', ['id' => $b['id']])) ?>">#<?= (int)$b['id'] ?></a> <?= $b['is_demo'] ? '<span class="tag tag-demo">demo</span>' : '' ?></td><td data-label="Date"><?= e(fmt_d($b['settled_date'])) ?></td><td data-label="Courier"><?= e($b['courier_name']) ?></td><td data-label="Ref"><?= e($b['reference'] ?? '—') ?></td>
    <td class="num" data-label="Orders"><?= (int)$b['order_count'] ?></td><td class="num" data-label="Gross"><?= money($b['gross'], $b['currency']) ?></td><td class="num" data-label="Fees"><?= money($b['fees'], $b['currency']) ?></td><td class="num" data-label="Net"><b><?= money($b['net'], $b['currency']) ?></b></td><td data-label="Into"><?= e($b['account_name'] ?? '—') ?></td></tr>
  <?php endforeach; if (!$batches): ?><tr><td colspan="9" class="empty">No settlements recorded yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Courier COD']);
