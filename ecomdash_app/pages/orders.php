<?php
require_perm('orders.view');
$dr = date_range();
$f = [
    'q' => str_in('q'), 'status' => int_in('status') ?: null, 'stage' => str_in('stage'), 'ever' => str_in('ever'),
    'courier' => str_in('courier'), 'source' => str_in('source'), 'country' => str_in('country'), 'region' => str_in('region'),
    'agent' => str_in('agent'), 'product' => int_in('product') ?: null, 'payment' => str_in('payment'), 'currency' => str_in('currency'),
    'cod' => str_in('cod'), 'dfield' => str_in('dfield', 'created'),
    'from' => valid_date(str_in('dfrom')) ? str_in('dfrom') : $dr['from'],
    'to' => valid_date(str_in('dto')) ? str_in('dto') : $dr['to'],
    'store' => isset($_GET['fstore']) ? (int)$_GET['fstore'] : selected_store(),
];
if ($f['store'] && !user_can_store($f['store'])) $f['store'] = 0;
$local = valid_date(str_in('dfrom')) || isset($_GET['fstore']); // drill-down (does not touch global filters)
$keep = array_filter(['q' => $f['q'], 'stage' => $f['stage'], 'ever' => $f['ever'], 'courier' => $f['courier'], 'source' => $f['source'], 'country' => $f['country'],
    'region' => $f['region'], 'agent' => $f['agent'], 'product' => $f['product'], 'payment' => $f['payment'], 'currency' => $f['currency'], 'cod' => $f['cod'],
    'dfield' => $f['dfield'] !== 'created' ? $f['dfield'] : null, 'dfrom' => $local ? $f['from'] : null, 'dto' => $local ? $f['to'] : null,
    'fstore' => isset($_GET['fstore']) ? $f['store'] : null], fn($v) => $v !== null && $v !== '');
$per = min(200, max(10, int_in('per', 50)));
$page = max(1, int_in('page', 1));
$sort = str_in('sort', 'new');
// status tab counts (all filters except status/stage)
$cf = $f; unset($cf['status'], $cf['stage']);
$p = [];
$w = orders_where($cf, $p);
$counts = [];
foreach (all("SELECT o.status_id, COUNT(*) AS n FROM orders o JOIN statuses s ON s.id = o.status_id $w GROUP BY o.status_id", $p) as $r) $counts[(int)$r['status_id']] = (int)$r['n'];
$res = orders_search($f, $per, 0, $sort);
$pg = paginate($res['total'], $per, $page);
if ($pg['page'] > 1) $res = orders_search($f, $per, $pg['offset'], $sort);
$st = statuses(true);
$couriers = ws_lookup('couriers', false);
$sources = lookup('sources', false);
$showFinance = true; // order totals are operational info for all roles
$exportParams = array_merge($keep, ['status' => $f['status'], 'dfrom' => $f['from'], 'dto' => $f['to'], 'fstore' => $f['store'] ?: null]);
$filtersOpen = (bool)array_intersect_key($keep, array_flip(['courier', 'source', 'country', 'region', 'agent', 'product', 'payment', 'currency', 'dfield']));
$countryList = [];
$regionOpts = regions_for(current_country_id(), false);
ob_start(); ?>
<div class="page-head"><h1>Orders</h1>
  <div class="btn-group">
    <?php if (can('orders.import')): ?><span class="btn-group import-group"><a class="btn btn-primary-soft" href="<?= e(url('orders/import')) ?>"><?= icon('upload') ?>Import orders</a><a class="btn" data-no-pjax href="<?= e(url('orders/import', ['template' => 'xlsx'])) ?>" title="Excel template for <?= e(ws()['name'] ?? '') ?> with dropdowns and an Instructions sheet"><?= icon('download') ?>Download template</a></span><?php endif; ?>
    <?php if (can('orders.export')): ?>
      <details class="menu"><summary class="btn"><?= icon('download') ?>Export<?= icon('chevron') ?></summary>
        <div class="menu-list" role="menu">
          <a role="menuitem" data-no-pjax href="<?= e(url('orders/export', $exportParams + ['format' => 'xlsx'])) ?>"><?= icon('download') ?>Excel (.xlsx)</a>
          <a role="menuitem" data-no-pjax href="<?= e(url('orders/export', $exportParams + ['format' => 'csv'])) ?>"><?= icon('download') ?>CSV</a>
          <a role="menuitem" data-no-pjax href="<?= e(url('orders/export', $exportParams + ['format' => 'courier'])) ?>" title="Simple format for courier upload"><?= icon('truck') ?>Courier CSV</a>
        </div></details>
    <?php endif; ?>
    <?php if (can('orders.create')): ?><a class="btn btn-primary" href="<?= e(url('orders/new')) ?>"><?= icon('plus') ?>New</a><?php endif; ?>
  </div>
</div>
<?php if ($local): ?><div class="alert alert-info">Showing a drill-down: <?= e(fmt_d($f['from'])) ?> – <?= e(fmt_d($f['to'])) ?><?= $f['dfield'] !== 'created' ? ' (by ' . e($f['dfield']) . ' date)' : '' ?>. <a href="<?= e(url('orders')) ?>">Clear</a></div>
<?php else: ?><?= render_partial('_filters', ['dr' => $dr, 'keep' => $keep]) ?><?php endif; ?>

<div class="status-tabs" data-pjax-scope>
  <a class="<?= !$f['status'] && !$f['stage'] ? 'on' : '' ?>" href="<?= e(url('orders', $keep)) ?>">All <span class="n"><?= array_sum($counts) ?></span></a>
  <?php foreach ($st as $s): ?>
    <a class="<?= $f['status'] === (int)$s['id'] ? 'on' : '' ?>" href="<?= e(url('orders', array_merge($keep, ['status' => $s['id'], 'stage' => null]))) ?>"><span class="swatch" style="background:<?= e($s['color']) ?>;width:9px;height:9px;border-radius:50%"></span><?= e($s['name']) ?> <span class="n"><?= $counts[(int)$s['id']] ?? 0 ?></span></a>
  <?php endforeach; ?>
</div>

<form class="card no-print" method="get" action="<?= e(url('orders')) ?>" data-pjax data-autosubmit style="padding:.7rem .8rem">
  <?php if (!cfg('pretty_urls', true)): ?><input type="hidden" name="r" value="orders"><?php endif; ?>
  <?php foreach (['status' => $f['status'], 'stage' => $f['stage'], 'ever' => $f['ever'], 'cod' => $f['cod'], 'dfrom' => $local ? $f['from'] : null, 'dto' => $local ? $f['to'] : null, 'fstore' => $keep['fstore'] ?? null] as $k => $v) if ($v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; ?>
  <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Search name, phone, order no, tracking…" style="flex:1;min-width:200px" aria-label="Search">
    <select name="sort" style="width:auto" aria-label="Sort"><?php foreach (['new' => 'Newest', 'old' => 'Oldest', 'updated' => 'Recently updated', 'total' => 'Highest total'] as $k => $v): ?><option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
    <button type="button" class="btn" data-action="toggle" data-target="#adv-filters"><?= icon('filter') ?>Filters<?= $filtersOpen ? ' •' : '' ?></button>
    <?php if ($keep): ?><a class="btn btn-ghost" href="<?= e(url('orders')) ?>">Reset</a><?php endif; ?>
  </div>
  <div id="adv-filters" class="adv-filters<?= $filtersOpen ? ' show' : '' ?>" style="margin-top:.7rem">
    <div class="form-grid">
      <div class="field"><label>Courier</label><select name="courier"><option value="">Any</option><option value="none" <?= $f['courier'] === 'none' ? 'selected' : '' ?>>(not assigned)</option><?php foreach ($couriers as $c): ?><option value="<?= $c['id'] ?>" <?= (string)$f['courier'] === (string)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Source</label><select name="source"><option value="">Any</option><?php foreach ($sources as $s): ?><option value="<?= $s['id'] ?>" <?= (string)$f['source'] === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
      <?php if (count($countryList) > 1): ?><div class="field"><label>Country</label><select name="country"><option value="">Any</option><?php foreach ($countryList as $c): ?><option value="<?= $c['id'] ?>" <?= (string)$f['country'] === (string)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
      <div class="field"><label>Region / emirate</label><select name="region"><option value="">Any</option><?php foreach ($regionOpts as $r): ?><option value="<?= $r['id'] ?>" <?= (string)$f['region'] === (string)$r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Agent</label><select name="agent"><option value="">Any</option><option value="none" <?= $f['agent'] === 'none' ? 'selected' : '' ?>>(unassigned)</option><?php foreach (users_list(false) as $u): ?><option value="<?= $u['id'] ?>" <?= (string)$f['agent'] === (string)$u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Product</label><select name="product"><option value="">Any</option><?php foreach (all('SELECT id, sku, name FROM products WHERE country_id = ? ORDER BY name', [current_country_id()]) as $pr): ?><option value="<?= $pr['id'] ?>" <?= $f['product'] === (int)$pr['id'] ? 'selected' : '' ?>><?= e($pr['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Payment</label><select name="payment"><option value="">Any</option><?php foreach (payment_types(false) as $k => $v): ?><option value="<?= e($k) ?>" <?= $f['payment'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Columns</label><label class="check" style="min-height:38px"><input type="checkbox" data-no-auto data-extra-cols="orders-extra" data-target="#orders-card"> Show source &amp; agent</label></div>
      <div class="field"><label>Date applies to</label><select name="dfield"><?php foreach (['created' => 'Order date', 'confirmed' => 'Confirmed date', 'shipped' => 'Shipped date', 'delivered' => 'Delivered date', 'rto' => 'Returning / RTO date', 'returned' => 'RTO Received date', 'updated' => 'Last update'] as $k => $v): ?><option value="<?= $k ?>" <?= $f['dfield'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    </div>
  </div>
</form>

<div class="card" data-pjax-scope id="orders-card">
  <div class="table-wrap">
  <table class="t cards">
    <thead><tr><th class="sel"><input type="checkbox" data-check-all aria-label="Select all"></th><th>Order</th><th>Customer</th><th>Items</th><th class="num">Total</th><th>Status</th><th>Courier</th><th class="hide-sm col-extra">Source</th><th class="hide-sm col-extra">Agent</th></tr></thead>
    <tbody>
    <?php foreach ($res['rows'] as $o): ?>
      <tr>
        <td class="sel"><input type="checkbox" name="ids[]" value="<?= (int)$o['id'] ?>" aria-label="Select <?= e($o['order_no']) ?>"></td>
        <td class="card-title" data-label="Order"><a href="<?= e(url('orders/view', ['id' => $o['id']])) ?>" data-no-pjax><b><?= e($o['order_no']) ?></b></a> <?= $o['is_demo'] ? '<span class="tag tag-demo">demo</span>' : '' ?><br><small class="muted"><?= e(fmt_dt($o['created_at'])) ?><?= count(allowed_stores(false)) > 1 ? ' · ' . e($o['store_name']) : '' ?></small></td>
        <td data-label="Customer"><div><?= e($o['customer_name']) ?></div><a href="tel:<?= e($o['phone']) ?>" class="nowrap"><?= e($o['phone']) ?></a><br><small class="muted"><?= e(trim($o['region'] . ($o['area'] ? ', ' . $o['area'] : ''), ', ')) ?></small></td>
        <td data-label="Items"><small><?= e(items_summary($o['items'])) ?></small><?= $o['calls'] ? '<br><small class="faint">📞 ' . (int)$o['calls'] . ' call(s)</small>' : '' ?></td>
        <td class="num" data-label="Total"><b><?= money($o['total'], $o['currency']) ?></b><br><small class="muted"><?= e(payment_types(false)[$o['payment_type']] ?? $o['payment_type']) ?></small></td>
        <td data-label="Status"><?= badge($o['status_name'], $o['status_color']) ?></td>
        <td data-label="Courier"><?= e($o['courier_name'] ?? '—') ?><?= $o['tracking_no'] ? '<br><small class="muted">' . e($o['tracking_no']) . '</small>' : '' ?></td>
        <td class="hide-sm col-extra" data-label="Source"><?= e($o['source_name'] ?? '—') ?><?= $o['campaign'] ? '<br><small class="muted">' . e(mb_strimwidth($o['campaign'], 0, 28, '…')) . '</small>' : '' ?></td>
        <td class="hide-sm col-extra" data-label="Agent"><?= e($o['agent_name'] ?? '—') ?></td>
      </tr>
    <?php endforeach; if (!$res['rows']): ?>
      <tr><td colspan="9" class="empty">No orders match these filters.<?php if (!$local && $dr['preset'] !== 'all'): ?> <a href="<?= e(url('orders', array_merge($keep, ['preset' => 'all']))) ?>">Search all time</a><?php endif; ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table>
  </div>
  <div class="pager">
    <span><?= number_format($pg['total']) ?> order(s) · page <?= $pg['page'] ?> of <?= $pg['pages'] ?></span>
    <span class="btn-group">
      <?php if ($pg['page'] > 1): ?><a class="btn btn-sm" href="<?= e(url('orders', array_merge($keep, ['status' => $f['status'], 'sort' => $sort, 'page' => $pg['page'] - 1]))) ?>">← Prev</a><?php endif; ?>
      <?php if ($pg['page'] < $pg['pages']): ?><a class="btn btn-sm" href="<?= e(url('orders', array_merge($keep, ['status' => $f['status'], 'sort' => $sort, 'page' => $pg['page'] + 1]))) ?>">Next →</a><?php endif; ?>
    </span>
  </div>
</div>

<div class="bulkbar no-print">
  <b><span class="bulk-count">0</span> selected</b>
  <?php if (can('orders.bulk_status')): ?>
  <form method="post" action="<?= e(url('orders/bulk')) ?>" data-bulk class="btn-group">
    <?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="_back" value="<?= e(base_url() . ($_SERVER['REQUEST_URI'] ?? '')) ?>">
    <select name="status_id" required aria-label="New status"><option value="">Set status…</option><?php foreach ($st as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm btn-primary">Apply</button>
  </form>
  <?php endif; ?>
  <?php if (can('orders.bulk_courier')): ?>
  <form method="post" action="<?= e(url('orders/bulk')) ?>" data-bulk class="btn-group">
    <?= csrf_field() ?><input type="hidden" name="action" value="courier"><input type="hidden" name="_back" value="<?= e(base_url() . ($_SERVER['REQUEST_URI'] ?? '')) ?>">
    <select name="courier_id" required aria-label="Courier"><option value="">Assign courier…</option><?php foreach (ws_lookup('couriers') as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm">Assign</button>
  </form>
  <?php endif; ?>
  <?php if (can('orders.delete')): ?>
  <form method="post" action="<?= e(url('orders/bulk')) ?>" data-bulk class="btn-group" data-confirm="Permanently delete the selected orders? Stock is returned. Orders in a settled courier batch are skipped.">
    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="_back" value="<?= e(base_url() . ($_SERVER['REQUEST_URI'] ?? '')) ?>">
    <button class="btn btn-sm btn-danger"><?= icon('trash') ?>Delete</button>
  </form>
  <?php endif; ?>
  <form method="get" action="<?= e(url('orders/print')) ?>" data-bulk target="_blank" class="btn-group"><?php if (!cfg('pretty_urls', true)): ?><input type="hidden" name="r" value="orders/print"><?php endif; ?><button class="btn btn-sm"><?= icon('print') ?>Invoices</button></form>
  <form method="get" action="<?= e(url('orders/print')) ?>" data-bulk target="_blank" class="btn-group"><?php if (!cfg('pretty_urls', true)): ?><input type="hidden" name="r" value="orders/print"><?php endif; ?><input type="hidden" name="type" value="slip"><button class="btn btn-sm"><?= icon('print') ?>Packing slips</button></form>
  <?php if (can('orders.export')): ?>
  <form method="get" action="<?= e(url('orders/export')) ?>" data-bulk class="btn-group"><?php if (!cfg('pretty_urls', true)): ?><input type="hidden" name="r" value="orders/export"><?php endif; ?><input type="hidden" name="format" value="courier"><button class="btn btn-sm"><?= icon('download') ?>Courier CSV</button></form>
  <?php endif; ?>
</div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Orders']);
