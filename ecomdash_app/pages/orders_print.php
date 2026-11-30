<?php
require_perm('orders.print');
$ids = array_values(array_filter(array_map('intval', (array)($_GET['ids'] ?? [int_in('id')]))));
if (!$ids) render_error(404, 'No orders selected.');
$type = str_in('type', 'invoice') === 'slip' ? 'slip' : 'invoice';
$orders = [];
foreach (array_slice($ids, 0, 300) as $id) {
    $o = order_get($id);
    if ($o && order_can_access($o)) $orders[] = $o;
}
if (!$orders) render_error(404, 'Orders not found.');
$stores = lookup('stores', false);
$couriers = lookup('couriers', false);
$logo = setting('logo_path') ? url('media', ['f' => 'logo']) : asset('img/logo-light.svg');
ob_start(); ?>
<div class="no-print page-head"><h1><?= $type === 'slip' ? 'Packing slips' : 'Invoices' ?> (<?= count($orders) ?>)</h1>
  <a class="btn" href="<?= e(url('orders/print', ['ids' => array_column($orders, 'id'), 'type' => $type === 'slip' ? 'invoice' : 'slip'])) ?>">Switch to <?= $type === 'slip' ? 'invoices' : 'packing slips' ?></a>
  <button class="btn btn-primary" data-action="print"><?= icon('print') ?>Print</button></div>
<?php foreach ($orders as $o):
    $store = $stores[(int)$o['store_id']] ?? null;
    $country = country((int)$o['country_id']);
    $taxName = $country['tax_name'] ?? 'VAT';
    $storeLogo = !empty($store['logo_path']) ? url('media', ['f' => 'store', 'id' => $store['id']]) : $logo;
    $isCod = in_array($o['payment_type'], cod_payment_codes(), true);
    $tz = $store['timezone'] ?? null;
    $when = $o['created_at'];
    if ($tz && $tz !== date_default_timezone_get()) { try { $when = (new DateTime($o['created_at']))->setTimezone(new DateTimeZone($tz))->format('Y-m-d H:i'); } catch (Throwable $e) { } }
?>
<div class="invoice">
  <div class="inv-head">
    <div><img class="inv-logo" src="<?= e($storeLogo) ?>" alt="<?= e($store['name'] ?? business_name()) ?>">
      <div class="muted" style="margin-top:.4rem"><?= e($store['name'] ?? business_name()) ?><?= !empty($store['url']) ? ' · ' . e(preg_replace('#^https?://#', '', $store['url'])) : '' ?><br><?= e(setting('business_address')) ?><?= setting('business_phone') ? ' · ' . e(setting('business_phone')) : '' ?>
      <?php if (setting('trn') && $o['vat_amount'] > 0): ?><br>TRN: <?= e(setting('trn')) ?><?php endif; ?></div></div>
    <div style="text-align:right"><h2 style="margin:0"><?= $type === 'slip' ? 'PACKING SLIP' : ($o['vat_amount'] > 0 ? 'TAX INVOICE' : 'INVOICE') ?></h2>
      <div><b><?= e($o['order_no']) ?></b></div><div class="muted"><?= e(date('d M Y H:i', strtotime($when))) ?></div>
      <?php if ($o['courier_id']): ?><div class="muted"><?= e($couriers[(int)$o['courier_id']]['name'] ?? '') ?> <?= e($o['tracking_no'] ?? '') ?></div><?php endif; ?>
    </div>
  </div>
  <div class="grid g2" style="margin-bottom:1rem">
    <div class="box"><div class="muted">Ship to</div><b><?= e($o['customer_name']) ?></b><br><?= e($o['phone']) ?><?= $o['alt_phone'] ? ' / ' . e($o['alt_phone']) : '' ?><br>
      <?= e($o['address']) ?><?= $o['landmark'] ? '<br>Landmark: ' . e($o['landmark']) : '' ?><br><?= e(implode(', ', array_filter([$o['area'], $o['region'], $o['postal_code'], $country['name'] ?? '']))) ?></div>
    <div class="box" style="text-align:right"><div class="muted">Payment</div><b><?= e(payment_types(false)[$o['payment_type']] ?? $o['payment_type']) ?></b><br>
      <?php if ($isCod): ?><div class="cod-box" style="margin-top:.4rem">COD <?= money($o['total'], $o['currency']) ?></div><?php else: ?><span>Paid – collect <?= money(0, $o['currency']) ?></span><?php endif; ?></div>
  </div>
  <table><thead><tr><th>SKU</th><th>Item</th><th class="num">Qty</th><?php if ($type === 'invoice'): ?><th class="num">Unit price</th><th class="num">Amount</th><?php else: ?><th class="num">✓</th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($o['items'] as $it): ?><tr><td><?= e($it['sku']) ?></td><td><?= e($it['name']) ?></td><td class="num"><?= (int)$it['qty'] ?></td>
      <?php if ($type === 'invoice'): ?><td class="num"><?= money($it['unit_price'], $o['currency']) ?></td><td class="num"><?= money($it['line_total'], $o['currency']) ?></td><?php else: ?><td class="num">☐</td><?php endif; ?></tr><?php endforeach; ?>
  </tbody></table>
  <?php if ($type === 'invoice'): ?>
  <table style="max-width:320px;margin-left:auto;margin-top:.6rem"><tbody>
    <tr><td>Subtotal</td><td class="num"><?= money($o['subtotal'], $o['currency']) ?></td></tr>
    <?php if ($o['discount'] > 0): ?><tr><td>Discount</td><td class="num">-<?= money($o['discount'], $o['currency']) ?></td></tr><?php endif; ?>
    <?php if ($o['delivery_charge'] > 0): ?><tr><td>Delivery</td><td class="num"><?= money($o['delivery_charge'], $o['currency']) ?></td></tr><?php endif; ?>
    <?php if ($o['vat_amount'] > 0): ?><tr><td><?= e($taxName) ?> <?= rtrim(rtrim(number_format((float)$o['tax_rate'], 2), '0'), '.') ?>%<?= !empty($country['tax_inclusive']) ? ' (included)' : '' ?></td><td class="num"><?= money($o['vat_amount'], $o['currency']) ?></td></tr><?php endif; ?>
    <tr><td><b>Total</b></td><td class="num"><b><?= money($o['total'], $o['currency']) ?></b></td></tr>
  </tbody></table>
  <?php endif; ?>
  <?php if ($o['notes'] && $type === 'slip'): ?><p><b>Notes:</b> <?= e($o['notes']) ?></p><?php endif; ?>
  <p class="muted" style="margin-top:1.2rem;text-align:center"><?= e(setting('invoice_footer', 'Thank you!')) ?></p>
</div>
<?php endforeach;
view('raw', ['html' => ob_get_clean(), 'title' => ($type === 'slip' ? 'Packing slips' : 'Invoices')]);
