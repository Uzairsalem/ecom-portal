<?php
require_perm('overview.view');
$dr = date_range();
$base = base_currency();
$rows = [];
$tot = ['orders' => 0, 'delivered' => 0, 'revenue' => 0.0, 'ads' => 0.0, 'expenses' => 0.0, 'profit' => 0.0, 'net' => 0.0, 'cod' => 0.0, 'cash' => 0.0];
foreach (countries(false) as $c) {
    $cid = (int)$c['id'];
    $cur = $c['currency_code'];
    $F = ['from' => $dr['from'], 'to' => $dr['to'], 'store' => 0, 'country' => $cid, 'region' => 0, 'currency' => $cur];
    $r = report_kpis($F);
    $cod = array_sum(array_map(fn($x) => (float)$x['pending_net'], courier_summary($cur, $cid)));
    $cash = array_sum(array_map(fn($a) => $a['type'] === 'courier' ? 0 : (float)$a['balance'], accounts_with_balances(true, $cid)));
    $rate = fx_rate($cur, $dr['to']);
    $x = ['c' => $c, 'k' => $r['kpi'], 'p' => $r['pnl'], 'cod' => $cod, 'cash' => $cash, 'rate' => $rate,
        'stores' => (int)val('SELECT COUNT(*) FROM stores WHERE country_id = ? AND active = 1', [$cid])];
    $rows[] = $x;
    $tot['orders'] += $x['k']['orders']; $tot['delivered'] += $x['p']['delivered'];
    foreach (['revenue', 'ads', 'profit', 'net'] as $m) $tot[$m] += $x['p'][$m] * $rate;
    
    $tot['cod'] += $cod * $rate; $tot['cash'] += $cash * $rate;
}
$showConv = !isset($_GET['conv']) || $_GET['conv'] === '1';
$title = 'All countries';
ob_start(); ?>
<div class="page-head"><h1>All countries overview</h1><small class="muted"><?= e($dr['label']) ?> · each country in its own currency</small></div>
<?= render_partial('_filters', ['dr' => $dr, 'showCompare' => false, 'showStore' => false]) ?>
<div class="ov-grid">
<?php foreach ($rows as $x): $c = $x['c']; $cur = $c['currency_code']; ?>
  <div class="card">
    <div class="card-head"><h2><span style="font-size:1.3rem"><?= e($c['flag'] ?: $c['iso2']) ?></span> <?= e($c['name']) ?> <?= $c['active'] ? '' : '<span class="tag">inactive</span>' ?></h2><span class="tag"><?= e($cur) ?></span></div>
    <table class="table compact"><tbody>
      <tr><td>Orders</td><td class="num"><b><?= number_format($x['k']['orders']) ?></b></td></tr>
      <tr><td>Confirmation rate</td><td class="num"><?= $x['k']['confirmation_rate'] !== null ? $x['k']['confirmation_rate'] . '%' : '—' ?></td></tr>
      <tr><td>Delivered</td><td class="num"><?= number_format($x['p']['delivered']) ?> <small class="muted">(<?= $x['k']['delivery_rate'] !== null ? $x['k']['delivery_rate'] . '%' : '—' ?>)</small></td></tr>
      <tr><td>Revenue</td><td class="num"><?= money($x['p']['revenue'], $cur) ?></td></tr>
      <tr><td>Ad spend</td><td class="num"><?= money($x['p']['ads'], $cur) ?> <small class="muted">ROAS <?= $x['k']['roas'] ?? '—' ?></small></td></tr>
      <tr><td>Order profit</td><td class="num"><b class="<?= $x['p']['profit'] >= 0 ? 'pos' : 'neg' ?>"><?= money($x['p']['profit'], $cur) ?></b></td></tr>
      <tr><td><small class="muted">Net after overheads</small></td><td class="num"><small class="muted"><?= money($x['p']['net'], $cur) ?></small></td></tr>
      <tr><td>COD pending with couriers</td><td class="num"><?= money($x['cod'], $cur) ?></td></tr>
      <tr><td>Bank / cash / card</td><td class="num"><?= money($x['cash'], $cur) ?></td></tr>
      <?php if ($cur !== $base): ?><tr><td colspan="2"><small class="muted">1 <?= e($cur) ?> = <?= e(rtrim(rtrim(number_format($x['rate'], 6), '0'), '.')) ?> <?= e($base) ?></small></td></tr><?php endif; ?>
    </tbody></table>
    <div class="btn-group" style="margin-top:.6rem"><a class="btn btn-sm btn-primary" href="<?= e(url('', ['ws' => $c['id']])) ?>">Open workspace</a><a class="btn btn-sm" href="<?= e(url('reports', ['ws' => $c['id']])) ?>">Reports</a></div>
  </div>
<?php endforeach; ?>
</div>
<div class="card" style="margin-top:1rem">
  <div class="card-head"><h2>Combined total (converted to <?= e($base) ?>)</h2>
    <a class="btn btn-sm" href="<?= e(url('overview', ['conv' => $showConv ? 0 : 1])) ?>"><?= $showConv ? 'Hide' : 'Show' ?> converted total</a></div>
  <?php if ($showConv): ?>
  <div class="kpis">
    <div class="kpi"><div class="k-label">Orders</div><div class="k-val"><?= number_format($tot['orders']) ?></div></div>
    <div class="kpi"><div class="k-label">Delivered</div><div class="k-val"><?= number_format($tot['delivered']) ?></div></div>
    <div class="kpi"><div class="k-label">Revenue</div><div class="k-val"><?= money($tot['revenue'], $base) ?></div></div>
    <div class="kpi"><div class="k-label">Ad spend</div><div class="k-val"><?= money($tot['ads'], $base) ?></div></div>
    <div class="kpi"><div class="k-label">Order profit</div><div class="k-val <?= $tot['profit'] >= 0 ? 'pos' : 'neg' ?>"><?= money($tot['profit'], $base) ?></div><div class="k-sub">net after overheads <?= money($tot['net'], $base) ?></div></div>
    <div class="kpi"><div class="k-label">COD pending</div><div class="k-val"><?= money($tot['cod'], $base) ?></div></div>
    <div class="kpi"><div class="k-label">Bank / cash / card</div><div class="k-val"><?= money($tot['cash'], $base) ?></div></div>
  </div>
  <p class="muted" style="font-size:.8rem">Converted with the admin-set exchange rates effective <?= e(fmt_d($dr['to'])) ?> (Settings › Currencies &amp; FX). Workspaces themselves never mix currencies.</p>
  <?php endif; ?>
</div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'All countries']);
