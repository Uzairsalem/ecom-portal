<?php
require_perm('reports.view');
require_once APP_DIR . '/views/_kpi.php';
$dr = date_range();
$F = rep_filters();
$tab = in_array(str_in('tab'), ['overview', 'daily', 'breakdown'], true) ? str_in('tab') : 'overview';
$dim = isset(report_dimensions()[str_in('dim')]) ? str_in('dim') : 'product';
$C = rep_currency($F);
$keep = ['tab' => $tab, 'dim' => $tab === 'breakdown' ? $dim : null, 'region' => $F['region'] ?: null];
$cur = report_kpis($F);
$prev = $dr['compare'] ? report_kpis(array_merge($F, ['from' => $dr['prev_from'], 'to' => $dr['prev_to']])) : null;
$k = $cur['kpi']; $pl = $cur['pnl']; $pk = $prev['kpi'] ?? null; $pp = $prev['pnl'] ?? null;
$m = fn($v) => money($v, $C);

// ---------- CSV / XLSX export ----------
if (str_in('export')) {
    $fmt = str_in('export') === 'xlsx' ? 'xlsx' : 'csv';
    if ($tab === 'daily') {
        $rows = [['Date', 'Orders', 'Confirmed', 'Delivered', 'Returning', 'RTO Received', "Revenue ($C)", 'COGS', 'Courier & return fees', 'Ad spend', 'Order costs (incl. ads)', 'Order profit', 'Overheads', 'Net after overheads']];
        foreach (report_daily($F) as $d) $rows[] = [$d['day'], $d['orders'], $d['confirmed'], $d['delivered'], $d['rto'], $d['returned'], $d['revenue'], $d['cogs'], $d['fees'], $d['ads'], $d['order_costs'], $d['profit'], $d['overheads'], $d['net']];
    } elseif ($tab === 'breakdown') {
        $rows = [[report_dimensions()[$dim], 'Orders', 'Confirmed', 'Confirm %', 'Shipped', 'Delivered (cohort)', 'Delivery %', 'Returning', 'RTO Received', 'Return %', 'Delivered in range', "Revenue ($C)", 'COGS', 'Courier deductions', 'Ad spend', 'ROAS', 'Order profit']];
        foreach (report_breakdown($dim, $F) as $r) $rows[] = [$r['label'], $r['orders'], $r['confirmed'], $r['confirmation_rate'], $r['shipped'], $r['delivered_c'], $r['delivery_rate'], $r['rto'] ?? 0, $r['returned'], $r['return_rate'], $r['delivered'], $r['revenue'], $r['cogs'], $r['fees'], $r['ads'], $r['roas'], $r['profit']];
    } else {
        $rows = [['Line', "Amount ($C)"], ['Revenue (delivered, excl. tax)', $pl['revenue']], ['Tax collected', $pl['vat']], ['COGS', -$pl['cogs']], ['Gross profit', $pl['gross_profit']],
            ['Courier fees (delivery + COD commission)', -$pl['courier_fees']], ['Return fees', -$pl['return_fees']]];
        foreach ($pl['categories'] as $c) if ($c['in_order_profit']) $rows[] = [$c['name'], -$c['total']];
        $rows[] = ['Order profit', $pl['profit']];
        foreach ($pl['categories'] as $c) if (!$c['in_order_profit']) $rows[] = ['Overhead: ' . $c['name'], -$c['total']];
        array_push($rows, ['Overheads total', -$pl['overheads']], ['Net after overheads', $pl['net']], [], ['KPI', 'Value']);
        foreach (['orders' => 'Orders', 'confirmation_rate' => 'Confirmation %', 'delivery_rate' => 'Delivery %', 'return_rate' => 'Return %', 'aov' => 'AOV', 'cpo' => 'Cost per order', 'roas' => 'ROAS', 'ppo' => 'Order profit per delivered order'] as $kk => $lbl) $rows[] = [$lbl, $k[$kk]];
    }
    send_table($rows, "report-$tab-{$F['from']}_{$F['to']}", $fmt);
}

$regionsL = regions_for(current_country_id(), false);
$extra = '<form method="get" action="' . e(url('reports')) . '" data-pjax data-autosubmit class="btn-group">'
    . (cfg('pretty_urls', true) ? '' : '<input type="hidden" name="r" value="reports">')
    . '<input type="hidden" name="tab" value="' . e($tab) . '">' . ($tab === 'breakdown' ? '<input type="hidden" name="dim" value="' . e($dim) . '">' : '')
    . ($regionsL ? '<select name="region" aria-label="Region"><option value="">All ' . e(mb_strtolower((ws()['region_label'] ?? 'region') . 's')) . '</option>' . implode('', array_map(fn($r) => '<option value="' . $r['id'] . '"' . ((int)$F['region'] === (int)$r['id'] ? ' selected' : '') . '>' . e($r['name']) . '</option>', $regionsL)) . '</select>' : '')
    . '</form>';
ob_start(); ?>
<div class="page-head"><h1>Reports</h1><details class="menu"><summary class="btn"><?= icon('download') ?>Export<?= icon('chevron') ?></summary><div class="menu-list" role="menu">
  <a role="menuitem" data-no-pjax href="<?= e(url('reports', $keep + ['export' => 'xlsx'])) ?>"><?= icon('download') ?>Excel (.xlsx)</a>
  <a role="menuitem" data-no-pjax href="<?= e(url('reports', $keep + ['export' => 'csv'])) ?>"><?= icon('download') ?>CSV</a></div></details></div>
<?= render_partial('_filters', ['dr' => $dr, 'keep' => $keep, 'showCompare' => true, 'extra' => $extra]) ?>
<div class="tabs" data-pjax-scope>
  <?php foreach (['overview' => 'P&L overview', 'daily' => 'Day by day', 'breakdown' => 'Breakdowns'] as $t => $l): ?><a class="<?= $tab === $t ? 'on' : '' ?>" href="<?= e(url('reports', array_merge($keep, ['tab' => $t, 'dim' => $t === 'breakdown' ? $dim : null]))) ?>"><?= e($l) ?></a><?php endforeach; ?>
</div>
<p class="muted" style="font-size:.8rem"><?= e((ws()['flag'] ?? '') . ' ' . (ws()['name'] ?? '')) ?> workspace · all amounts in <?= e($C) ?><?php if (can('overview.view') && count(countries(false)) > 1): ?> · <a href="<?= e(url('overview')) ?>">compare all countries</a><?php endif; ?></p>
<?php if ($F['store']): ?><p class="muted" style="font-size:.8rem">Store filter: expenses not tagged to this store (shared costs) are excluded.</p><?php endif; ?>

<div class="kpis">
  <?= kpi_tile('Orders', number_format($k['orders']), $k['orders'], $pk['orders'] ?? null, drill_url($F)) ?>
  <?= kpi_tile('Confirmation rate', $k['confirmation_rate'] !== null ? $k['confirmation_rate'] . '%' : '—', $k['confirmation_rate'], $pk['confirmation_rate'] ?? null, drill_url($F, ['ever' => 'confirmed']), $k['confirmed'] . ' confirmed') ?>
  <?= kpi_tile('Delivery rate', $k['delivery_rate'] !== null ? $k['delivery_rate'] . '%' : '—', $k['delivery_rate'], $pk['delivery_rate'] ?? null, drill_url($F, ['stage' => 'delivered']), $k['delivered'] . '/' . $k['shipped'] . ' shipped') ?>
  <?= kpi_tile('Return rate', $k['return_rate'] !== null ? $k['return_rate'] . '%' : '—', $k['return_rate'], $pk['return_rate'] ?? null, drill_url($F, ['stage' => 'rto,returned']), (($k['rto'] ?? 0) + $k['returned']) . ' RTO (' . ($k['rto'] ?? 0) . ' returning · ' . $k['returned'] . ' received)', true) ?>
  <?= kpi_tile('AOV', $k['aov'] !== null ? $m($k['aov']) : '—', $k['aov'], $pk['aov'] ?? null) ?>
  <?= kpi_tile('Cost per order', $k['cpo'] !== null ? $m($k['cpo']) : '—', $k['cpo'], $pk['cpo'] ?? null, null, 'ads ÷ orders; per delivered ' . ($k['cpd'] !== null ? $m($k['cpd']) : '—'), true) ?>
  <?= kpi_tile('ROAS', $k['roas'] !== null ? $k['roas'] . '×' : '—', $k['roas'], $pk['roas'] ?? null) ?>
  <?= kpi_tile('Order profit', '<span class="' . ($pl['profit'] >= 0 ? 'pos' : 'neg') . '">' . $m($pl['profit']) . '</span>', $pl['profit'], $pp['profit'] ?? null, null, ($k['ppo'] !== null ? $m($k['ppo']) : '—') . ' per delivered order') ?>
</div>

<?php if ($tab === 'overview'):
    $daily = report_daily($F);
    $pline = function (string $label, float $v, ?float $pv, ?string $href = null, bool $cost = false, bool $strong = false) use ($m, $prev) {
        $d = $prev !== null ? delta($v, $pv) : null;
        $ds = $prev !== null ? ($d === null ? '<span class="delta flat">new</span>' : '<span class="delta ' . ($d > 0 ? 'up' : ($d < 0 ? 'down' : 'flat')) . ($cost ? ' inv' : '') . '">' . ($d > 0 ? '▲' : ($d < 0 ? '▼' : '•')) . abs($d) . '%</span>') : '';
        $val = $href ? '<a class="cell-link" href="' . e($href) . '">' . $m($cost ? -$v : $v) . '</a>' : $m($cost ? -$v : $v);
        return '<tr' . ($strong ? ' style="font-weight:700"' : '') . '><td data-label="Line">' . e($label) . '</td><td class="num" data-label="Amount">' . $val . '</td>' . ($prev !== null ? '<td class="num" data-label="Previous">' . $m($cost ? -($pv ?? 0) : ($pv ?? 0)) . ' ' . $ds . '</td>' : '') . '</tr>';
    };
?>
<div class="grid g-2-1">
  <div class="card"><div class="card-head"><h2>Profit &amp; loss</h2><small class="muted">revenue = delivered orders (by delivery date), excl. tax · <?= e($C) ?></small></div>
    <div class="table-wrap"><table class="t cards"><thead><tr><th>Line</th><th class="num">Amount</th><?= $prev ? '<th class="num">Previous period</th>' : '' ?></tr></thead><tbody>
      <?= $pline('Revenue (' . $pl['delivered'] . ' delivered orders)', $pl['revenue'], $pp['revenue'] ?? null, drill_url($F, ['stage' => 'delivered', 'dfield' => 'delivered'])) ?>
      <?= $pline('Cost of goods sold', $pl['cogs'], $pp['cogs'] ?? null, null, true) ?>
      <?= $pline('Gross profit', $pl['gross_profit'], $pp['gross_profit'] ?? null, null, false, true) ?>
      <?= $pline('Courier fees (delivery fee + COD commission)', $pl['courier_fees'], $pp['courier_fees'] ?? null, url('settlements'), true) ?>
      <?= $pline('Return fees', $pl['return_fees'], $pp['return_fees'] ?? null, drill_url($F, ['stage' => 'rto,returned', 'dfield' => 'rto']), true) ?>
      <?php $ppc = array_column($pp['categories'] ?? [], 'total', 'id'); foreach ($pl['categories'] as $c) if ($c['in_order_profit']) echo $pline($c['name'], (float)$c['total'], $prev ? (float)($ppc[$c['id']] ?? 0) : null, url('expenses', ['category' => $c['id']]), true); ?>
      <?php if (!array_filter($pl['categories'], fn($c) => $c['in_order_profit'])) echo $pline('Ad spend', 0.0, $prev ? 0.0 : null, null, true); ?>
    </tbody><tfoot><tr class="profit-line"><td>Order profit<?= $pl['margin'] !== null ? ' <small class="muted">(' . $pl['margin'] . '% of revenue)</small>' : '' ?></td><td class="num <?= $pl['profit'] >= 0 ? 'pos' : 'neg' ?>" data-label="Order profit"><?= $m($pl['profit']) ?></td><?= $prev ? '<td class="num" data-label="Previous">' . $m($pp['profit']) . '</td>' : '' ?></tr></tfoot></table></div>
    <details class="section inner" data-remember="rep-overheads"><summary>Overheads &amp; net after overheads</summary>
      <div class="table-wrap"><table class="t cards"><tbody>
        <?php $oh = array_filter($pl['categories'], fn($c) => !$c['in_order_profit']); foreach ($oh as $c) echo $pline($c['name'], (float)$c['total'], $prev ? (float)($ppc[$c['id']] ?? 0) : null, url('expenses', ['category' => $c['id']]), true); ?>
        <?php if (!$oh): ?><tr><td class="muted" colspan="3">No overhead expenses in this period.</td></tr><?php endif; ?>
        <?= $pline('Overheads total', $pl['overheads'], $pp['overheads'] ?? null, null, true, true) ?>
        <?= $pline('Net after overheads', $pl['net'], $pp['net'] ?? null, null, false, true) ?>
      </tbody></table></div>
      <p class="muted fine">Choose which expense categories count towards order profit in <a href="<?= e(url('settings', ['tab' => 'expense_categories'])) ?>">Settings → Expense categories</a>.</p>
    </details>
    <?php if ($pl['vat'] > 0): ?><p class="muted" style="font-size:.8rem">Tax collected on delivered orders (liability, not revenue): <?= $m($pl['vat']) ?></p><?php endif; ?>
  </div>
  <div class="card"><h2>Where the money went</h2>
    <?= svg_hbars(array_values(array_filter([
        ['label' => 'COGS', 'value' => $pl['cogs'], 'color' => '#a855f7'], ['label' => 'Ad spend', 'value' => $pl['ads'], 'color' => '#3b82f6'],
        ['label' => 'Courier + return fees', 'value' => $pl['courier_fees'] + $pl['return_fees'], 'color' => '#f59e0b'], ['label' => 'Other order costs', 'value' => max(0, $pl['order_costs'] - $pl['ads']), 'color' => '#f97316'],
        ['label' => 'Order profit', 'value' => max(0, $pl['profit']), 'color' => '#22c55e'], ['label' => 'Overheads (from profit)', 'value' => $pl['overheads'], 'color' => '#64748b'],
    ], fn($r) => $r['value'] > 0)), 'money') ?>
  </div>
</div>
<div class="card"><div class="card-head"><h2>Daily orders &amp; order profit</h2><small class="muted">click a bar to open that day's orders</small></div>
  <?= svg_combo(array_map(fn($d) => ['label' => date('d M', strtotime($d['day'])), 'bar' => $d['orders'], 'line' => max(0, $d['revenue']), 'href' => drill_url($F, ['dfrom' => $d['day'], 'dto' => $d['day']]),
      'title' => date('D d M', strtotime($d['day'])) . ": {$d['orders']} orders · revenue " . $m($d['revenue']) . ' · order profit ' . $m($d['profit'])], $daily), 'Orders', 'Revenue', $C) ?>
</div>

<?php elseif ($tab === 'daily'):
    $daily = report_daily($F);
    $tot = array_fill_keys(['orders', 'confirmed', 'delivered', 'rto', 'returned', 'revenue', 'cogs', 'fees', 'order_costs', 'profit', 'overheads'], 0);
?>
<div class="card"><?= svg_combo(array_map(fn($d) => ['label' => date('d M', strtotime($d['day'])), 'bar' => $d['delivered'], 'line' => max(0, $d['revenue']), 'href' => drill_url($F, ['dfrom' => $d['day'], 'dto' => $d['day'], 'stage' => 'delivered', 'dfield' => 'delivered'])], $daily), 'Delivered', 'Revenue', $C) ?></div>
<div class="card"><div class="table-wrap"><table class="t cards"><thead><tr><th>Day</th><th class="num">Orders</th><th class="num">Confirmed</th><th class="num">Delivered</th><th class="num">Returning</th><th class="num">Received</th><th class="num">Revenue</th><th class="num">COGS</th><th class="num">Fees</th><th class="num">Ads &amp; order costs</th><th class="num">Order profit</th><th class="num">Overheads</th></tr></thead><tbody>
<?php foreach (array_reverse($daily) as $d): foreach ($tot as $kk => $_) $tot[$kk] += $d[$kk]; $dl = fn($x = []) => drill_url($F, array_merge(['dfrom' => $d['day'], 'dto' => $d['day']], $x)); ?>
  <tr><td class="card-title" data-label="Day"><b><?= e(date('D d M', strtotime($d['day']))) ?></b></td>
    <td class="num" data-label="Orders"><a class="cell-link" href="<?= e($dl()) ?>"><?= $d['orders'] ?></a></td>
    <td class="num" data-label="Confirmed"><a class="cell-link" href="<?= e($dl(['ever' => 'confirmed'])) ?>"><?= $d['confirmed'] ?></a></td>
    <td class="num" data-label="Delivered"><a class="cell-link" href="<?= e($dl(['stage' => 'delivered', 'dfield' => 'delivered'])) ?>"><?= $d['delivered'] ?></a></td>
    <td class="num" data-label="Returning"><a class="cell-link" href="<?= e($dl(['stage' => 'rto', 'dfield' => 'rto'])) ?>"><?= $d['rto'] ?></a></td>
    <td class="num" data-label="Received"><a class="cell-link" href="<?= e($dl(['stage' => 'returned', 'dfield' => 'returned'])) ?>"><?= $d['returned'] ?></a></td>
    <td class="num" data-label="Revenue"><?= $m($d['revenue']) ?></td><td class="num" data-label="COGS"><?= $m($d['cogs']) ?></td><td class="num" data-label="Fees"><?= $m($d['fees']) ?></td>
    <td class="num" data-label="Ads &amp; order costs"><?= $m($d['order_costs']) ?></td><td class="num <?= $d['profit'] >= 0 ? 'pos' : 'neg' ?>" data-label="Order profit"><b><?= $m($d['profit']) ?></b></td><td class="num" data-label="Overheads"><?= $m($d['overheads']) ?></td></tr>
<?php endforeach; ?>
</tbody><tfoot><tr><td>Total</td><?php foreach (['orders', 'confirmed', 'delivered', 'rto', 'returned'] as $kk): ?><td class="num" data-label="<?= $kk === 'rto' ? 'Returning' : ($kk === 'returned' ? 'Received' : ucfirst($kk)) ?>"><?= $tot[$kk] ?></td><?php endforeach; ?>
  <?php foreach (['revenue', 'cogs', 'fees', 'order_costs', 'profit', 'overheads'] as $kk): ?><td class="num" data-label="<?= ucfirst($kk) ?>"><?= $m($tot[$kk]) ?></td><?php endforeach; ?></tr></tfoot></table></div>
  <p class="muted" style="font-size:.8rem">Orders/confirmed by order date; delivered, revenue, COGS and fees by delivery date; Returning/RTO Received by RTO date; expenses by expense date.</p></div>

<?php else:
    $rows = report_breakdown($dim, $F);
    $fk = dim_filter_key($dim);
    $dlink = function ($r, $x = []) use ($F, $fk, $dim) {
        if (!$fk || $r['k'] === null || $r['k'] === '') return drill_url($F, $x + ($fk && $fk !== 'q' ? [$fk => 'none'] : []));
        return drill_url($F, $x + [$fk => $dim === 'campaign' ? $r['k'] : $r['k']]);
    };
?>
<div class="chips" style="margin-bottom:1rem" data-pjax-scope>
  <?php foreach (report_dimensions() as $d => $l): ?><a class="chip<?= $dim === $d ? ' on' : '' ?>" href="<?= e(url('reports', array_merge($keep, ['tab' => 'breakdown', 'dim' => $d]))) ?>"><?= e($l) ?></a><?php endforeach; ?>
</div>
<div class="grid g2">
  <div class="card"><h2>Orders by <?= e(mb_strtolower(report_dimensions()[$dim])) ?></h2><?= svg_hbars(array_map(fn($r) => ['label' => $r['label'], 'value' => $r['orders'], 'href' => $dlink($r), 'note' => $r['confirmation_rate'] !== null ? $r['confirmation_rate'] . '% conf.' : ''], array_slice($rows, 0, 12))) ?></div>
  <div class="card"><h2>Revenue by <?= e(mb_strtolower(report_dimensions()[$dim])) ?></h2><?php $byRev = $rows; usort($byRev, fn($a, $b) => $b['revenue'] <=> $a['revenue']); ?><?= svg_hbars(array_map(fn($r) => ['label' => $r['label'], 'value' => $r['revenue'], 'href' => $dlink($r, ['stage' => 'delivered', 'dfield' => 'delivered'])], array_slice(array_filter($byRev, fn($r) => $r['revenue'] > 0), 0, 12)), 'money') ?></div>
</div>
<div class="card"><div class="table-wrap"><table class="t cards"><thead><tr><th><?= e(report_dimensions()[$dim]) ?></th><th class="num">Orders</th><th class="num">Confirmed</th><th class="num">Delivered*</th><th class="num">Returning*</th><th class="num">Received*</th><th class="num">Deliv. in range</th><th class="num">Revenue</th><th class="num">COGS</th><?php if ($dim !== 'product'): ?><th class="num">Fees</th><?php endif; ?><th class="num">Ad spend</th><th class="num">ROAS</th><th class="num" title="Revenue − COGS − courier deductions − ad spend (overheads not deducted)">Order profit</th><?php if ($dim === 'agent'): ?><th class="num">Calls</th><?php endif; ?></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
  <tr><td class="card-title" data-label="<?= e(report_dimensions()[$dim]) ?>"><b><?= e($r['label']) ?></b><?= !empty($r['sku']) ? ' <small class="muted">' . e($r['sku']) . '</small>' : '' ?></td>
    <td class="num" data-label="Orders"><a class="cell-link" href="<?= e($dlink($r)) ?>"><?= $r['orders'] ?></a></td>
    <td class="num" data-label="Confirmed"><a class="cell-link" href="<?= e($dlink($r, ['ever' => 'confirmed'])) ?>"><?= $r['confirmed'] ?></a> <small class="muted"><?= $r['confirmation_rate'] !== null ? $r['confirmation_rate'] . '%' : '' ?></small></td>
    <td class="num" data-label="Delivered*"><a class="cell-link" href="<?= e($dlink($r, ['stage' => 'delivered'])) ?>"><?= $r['delivered_c'] ?></a> <small class="muted"><?= $r['delivery_rate'] !== null ? $r['delivery_rate'] . '%' : '' ?></small></td>
    <td class="num" data-label="Returning*"><a class="cell-link" href="<?= e($dlink($r, ['stage' => 'rto'])) ?>"><?= (int)($r['rto'] ?? 0) ?></a></td>
    <td class="num" data-label="Received*"><a class="cell-link" href="<?= e($dlink($r, ['stage' => 'returned'])) ?>"><?= $r['returned'] ?></a> <small class="muted"><?= $r['return_rate'] !== null ? $r['return_rate'] . '%' : '' ?></small></td>
    <td class="num" data-label="Deliv. in range"><a class="cell-link" href="<?= e($dlink($r, ['stage' => 'delivered', 'dfield' => 'delivered'])) ?>"><?= $r['delivered'] ?></a></td>
    <td class="num" data-label="Revenue"><?= $m($r['revenue']) ?></td><td class="num" data-label="COGS"><?= $m($r['cogs']) ?></td><?php if ($dim !== 'product'): ?><td class="num" data-label="Fees"><?= $m($r['fees']) ?></td><?php endif; ?>
    <td class="num" data-label="Ad spend"><?= $r['ads'] > 0 ? $m($r['ads']) : '—' ?></td><td class="num" data-label="ROAS"><?= $r['roas'] !== null ? $r['roas'] . '×' : '—' ?></td>
    <td class="num <?= $r['profit'] >= 0 ? 'pos' : 'neg' ?>" data-label="Profit"><?= $m($r['profit']) ?></td><?php if ($dim === 'agent'): ?><td class="num" data-label="Calls"><?= (int)$r['calls'] ?></td><?php endif; ?></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="13" class="empty">No data for this period.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="muted" style="font-size:.8rem">* Cohort: orders created in the range and their current outcome (rates vs. shipped). Revenue, COGS and fees are for orders delivered in the range. Profit = revenue − COGS − courier fees − attributed ad spend<?= in_array($dim, ['source', 'product', 'store', 'campaign'], true) ? ' (ads attributed by the expense\'s ' . ($dim === 'source' ? 'platform' : $dim) . ')' : ' (no ad attribution for this breakdown)' ?>.</p></div>
<?php endif;
view('raw', ['html' => ob_get_clean(), 'title' => 'Reports']);
