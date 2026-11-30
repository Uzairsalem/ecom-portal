<?php
$id = int_in('id');
require_perm($id ? 'orders.edit' : 'orders.create');
$order = $id ? order_get($id) : null;
if ($id && (!$order || !order_can_access($order))) render_error(404, 'Order not found.');
if ($order && (int)$order['country_id'] !== current_country_id()) current_country_id((int)$order['country_id']);
$errors = [];
$stores = allowed_stores();
if (!$stores) render_error(403, 'No store available. Ask an admin to create a store or give you access.');
$in = $order ?? [];
if (is_post()) {
    $d = $_POST;
    $d['items'] = array_values(array_filter((array)($_POST['items'] ?? []), fn($i) => !empty($i['product_id'])));
    if (!can('orders.assign')) unset($d['agent_id']);
    try {
        if ($order) { order_update($id, $d); flash('success', 'Order updated.'); redirect('orders/view', ['id' => $id]); }
        $nid = order_create($d);
        flash('success', 'Order ' . val('SELECT order_no FROM orders WHERE id = ?', [$nid]) . ' created.');
        redirect(isset($_POST['save_new']) ? 'orders/new' : 'orders/view', isset($_POST['save_new']) ? ['store_id' => $d['store_id'] ?? null] : ['id' => $nid]);
    } catch (ValidationError $e) {
        $errors = $e->errors;
        $in = array_merge($in, $d);
        $in['items'] = $d['items'];
    }
}
$storeId = (int)($in['store_id'] ?? int_in('store_id') ?: (selected_store() ?: array_key_first($stores)));
$store = (allowed_stores(false)[$storeId] ?? null) ?: reset($stores);
$storeId = (int)$store['id'];
$countryId = current_country_id();
$country = country($countryId);
$regions = regions_for($countryId);
$regionId = (int)($in['region_id'] ?? 0);
$areas = $regionId ? array_column(all('SELECT name FROM areas WHERE region_id = ? AND active = 1 ORDER BY sort_order, name', [$regionId]), 'name') : [];
$products = products_for_store($storeId);
if ($order) foreach ($order['items'] as $it) if ($it['product_id'] && !in_array($it['product_id'], array_column($products, 'id'))) { $pp = one('SELECT * FROM products WHERE id = ?', [$it['product_id']]); if ($pp) $products[] = $pp; }
$items = $in['items'] ?? [];
if (!$items) $items = [['product_id' => '', 'qty' => 1, 'unit_price' => '']];
$currency = $order['currency'] ?? ($store['currency_code'] ?? base_currency());
$pjson = json_encode(array_map(fn($p) => ['id' => (int)$p['id'], 'price' => (float)$p['sale_price'], 'stock' => (int)$p['stock'], 'sku' => $p['sku']], $products));
$st = statuses(true);
$itemRow = function ($i, $it) use ($products) {
    ob_start(); ?>
    <tr>
      <td data-label="Product" style="min-width:200px"><select class="item-product" name="items[<?= $i ?>][product_id]" aria-label="Product"><option value="">— product —</option>
        <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>" <?= (string)($it['product_id'] ?? '') === (string)$p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?> (<?= e($p['sku']) ?>)</option><?php endforeach; ?></select>
        <small class="faint stock-note"></small></td>
      <td data-label="Qty"><input class="qty" type="number" min="1" step="1" name="items[<?= $i ?>][qty]" value="<?= e($it['qty'] ?? 1) ?>" aria-label="Quantity"></td>
      <td data-label="Unit price"><input class="price" type="number" min="0" step="0.01" name="items[<?= $i ?>][unit_price]" value="<?= e($it['unit_price'] ?? '') ?>" aria-label="Unit price"></td>
      <td class="num line-total" data-label="Line">0.00</td>
      <td><button class="btn btn-ghost btn-sm" data-action="remove-item" aria-label="Remove line"><?= icon('x') ?></button></td>
    </tr>
    <?php return ob_get_clean();
};
ob_start(); ?>
<div class="page-head"><h1><?= $order ? 'Edit order ' . e($order['order_no']) : 'New order' ?></h1><?php if ($order): ?><a class="btn" href="<?= e(url('orders/view', ['id' => $id])) ?>">Cancel</a><?php endif; ?></div>
<?= $order ? '' : site_adding_to() ?>
<?php if ($errors): ?><div class="alert alert-error"><b>Please fix:</b><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<script type="application/json" id="products-json"><?= $pjson ?></script>
<template id="item-row-tpl"><?= $itemRow('__i__', []) ?></template>
<form method="post" id="order-form" action="<?= e(url($order ? 'orders/edit' : 'orders/new', $order ? ['id' => $id] : [])) ?>"
  data-tax-rate="<?= e((float)($country['tax_rate'] ?? 0)) ?>" data-tax-enabled="<?= !empty($country['tax_enabled']) ? '1' : '0' ?>" data-tax-inclusive="<?= !empty($country['tax_inclusive']) ? '1' : '0' ?>" data-tax-name="<?= e($country['tax_name'] ?? 'Tax') ?>">
  <?= csrf_field() ?>
  <div class="grid g-2-1">
    <div>
      <div class="card"><h2>Customer</h2>
        <div class="form-grid">
          <div class="field"><label class="req" for="f-name">Customer name</label><input id="f-name" type="text" name="customer_name" value="<?= e($in['customer_name'] ?? '') ?>" required <?= $order ? '' : 'data-autofocus' ?>></div>
          <div class="field"><label class="req" for="f-phone">Phone</label><input id="f-phone" type="tel" name="phone" value="<?= e($in['phone'] ?? '') ?>" required placeholder="<?= e($country['phone_example'] ?? '') ?>" data-exclude="<?= (int)$id ?>" inputmode="tel" autocomplete="off">
            <div id="phone-info" class="phone-info" aria-live="polite"></div></div>
          <div class="field"><label for="f-alt">Alt phone</label><input id="f-alt" type="tel" name="alt_phone" value="<?= e($in['alt_phone'] ?? '') ?>" inputmode="tel"></div>
          <?php if (count($stores) > 1 || !$order): ?>
          <div class="field"><label for="f-store">Store</label><select id="f-store" name="store_id" <?= $order ? 'disabled' : '' ?>><?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" data-country="<?= (int)$s['country_id'] ?>" data-currency="<?= e($s['currency_code']) ?>" <?= (int)$s['id'] === $storeId ? 'selected' : '' ?>><?= e($s['name']) ?> (<?= e($s['currency_code']) ?>)</option><?php endforeach; ?></select>
            <?php if ($order): ?><div class="hint">Store/currency cannot change after creation.</div><?php endif; ?></div>
          <?php endif; ?>
          <input type="hidden" id="f-country" name="country_id" value="<?= $countryId ?>">
          <div class="field"><label class="req" id="l-region" for="f-region"><?= e($country['region_label'] ?? 'Region') ?></label><select id="f-region" name="region_id" required><option value="">— select —</option>
            <?php foreach ($regions as $r): ?><option value="<?= $r['id'] ?>" data-tax="<?= e($r['tax_rate'] ?? '') ?>" <?= (int)$r['id'] === $regionId ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
          <div class="field"><label id="l-area" for="f-area"><?= e($country['city_label'] ?? 'City / Area') ?></label><input id="f-area" type="text" name="area" value="<?= e($in['area'] ?? '') ?>" list="areas-list" autocomplete="off">
            <datalist id="areas-list"><?php foreach ($areas as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?></datalist></div>
          <div class="field" id="w-postal" style="<?= empty($country['postal_enabled']) ? 'display:none' : '' ?>"><label id="l-postal" class="<?= !empty($country['postal_required']) ? 'req' : '' ?>" for="f-postal"><?= e($country['postal_label'] ?? 'Postal code') ?></label><input id="f-postal" type="text" name="postal_code" value="<?= e($in['postal_code'] ?? '') ?>"></div>
          <div class="field span2"><label for="f-address">Address</label><input id="f-address" type="text" name="address" value="<?= e($in['address'] ?? '') ?>" placeholder="Building / villa, street"></div>
          <div class="field"><label for="f-landmark">Landmark</label><input id="f-landmark" type="text" name="landmark" value="<?= e($in['landmark'] ?? '') ?>"></div>
        </div>
      </div>
      <div class="card"><div class="card-head"><h2>Items</h2><button class="btn btn-sm" data-action="add-item"><?= icon('plus') ?>Add line</button></div>
        <div class="table-wrap"><table class="t items-table cards"><thead><tr><th>Product</th><th>Qty</th><th>Unit price (<span class="cur-label"><?= e($currency) ?></span>)</th><th class="num">Line</th><th></th></tr></thead>
          <tbody id="items-body"><?php foreach ($items as $i => $it) echo $itemRow($i, $it); ?></tbody></table></div>
        <div class="form-grid" style="margin-top:.6rem">
          <div class="field"><label for="f-discount">Discount</label><input id="f-discount" type="number" min="0" step="0.01" name="discount" value="<?= e($in['discount'] ?? 0) ?>"></div>
          <div class="field"><label for="f-delivery">Delivery charge</label><input id="f-delivery" type="number" min="0" step="0.01" name="delivery_charge" value="<?= e($in['delivery_charge'] ?? setting('default_delivery_charge', 0)) ?>"></div>
        </div>
        <div class="totals" style="margin-top:.8rem">
          <span class="muted">Subtotal</span><span id="t-sub">0.00</span>
          <span class="muted tax-el" id="t-tax-label">Tax</span><span class="tax-el" id="t-tax">0.00</span>
          <span class="grand">Total <span class="cur-label"><?= e($currency) ?></span></span><span class="grand" id="t-total">0.00</span>
        </div>
      </div>
    </div>
    <div>
      <div class="card"><h2>Order</h2>
        <div class="field"><label>Payment type</label><select name="payment_type"><?php foreach (payment_types() as $k => $v): ?><option value="<?= e($k) ?>" <?= ($in['payment_type'] ?? 'cod') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
        <div class="field" style="margin-top:.6rem"><label>Source</label><select name="source_id"><option value="">—</option><?php foreach (lookup('sources') as $s): ?><option value="<?= $s['id'] ?>" <?= (string)($in['source_id'] ?? '') === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field" style="margin-top:.6rem"><label>Campaign / ad name</label><input type="text" name="campaign" value="<?= e($in['campaign'] ?? '') ?>"></div>
        <div class="field" style="margin-top:.6rem"><label>Status</label><select name="status_id"><?php if (!$order): ?><option value="">Raw Lead (default)</option><?php endif; ?>
          <?php foreach ($st as $s): ?><option value="<?= $s['id'] ?>" <?= (int)($in['status_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
        <?php $cList = ws_lookup('couriers', false); $selC = (int)($in['courier_id'] ?? 0); $feeVal = ($in['courier_fee'] ?? null) !== null && ($in['courier_fee'] ?? '') !== '' ? $in['courier_fee'] : ($selC && isset($cList[$selC]) ? $cList[$selC]['default_fee'] : ''); ?>
        <div class="field" style="margin-top:.6rem"><label>Courier</label><select name="courier_id" id="f-courier"><option value="" data-fee="">—</option><?php foreach ($cList as $c): if (!$c['active'] && (int)$c['id'] !== $selC) continue; ?><option value="<?= $c['id'] ?>" data-fee="<?= e(number_format((float)$c['default_fee'], 2, '.', '')) ?>" <?= $selC === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?><?= (float)$c['default_fee'] ? ' · ' . e(money($c['default_fee'])) : '' ?></option><?php endforeach; ?></select></div>
        <div class="field" style="margin-top:.6rem" id="w-courier-fee"><label for="f-courier-fee">Courier delivery fee</label><input type="number" step="0.01" min="0" name="courier_fee" id="f-courier-fee" value="<?= e($feeVal === '' ? '' : number_format((float)$feeVal, 2, '.', '')) ?>" placeholder="standard fee"><div class="hint">Fills in with the courier's standard fee; change it for this order if needed. Deducted from the COD the courier pays you.</div></div>
        <div class="field" style="margin-top:.6rem"><label>Tracking number</label><input type="text" name="tracking_no" value="<?= e($in['tracking_no'] ?? '') ?>"></div>
        <?php if (can('orders.assign')): ?>
        <div class="field" style="margin-top:.6rem"><label>Assigned agent</label><select name="agent_id"><option value="">—</option><?php foreach (users_list() as $u): ?><option value="<?= $u['id'] ?>" <?= (string)($in['agent_id'] ?? current_user()['id']) === (string)$u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <div class="field" style="margin-top:.6rem"><label>Notes</label><textarea name="notes"><?= e($in['notes'] ?? '') ?></textarea></div>
      </div>
      <div class="form-actions" style="position:sticky;bottom:.5rem">
        <?php if (!$order): ?><button class="btn" name="save_new" value="1">Save &amp; add another</button><?php endif; ?>
        <button class="btn btn-primary"><?= $order ? 'Save changes' : 'Create order' ?></button>
      </div>
    </div>
  </div>
</form>
<?php view('raw', ['html' => ob_get_clean(), 'title' => $order ? 'Edit ' . $order['order_no'] : 'New order']);
