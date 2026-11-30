<?php
require_perm('orders.view');
$id = int_in('id');
$o = order_get($id);
if (!$o || !order_can_access($o)) render_error(404, 'Order not found.');
if ((int)$o['country_id'] !== current_country_id()) current_country_id((int)$o['country_id']); // opening a link from another workspace switches to it
if (is_post()) {
    $a = str_in('action');
    try {
        if ($a === 'status') { require_perm('orders.status'); order_change_status($id, int_in('status_id'), str_in('note')); flash('success', 'Status updated.'); }
        elseif ($a === 'call') {
            require_perm('orders.calls');
            order_add_call($id, str_in('outcome'), str_in('note'));
            $ns = int_in('then_status');
            if ($ns) order_change_status($id, $ns, 'After call: ' . (call_outcomes()[str_in('outcome')] ?? ''));
            flash('success', 'Call attempt logged.');
        }
        elseif ($a === 'tracking') {
            require_perm('orders.edit');
            $newCourier = int_in('courier_id') ?: null;
            if ($newCourier && !isset(ws_lookup('couriers', false)[$newCourier])) throw new ValidationError(['Invalid courier for this country.']);
            if ((int)$newCourier !== (int)$o['courier_id'] && one("SELECT id FROM cod_collections WHERE order_id = ? AND status = 'settled'", [$id])) throw new ValidationError(['This order is already in a courier settlement, so its courier cannot be changed. Reverse the settlement first.']);
            $fee = trim((string)($_POST['courier_fee'] ?? ''));
            if ($fee !== '' && (!is_numeric($fee) || (float)$fee < 0)) throw new ValidationError(['Courier fee must be a positive number.']);
            $std = $newCourier ? (float)(ws_lookup('couriers', false)[$newCourier]['default_fee'] ?? 0) : 0;
            $fee = (!$newCourier || $fee === '' || abs((float)$fee - $std) < 0.005) ? null : r2((float)$fee);
            if (!array_key_exists('courier_fee', $_POST)) $fee = (int)$newCourier === (int)$o['courier_id'] ? $o['courier_fee'] : null;
            tx(function () use ($id, $newCourier, $fee) {
                update('orders', ['courier_id' => $newCourier, 'courier_fee' => $fee, 'tracking_no' => str_in('tracking_no') ?: null, 'updated_at' => now()], 'id = ?', [$id]);
                cod_sync($id);
            });
            log_activity('order.update', 'order', $id, ['courier/tracking' => [$o['tracking_no'], str_in('tracking_no')]]);
            flash('success', 'Courier details saved.');
        }
        elseif ($a === 'blacklist') {
            require_perm('blacklist.manage');
            if (one('SELECT id FROM blacklist WHERE phone = ?', [$o['phone']])) { q('DELETE FROM blacklist WHERE phone = ?', [$o['phone']]); log_activity('blacklist.remove', 'order', $id, ['phone' => $o['phone']]); flash('success', 'Removed from blacklist.'); }
            else { insert('blacklist', ['phone' => $o['phone'], 'reason' => str_in('reason') ?: 'Flagged from order ' . $o['order_no'], 'user_id' => current_user()['id'], 'created_at' => now()]); log_activity('blacklist.add', 'order', $id, ['phone' => $o['phone']]); flash('success', 'Phone blacklisted.'); }
        }
        elseif ($a === 'delete') { require_perm('orders.delete'); order_delete($id); flash('success', 'Order deleted.'); redirect('orders'); }
    } catch (ValidationError $e) { flash('error', implode(' ', $e->errors)); }
    redirect('orders/view', ['id' => $id]);
}
$hist = all('SELECT h.*, u.name AS user_name, fs.name AS from_name, ts.name AS to_name, ts.color AS to_color FROM order_status_history h
    LEFT JOIN users u ON u.id = h.user_id LEFT JOIN statuses fs ON fs.id = h.from_status_id LEFT JOIN statuses ts ON ts.id = h.to_status_id WHERE h.order_id = ? ORDER BY h.created_at, h.id', [$id]);
$calls = all('SELECT c.*, u.name AS user_name FROM call_attempts c LEFT JOIN users u ON u.id = c.user_id WHERE c.order_id = ? ORDER BY c.attempt_no', [$id]);
$pc = phone_check($o['phone'], $id, (int)$o['country_id']);
$cod = one('SELECT cc.*, b.reference, b.settled_date, cr.name AS owed_by FROM cod_collections cc LEFT JOIN settlement_batches b ON b.id = cc.batch_id LEFT JOIN couriers cr ON cr.id = cc.courier_id WHERE cc.order_id = ?', [$id]);
$isCod = in_array($o['payment_type'], cod_payment_codes(), true);
$store = lookup('stores', false)[(int)$o['store_id']] ?? null;
$country = country((int)$o['country_id']);
$courier = $o['courier_id'] ? (lookup('couriers', false)[(int)$o['courier_id']] ?? null) : null;
$agent = $o['agent_id'] ? one('SELECT name FROM users WHERE id = ?', [$o['agent_id']]) : null;
$src = $o['source_id'] ? (lookup('sources', false)[(int)$o['source_id']]['name'] ?? '') : '';
$trackUrl = ($courier && $courier['tracking_url'] && $o['tracking_no']) ? str_replace('{tracking}', rawurlencode($o['tracking_no']), $courier['tracking_url']) : null;
$wa = 'https://wa.me/' . ltrim($o['phone'], '+');
require_once APP_DIR . '/views/_status_track.php';
ob_start(); ?>
<div class="page-head">
  <h1><?= e($o['order_no']) ?> <?= badge($o['status_name'], $o['status_color']) ?> <?= $o['is_demo'] ? '<span class="tag tag-demo">demo</span>' : '' ?></h1>
  <div class="btn-group">
    <a class="btn" href="<?= e(url('orders/print', ['id' => $id])) ?>" target="_blank"><?= icon('print') ?>Invoice</a>
    <a class="btn" href="<?= e(url('orders/print', ['id' => $id, 'type' => 'slip'])) ?>" target="_blank"><?= icon('print') ?>Slip</a>
    <?php if (can('orders.edit')): ?><a class="btn btn-primary" href="<?= e(url('orders/edit', ['id' => $id])) ?>"><?= icon('edit') ?>Edit</a><?php endif; ?>
  </div>
</div>
<?php if ($pc['blacklisted']): ?><div class="alert alert-error">⛔ This phone is <b>blacklisted</b><?= $pc['reason'] ? ': ' . e($pc['reason']) : '' ?></div><?php endif; ?>
<?php if ($pc['count']): ?><div class="alert alert-warn">⚠ <?= $pc['count'] ?> other order(s) from this phone – <?= $pc['delivered'] ?> delivered, <?= $pc['returns'] ?> returned, <?= $pc['cancelled'] ?> cancelled/discarded.
  <?php foreach (array_slice($pc['orders'], 0, 6) as $po): ?> <a href="<?= e(url('orders/view', ['id' => $po['id']])) ?>"><?= e($po['order_no']) ?></a> (<?= e($po['status']) ?>)<?php endforeach; ?></div><?php endif; ?>
<?= status_track($o) ?>

<div class="grid g-2-1">
  <div>
    <div class="card"><h2>Customer &amp; delivery</h2>
      <dl class="dl">
        <dt>Name</dt><dd><b><?= e($o['customer_name']) ?></b></dd>
        <dt>Phone</dt><dd><a href="tel:<?= e($o['phone']) ?>"><?= e($o['phone']) ?></a> · <a href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp</a><?= $o['alt_phone'] ? ' · alt <a href="tel:' . e($o['alt_phone']) . '">' . e($o['alt_phone']) . '</a>' : '' ?></dd>
        <dt><?= e($country['region_label'] ?? 'Region') ?></dt><dd><?= e($o['region']) ?><?= $o['area'] ? ' – ' . e($o['area']) : '' ?><?= count(countries()) > 1 ? ' · ' . e($country['name'] ?? '') : '' ?></dd>
        <?php if ($o['postal_code']): ?><dt><?= e($country['postal_label'] ?? 'Postal code') ?></dt><dd><?= e($o['postal_code']) ?></dd><?php endif; ?>
        <dt>Address</dt><dd><?= nl2br(e($o['address'] ?? '—')) ?></dd>
        <?php if ($o['landmark']): ?><dt>Landmark</dt><dd><?= e($o['landmark']) ?></dd><?php endif; ?>
        <?php if ($o['notes']): ?><dt>Notes</dt><dd><?= nl2br(e($o['notes'])) ?></dd><?php endif; ?>
      </dl>
    </div>
    <div class="card"><h2>Items</h2>
      <div class="table-wrap"><table class="t cards"><thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Amount</th></tr></thead><tbody>
      <?php foreach ($o['items'] as $it): ?><tr><td class="card-title" data-label="Item"><?= e($it['name']) ?> <small class="muted"><?= e($it['sku']) ?></small></td><td class="num" data-label="Qty"><?= (int)$it['qty'] ?></td><td class="num" data-label="Price"><?= money($it['unit_price'], $o['currency']) ?></td><td class="num" data-label="Amount"><?= money($it['line_total'], $o['currency']) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <div class="totals" style="margin-top:.6rem">
        <span class="muted">Subtotal</span><span><?= money($o['subtotal'], $o['currency']) ?></span>
        <?php if ($o['discount'] > 0): ?><span class="muted">Discount</span><span>-<?= money($o['discount'], $o['currency']) ?></span><?php endif; ?>
        <span class="muted">Delivery</span><span><?= money($o['delivery_charge'], $o['currency']) ?></span>
        <?php if ($o['vat_amount'] > 0): ?><span class="muted"><?= e($country['tax_name'] ?? 'Tax') ?> <?= (float)$o['tax_rate'] ?>%</span><span><?= money($o['vat_amount'], $o['currency']) ?></span><?php endif; ?>
        <span class="grand">Total</span><span class="grand"><?= money($o['total'], $o['currency']) ?></span>
      </div>
      <?php if (can('finance.totals')): $cogs = array_sum(array_map(fn($i) => $i['qty'] * $i['unit_cost'], $o['items'])); ?>
        <p class="muted" style="font-size:.8rem;margin:.6rem 0 0">Cost of goods <?= money($cogs) ?><?= $o['currency'] !== base_currency() ? ' · FX ' . e(rtrim(rtrim(number_format((float)$o['fx_rate'], 6), '0'), '.')) . ' ' . e(base_currency()) . '/' . e($o['currency']) : '' ?></p>
      <?php endif; ?>
    </div>
    <div class="card"><div class="card-head"><h2>Call attempts (<?= count($calls) ?>)</h2></div>
      <?php if ($calls): ?><div class="table-wrap"><table class="t cards"><thead><tr><th>#</th><th>Outcome</th><th>Note</th><th>By</th><th>When</th></tr></thead><tbody>
      <?php foreach ($calls as $c): ?><tr><td data-label="#"><?= (int)$c['attempt_no'] ?></td><td data-label="Outcome"><?= e(call_outcomes()[$c['outcome']] ?? $c['outcome']) ?></td><td data-label="Note"><?= e($c['note'] ?? '') ?></td><td data-label="By"><?= e($c['user_name'] ?? '') ?></td><td data-label="When" class="nowrap"><small><?= e(fmt_dt($c['created_at'])) ?></small></td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
      <?php if (can('orders.calls')): ?>
      <form method="post" action="<?= e(url('orders/view', ['id' => $id])) ?>" style="margin-top:.6rem"><?= csrf_field() ?><input type="hidden" name="action" value="call">
        <div class="form-grid">
          <div class="field"><label>Outcome (attempt #<?= count($calls) + 1 ?>)</label><select name="outcome"><?php foreach (call_outcomes() as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
          <div class="field"><label>Then set status</label><select name="then_status"><option value="">(keep <?= e($o['status_name']) ?>)</option><?php foreach (statuses(true) as $s): if ((int)$s['id'] === (int)$o['status_id']) continue; ?><option value="<?= $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
          <div class="field span2"><label>Note</label><input type="text" name="note" maxlength="500" placeholder="e.g. asked to call after 6pm"></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary"><?= icon('phone') ?>Log call</button></div>
      </form>
      <?php endif; ?>
    </div>
  </div>
  <div>
    <?php if (can('orders.status')): ?>
    <form class="card" method="post" action="<?= e(url('orders/view', ['id' => $id])) ?>"><h2>Update status</h2><?= csrf_field() ?><input type="hidden" name="action" value="status">
      <div class="field"><select name="status_id" aria-label="New status"><?php foreach (statuses(true) as $s): ?><option value="<?= $s['id'] ?>" <?= (int)$s['id'] === (int)$o['status_id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field" style="margin-top:.5rem"><input type="text" name="note" placeholder="Note (optional)" maxlength="255" aria-label="Note"></div>
      <div class="form-actions"><button class="btn btn-primary">Save status</button></div>
    </form>
    <?php endif; ?>
    <div class="card"><h2>Details</h2>
      <dl class="dl">
        <dt>Created</dt><dd><?= e(fmt_dt($o['created_at'])) ?></dd>
        <?php if (count(allowed_stores(false)) > 1 || $store): ?><dt>Store</dt><dd><?= e($store['name'] ?? '—') ?></dd><?php endif; ?>
        <dt>Payment</dt><dd><?= e(payment_types(false)[$o['payment_type']] ?? $o['payment_type']) ?></dd>
        <dt>Source</dt><dd><?= e($src ?: '—') ?><?= $o['campaign'] ? '<br><small class="muted">' . e($o['campaign']) . '</small>' : '' ?></dd>
        <dt>Agent</dt><dd><?= e($agent['name'] ?? '—') ?></dd>
        <dt>Stock</dt><dd><?= $o['stock_deducted'] ? 'Deducted from warehouse' : 'Not deducted' ?></dd>
        <?php foreach (['confirmed_at' => 'Confirmed', 'shipped_at' => 'Shipped', 'delivered_at' => 'Delivered', 'rto_at' => 'Returning / RTO', 'returned_at' => 'RTO Received', 'cancelled_at' => 'Cancelled'] as $k => $v) if ($o[$k]): ?><dt><?= $v ?></dt><dd><?= e(fmt_dt($o[$k])) ?></dd><?php endif; ?>
      </dl>
    </div>
    <form class="card" method="post" action="<?= e(url('orders/view', ['id' => $id])) ?>"><h2>Courier</h2><?= csrf_field() ?><input type="hidden" name="action" value="tracking">
      <div class="field"><select name="courier_id" id="f-courier" aria-label="Courier" <?= can('orders.edit') ? '' : 'disabled' ?>><option value="" data-fee="">—</option><?php foreach (ws_lookup('couriers', false) as $c): if (!$c['active'] && (int)$c['id'] !== (int)$o['courier_id']) continue; ?><option value="<?= $c['id'] ?>" data-fee="<?= e(number_format((float)$c['default_fee'], 2, '.', '')) ?>" <?= (int)$o['courier_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field" style="margin-top:.5rem"><input type="text" name="tracking_no" value="<?= e($o['tracking_no'] ?? '') ?>" placeholder="Tracking number" aria-label="Tracking number" <?= can('orders.edit') ? '' : 'disabled' ?>></div>
      <?php $stdFee = (float)($courier['default_fee'] ?? 0); $ordFee = $o['courier_fee'] !== null ? (float)$o['courier_fee'] : ($o['courier_id'] ? $stdFee : null); ?>
      <div class="field" style="margin-top:.5rem"><label for="f-courier-fee" class="fine">Delivery fee<?= $o['courier_fee'] !== null ? ' <small class="muted">(changed for this order; standard ' . money($stdFee, $o['currency']) . ')</small>' : '' ?></label><input type="number" step="0.01" min="0" name="courier_fee" id="f-courier-fee" value="<?= $ordFee === null ? '' : e(number_format($ordFee, 2, '.', '')) ?>" placeholder="standard fee" <?= can('orders.edit') ? '' : 'disabled' ?>></div>
      <?php if ($trackUrl): ?><p style="margin:.5rem 0 0"><a href="<?= e($trackUrl) ?>" target="_blank" rel="noopener">Track shipment ↗</a></p><?php endif; ?>
      <?php if (can('orders.edit')): ?><div class="form-actions"><button class="btn">Save</button></div><?php endif; ?>
      <?php if (can('settlements.view')): ?>
        <hr><h3>Courier receivable</h3>
        <?php if ($cod): $due = date('Y-m-d', strtotime($cod['delivered_date'] . ' +' . (int)setting('cod_due_days', 7) . ' days')); ?>
          <dl class="dl" data-cod-status="<?= e($cod['status']) ?>">
            <dt>Owed by</dt><dd><a href="<?= e(url('settlements/courier', ['id' => $cod['courier_id']])) ?>"><b><?= e($cod['owed_by'] ?? '—') ?></b></a></dd>
            <dt>COD amount</dt><dd><?= money($cod['amount_collected'], $o['currency']) ?></dd>
            <dt><?= ($cod['kind'] ?? '') === 'return' ? 'Return fee' : 'Courier deductions' ?></dt><dd><?= money($cod['courier_fee'], $o['currency']) ?><?= ($cod['kind'] ?? '') === 'return' ? '' : ' <small class="muted">delivery fee' . ((float)($courier['cod_fee_percent'] ?? 0) ? ' + ' . (float)$courier['cod_fee_percent'] . '% COD' : '') . '</small>' ?></dd>
            <dt><?= $cod['amount_collected'] - $cod['courier_fee'] < 0 ? 'Deducted from your COD' : 'Net to you' ?></dt><dd><b><?= money($cod['amount_collected'] - $cod['courier_fee'], $o['currency']) ?></b></dd>
            <dt>Status</dt><dd><?= $cod['status'] === 'settled'
                ? badge('Settled', '#22c55e') . ' <a href="' . e(url('settlements/batch', ['id' => $cod['batch_id']])) . '">#' . (int)$cod['batch_id'] . '</a> · ' . e(fmt_d($cod['settled_date'])) . ($cod['reference'] ? ' · ' . e($cod['reference']) : '')
                : badge('Not settled yet', '#f59e0b') . ' <small class="muted">due ' . e(fmt_d($due)) . '</small>' ?></dd>
          </dl>
          <?php if ($cod['status'] === 'settled' && $o['stage'] !== 'delivered'): ?><p class="alert alert-warn alert-slim" style="margin:.6rem 0 0">This order is no longer Delivered but its COD was already settled with the courier. If the courier deducted it, reverse settlement #<?= (int)$cod['batch_id'] ?> and record it again.</p><?php endif; ?>
        <?php elseif ($o['stage'] === 'delivered' && !$o['courier_id']): ?><p class="muted">Delivered without a courier – assign one above and its COD will be owed by that courier.</p>
        <?php elseif ($o['stage'] === 'delivered' && !$isCod): ?><p class="muted">Prepaid (<?= e(payment_types(false)[$o['payment_type']] ?? $o['payment_type']) ?>) with no courier fee – nothing to collect from the courier.</p>
        <?php else: ?><p class="muted"><?= $isCod ? 'When this order is marked Delivered, ' . money($o['total'], $o['currency']) . ' will be owed by ' . e($courier['name'] ?? 'its courier') . '.' : 'Prepaid order – no COD to collect.' ?></p><?php endif; ?>
      <?php endif; ?>
    </form>
    <div class="card"><h2>Status history</h2>
      <ul class="timeline"><?php foreach ($hist as $h): ?>
        <li><?= badge($h['to_name'], $h['to_color']) ?> <?= $h['from_name'] ? '<small class="muted">from ' . e($h['from_name']) . '</small>' : '' ?><br>
          <small class="muted"><?= e($h['user_name'] ?? 'System') ?> · <?= e(fmt_dt($h['created_at'])) ?></small><?= $h['note'] ? '<br><small>' . e($h['note']) . '</small>' : '' ?></li>
      <?php endforeach; ?></ul>
    </div>
    <?php if (can('blacklist.manage') || can('orders.delete')): ?>
    <div class="card"><h2>Danger zone</h2><div class="btn-group">
      <?php if (can('blacklist.manage')): ?><form method="post" action="<?= e(url('orders/view', ['id' => $id])) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="blacklist"><button class="btn btn-sm btn-danger"><?= icon('ban') ?><?= $pc['blacklisted'] ? 'Remove from blacklist' : 'Blacklist phone' ?></button></form><?php endif; ?>
      <?php if (can('orders.delete')): ?><form method="post" action="<?= e(url('orders/view', ['id' => $id])) ?>" class="inline-form" data-confirm="Delete this order permanently? Stock will be restored."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-danger">Delete order</button></form><?php endif; ?>
    </div></div>
    <?php endif; ?>
  </div>
</div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Order ' . $o['order_no']]);
