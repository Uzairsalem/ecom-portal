<?php
require_perm('settlements.view');
$id = int_in('id');
$c = one('SELECT * FROM couriers WHERE id = ?', [$id]);
if ($c && (int)$c['country_id'] !== current_country_id()) { if (user_can_country((int)$c['country_id'])) current_country_id((int)$c['country_id']); else $c = null; }
if (!$c) render_error(404, 'Courier not found.');
if (is_post()) {
    require_perm('settlements.manage');
    $sel = array_map('intval', (array)($_POST['sel'] ?? []));
    $ov = [];
    foreach ($sel as $cid) $ov[$cid] = ['collected' => (float)($_POST['collected'][$cid] ?? 0), 'fee' => (float)($_POST['fee'][$cid] ?? 0)];
    try {
        $rcv = trim((string)($_POST['amount_received'] ?? ''));
        if ($rcv !== '' && !is_numeric($rcv)) throw new ValidationError(['Amount received must be a number.']);
        $bid = settlement_create($id, $sel, str_in('settled_date', today()), str_in('reference'), int_in('account_id') ?: null, str_in('note'), $ov, $rcv === '' ? null : (float)$rcv);
        flash('success', 'Settlement #' . $bid . ' recorded.');
        redirect('settlements/batch', ['id' => $bid]);
    } catch (ValidationError $e) { flash('error', implode(' ', $e->errors)); redirect('settlements/courier', ['id' => $id]); }
}
$pending = cod_pending_for($id);
$batches = all('SELECT b.*, a.name AS account_name FROM settlement_batches b LEFT JOIN accounts a ON a.id = b.account_id WHERE b.courier_id = ? ORDER BY b.settled_date DESC, b.id DESC LIMIT 50', [$id]);
$manage = can('settlements.manage');
$accounts = $manage ? array_filter(accounts_with_balances(), fn($a) => $a['type'] !== 'courier') : [];
ob_start(); ?>
<div class="page-head"><h1><?= e($c['name']) ?> – COD</h1><a class="btn" href="<?= e(url('settlements')) ?>">← All couriers</a></div>
<p class="muted">Deductions: <?= money($c['default_fee']) ?> delivery fee per order (unless changed on the order)<?= (float)$c['cod_fee_percent'] ? ' + ' . (float)$c['cod_fee_percent'] . '% COD commission' : '' ?><?= (float)$c['return_fee'] ? ' · ' . money($c['return_fee']) . ' per returned order' : '' ?>. The courier remits COD − deductions. Edit lines below if the courier's statement differs.</p>
<?php $pg = array_sum(array_column($pending, 'amount_collected')); $pf = array_sum(array_column($pending, 'courier_fee')); $pRet = array_sum(array_map(fn($p) => ($p['kind'] ?? '') === 'return' ? (float)$p['courier_fee'] : 0, $pending)); ?>
<form method="post" action="<?= e(url('settlements/courier', ['id' => $id])) ?>" data-settle><?= csrf_field() ?>
<div class="card"><div class="card-head"><h2>Pending (<?= count($pending) ?>)</h2><small class="muted">COD <?= money($pg) ?> − deductions <?= money($pf) ?><?= $pRet ? ' (incl. returns ' . money($pRet) . ')' : '' ?> = <b><?= money($pg - $pf) ?></b> owed</small></div>
  <div class="table-wrap"><table class="t cards"><thead><tr><?php if ($manage): ?><th class="sel"><input type="checkbox" data-check-all aria-label="Select all"></th><?php endif; ?><th>Order</th><th>Date</th><th>Customer</th><th>Tracking</th><th class="num">COD</th><th class="num">Deductions</th><th class="num">Net</th></tr></thead><tbody>
  <?php foreach ($pending as $p): $ret = ($p['kind'] ?? '') === 'return'; ?><tr data-line>
    <?php if ($manage): ?><td class="sel"><input type="checkbox" name="sel[]" value="<?= (int)$p['id'] ?>" class="settle-cb" aria-label="Select"></td><?php endif; ?>
    <td class="card-title" data-label="Order"><a href="<?= e(url('orders/view', ['id' => $p['order_id']])) ?>"><?= e($p['order_no']) ?></a> <?= $ret ? '<span class="tag">return</span>' : '' ?> <small class="muted"><?= e($p['currency']) ?></small></td>
    <td data-label="<?= $ret ? 'Returned' : 'Delivered' ?>"><?= e(fmt_d($p['delivered_date'])) ?></td><td data-label="Customer"><?= e($p['customer_name']) ?><br><small class="muted"><?= e($p['region']) ?></small></td><td data-label="Tracking"><small><?= e($p['tracking_no'] ?? '') ?></small></td>
    <td class="num" data-label="COD"><?php if ($manage): ?><input type="number" step="0.01" min="0" name="collected[<?= (int)$p['id'] ?>]" value="<?= e($p['amount_collected']) ?>" data-cod style="width:110px;text-align:right" aria-label="COD collected"><?php else: ?><?= money($p['amount_collected'], $p['currency']) ?><?php endif; ?></td>
    <td class="num" data-label="Deductions"><?php if ($manage): ?><input type="number" step="0.01" min="0" name="fee[<?= (int)$p['id'] ?>]" value="<?= e($p['courier_fee']) ?>" data-fee style="width:90px;text-align:right" aria-label="Deductions"><?php else: ?><?= money($p['courier_fee'], $p['currency']) ?><?php endif; ?><br><small class="muted"><?= $ret ? 'return fee' : 'delivery + COD %' ?></small></td>
    <td class="num" data-label="Net" data-net><?= money($p['amount_collected'] - $p['courier_fee'], $p['currency']) ?></td></tr>
  <?php endforeach; if (!$pending): ?><tr><td colspan="8" class="empty">Nothing pending for this courier.</td></tr><?php endif; ?>
  </tbody>
  <?php if ($pending): ?><tfoot><tr><td colspan="<?= $manage ? 5 : 4 ?>">Total pending</td><td class="num" data-label="COD"><?= money($pg) ?></td><td class="num" data-label="Deductions"><?= money($pf) ?></td><td class="num" data-label="Net"><?= money($pg - $pf) ?></td></tr></tfoot><?php endif; ?>
  </table></div>
</div>
<?php if ($manage && $pending): ?>
<div class="card"><h2>Record settlement for selected orders</h2>
  <div class="form-grid">
    <div class="field"><label class="req">Settlement date</label><input type="date" name="settled_date" value="<?= e(today()) ?>" required></div>
    <div class="field"><label>Reference (courier statement / transfer ref)</label><input type="text" name="reference" maxlength="100"></div>
    <div class="field"><label for="amount-received">Amount received (<?= e(ws_currency()) ?>)</label><input type="number" step="0.01" id="amount-received" name="amount_received" placeholder="optional – checked against net" data-received><div class="hint">What the courier actually transferred. Must equal the net of the selected lines.</div></div>
    <div class="field"><label>Paid into account</label><select name="account_id"><option value="">— not yet received —</option><?php foreach ($accounts as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['name']) ?> (<?= e($a['currency']) ?>)</option><?php endforeach; ?></select></div>
    <div class="field span2"><label>Note</label><input type="text" name="note" maxlength="255"></div>
  </div>
  <div class="recon" data-recon aria-live="polite"><span>Selected: <b data-sel-n>0</b> line(s)</span><span>COD <b data-sel-cod>0.00</b></span><span>− deductions <b data-sel-fee>0.00</b></span><span>= net <b data-sel-net>0.00</b></span><span data-recon-msg></span></div>
  <div class="form-actions"><button class="btn btn-primary" data-confirm="Record this settlement for the selected orders?">Record settlement</button></div>
</div>
<?php endif; ?>
</form>
<div class="card"><h2>Settlement batches</h2><div class="table-wrap"><table class="t cards"><thead><tr><th>#</th><th>Date</th><th>Reference</th><th class="num">Orders</th><th class="num">Gross</th><th class="num">Fees</th><th class="num">Net</th><th>Into</th></tr></thead><tbody>
<?php foreach ($batches as $b): ?><tr><td class="card-title" data-label="#"><a href="<?= e(url('settlements/batch', ['id' => $b['id']])) ?>">#<?= (int)$b['id'] ?></a></td><td data-label="Date"><?= e(fmt_d($b['settled_date'])) ?></td><td data-label="Ref"><?= e($b['reference'] ?? '—') ?></td><td class="num" data-label="Orders"><?= (int)$b['order_count'] ?></td><td class="num" data-label="Gross"><?= money($b['gross'], $b['currency']) ?></td><td class="num" data-label="Fees"><?= money($b['fees'], $b['currency']) ?></td><td class="num" data-label="Net"><b><?= money($b['net'], $b['currency']) ?></b></td><td data-label="Into"><?= e($b['account_name'] ?? '—') ?></td></tr><?php endforeach; ?>
<?php if (!$batches): ?><tr><td colspan="8" class="empty">No batches yet.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => $c['name'] . ' COD']);
