<?php
require_perm('orders.view');
require_once APP_DIR . '/views/_kpi.php';
$dr = date_range();
$fin = can('finance.totals');
$store = selected_store();
$F = rep_filters();
$cur = report_kpis($F);
$prev = $dr['compare'] ? report_kpis(array_merge($F, ['from' => $dr['prev_from'], 'to' => $dr['prev_to']])) : null;
$daily = report_daily($F);
$funnel = status_funnel($F);
$cur_code = rep_currency($F);
$k = $cur['kpi']; $pl = $cur['pnl'];
$pk = $prev['kpi'] ?? null; $pp = $prev['pnl'] ?? null;
$couriers = can('settlements.view') ? courier_summary(ws_currency()) : [];
$accounts = can('accounts.view') ? accounts_with_balances() : [];
$recent = can('activity.view') || can('reports.view')
    ? all('SELECT a.*, u.name AS user_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE (a.country_id = ? OR a.country_id IS NULL) ORDER BY a.id DESC LIMIT 10', [current_country_id()])
    : all('SELECT a.*, u.name AS user_name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.user_id = ? ORDER BY a.id DESC LIMIT 10', [current_user()['id']]);
$followUps = orders_search(['stage' => 'lead', 'store' => $store, 'from' => null, 'to' => null], 5, 0, 'old');

/* "Right now" counts (current state, not tied to the period) */
$nowCount = function (string $stage, ?string $olderCol = null, int $days = 0) use ($store): array {
    $p = [];
    $w = orders_where(['stage' => $stage, 'store' => $store], $p);
    if ($olderCol) { $w .= " AND $olderCol < ?"; $p[] = date('Y-m-d H:i:s', time() - $days * 86400); }
    $r = one("SELECT COUNT(*) AS n, MIN(o.created_at) AS oldest FROM orders o JOIN statuses s ON s.id = o.status_id $w", $p);
    return ['n' => (int)$r['n'], 'oldest' => $r['oldest']];
};
$leads = $nowCount('lead');
$leadsOld = $nowCount('lead', 'o.created_at', 1);
$inDelivery = $nowCount('shipped');
$returning = $nowCount('rto');
$stuckConfirmedDays = max(1, (int)setting('stuck_confirmed_days', 2));
$stuckShippedDays = max(1, (int)setting('stuck_shipped_days', 5));
$stuckConfirmed = $nowCount('confirmed', 'o.confirmed_at', $stuckConfirmedDays);
$stuckShipped = $nowCount('shipped', 'o.shipped_at', $stuckShippedDays);
$allTime = ['dfrom' => '2000-01-01', 'dto' => today()];
$codOwed = 0.0; $codOrders = 0; $codOldest = null;
foreach ($couriers as $c) { if (!$c['pending_count']) continue; $codOwed += $c['pending_net']; $codOrders += $c['pending_count']; if ($c['oldest_pending'] && (!$codOldest || $c['oldest_pending'] < $codOldest)) $codOldest = $c['oldest_pending']; }
$codDue = (int)setting('cod_due_days', 7);
$codAge = $codOldest ? (int)floor((time() - strtotime($codOldest)) / 86400) : 0;
$lowStock = can('products.view') ? (int)val('SELECT COUNT(*) FROM products WHERE active = 1 AND stock <= low_stock_at AND country_id = ?', [current_country_id()]) : 0;

$ago = function (?string $dt): string {
    if (!$dt) return '';
    $h = (int)floor((time() - strtotime($dt)) / 3600);
    return $h < 1 ? 'just now' : ($h < 48 ? $h . 'h' : (int)floor($h / 24) . ' days');
};
$actions = [];
if ($leads['n']) $actions[] = ['icon' => '📞', 'title' => $leads['n'] . ' lead' . ($leads['n'] === 1 ? '' : 's') . ' to call', 'sub' => ($leadsOld['n'] ? $leadsOld['n'] . ' waiting over 24h · ' : '') . 'oldest ' . $ago($leads['oldest']), 'href' => url('orders', ['stage' => 'lead', 'sort' => 'old'] + $allTime), 'tone' => $leadsOld['n'] ? 'warn' : ''];
if ($stuckConfirmed['n']) $actions[] = ['icon' => '📦', 'title' => $stuckConfirmed['n'] . ' confirmed, not shipped', 'sub' => 'confirmed more than ' . $stuckConfirmedDays . ' days ago', 'href' => url('orders', ['stage' => 'confirmed', 'dfield' => 'confirmed', 'dfrom' => '2000-01-01', 'dto' => date('Y-m-d', strtotime("-$stuckConfirmedDays days")), 'sort' => 'old']), 'tone' => 'warn'];
if ($stuckShipped['n']) $actions[] = ['icon' => '🚚', 'title' => $stuckShipped['n'] . ' in delivery too long', 'sub' => 'shipped more than ' . $stuckShippedDays . ' days ago – chase the courier', 'href' => url('orders', ['stage' => 'shipped', 'dfield' => 'shipped', 'dfrom' => '2000-01-01', 'dto' => date('Y-m-d', strtotime("-$stuckShippedDays days")), 'sort' => 'old']), 'tone' => 'warn'];
if ($returning['n']) $actions[] = ['icon' => '↩️', 'title' => $returning['n'] . ' Returning / RTO', 'sub' => 'with courier – mark RTO Received when the parcel arrives at the warehouse', 'href' => url('orders', ['stage' => 'rto'] + $allTime), 'tone' => 'warn'];
if ($codOrders) $actions[] = ['icon' => '💰', 'title' => money($codOwed, ws_currency()) . ' COD owed by couriers', 'sub' => $codOrders . ' delivered order' . ($codOrders === 1 ? '' : 's') . ' not settled yet · oldest ' . $codAge . ' days' . ($codAge > $codDue ? ' (overdue)' : ''), 'href' => url('receivables'), 'tone' => $codAge > $codDue ? 'bad' : ''];
if ($lowStock) $actions[] = ['icon' => '⚠️', 'title' => $lowStock . ' product' . ($lowStock === 1 ? '' : 's') . ' low on stock', 'sub' => 'at or below the reorder level', 'href' => url('products', ['show' => 'low']), 'tone' => 'warn'];

$first = explode(' ', current_user()['name'])[0];
$hr = (int)date('G'); // app timezone (config 'timezone', set in bootstrap)
$greet = $hr < 5 ? 'Good evening' : ($hr < 12 ? 'Good morning' : ($hr < 17 ? 'Good afternoon' : 'Good evening'));
$sparkOf = fn(string $key): array => count($daily) > 1 ? array_map(fn($d) => (float)$d[$key], $daily) : []; // series already loaded above (report_daily)
ob_start(); ?>
<div class="page-head dash-head">
  <div class="dash-hello"><p class="dash-eyebrow"><span class="live-dot" aria-hidden="true"></span><?= e(date('l, j F')) ?></p><h1><?= e($greet) ?>, <em class="hello-name"><?= e($first) ?></em></h1><p class="muted"><?= e(ws()['name'] ?? '') ?> · <?= e($dr['label']) ?></p></div>
  <?php if (can('orders.create')): ?><a class="btn btn-primary only-sm" href="<?= e(url('orders/new')) ?>"><?= icon('plus') ?>New order</a><?php endif; ?>
</div>
<?php if (setting('demo_loaded') === '1'): ?><div class="alert alert-warn alert-slim">Demo data is loaded (marked <span class="tag tag-demo">demo</span>). <?php if (can('settings.manage')): ?><a href="<?= e(url('settings', ['tab' => 'data'])) ?>">Remove demo data</a><?php endif; ?></div><?php endif; ?>

<?= render_partial('_filters', ['dr' => $dr, 'showCompare' => true]) ?>

<section class="hero-kpis" aria-label="Key numbers">
  <?= kpi_tile('Orders', number_format($k['orders']), $k['orders'], $pk['orders'] ?? null, drill_url($F), e($dr['label']), false, $sparkOf('orders')) ?>
  <?= kpi_tile('To confirm', number_format($leads['n']), null, null, url('orders', ['stage' => 'lead', 'sort' => 'old'] + $allTime), 'right now') ?>
  <?= kpi_tile('In delivery', number_format($inDelivery['n']), null, null, url('orders', ['stage' => 'shipped'] + $allTime), 'right now') ?>
  <?= kpi_tile('Delivered', number_format($pl['delivered']), $pl['delivered'], $pp['delivered'] ?? null, drill_url($F, ['stage' => 'delivered', 'dfield' => 'delivered']), $k['delivery_rate'] !== null ? $k['delivery_rate'] . '% delivery rate' : e($dr['label']), false, $sparkOf('delivered')) ?>
  <?php if ($fin): ?>
    <?= kpi_tile('Order profit', '<span class="' . ($pl['profit'] >= 0 ? 'pos' : 'neg') . '">' . money($pl['profit'], $cur_code) . '</span>', $pl['profit'], $pp['profit'] ?? null, url('reports'), 'after COGS, ads &amp; courier fees') ?>
  <?php else: ?>
    <?= kpi_tile('Return rate', $k['return_rate'] !== null ? $k['return_rate'] . '%' : '—', $k['return_rate'], $pk['return_rate'] ?? null, drill_url($F, ['stage' => 'returned']), (($k['rto'] ?? 0) + $k['returned']) . ' RTO (' . ($k['rto'] ?? 0) . ' returning · ' . $k['returned'] . ' received)', true) ?>
  <?php endif; ?>
</section>
<?php if ($fin): ?>
<details class="net-line" data-remember="dash-overheads"><summary>Overheads &amp; net after overheads</summary>
  <span>Overheads (salary, rent, misc…) <b><?= money($pl['overheads'], $cur_code) ?></b></span>
  <span>Net after overheads <b class="<?= $pl['net'] >= 0 ? 'pos' : 'neg' ?>"><?= money($pl['net'], $cur_code) ?></b></span>
  <a href="<?= e(url('reports')) ?>">Full P&amp;L →</a>
</details>
<?php endif; ?>

<section class="card action-card" aria-labelledby="h-actions">
  <div class="card-head"><h2 id="h-actions">Action needed</h2><?php if ($actions): ?><span class="pill"><?= count($actions) ?></span><?php endif; ?></div>
  <?php if ($actions): ?><ul class="action-list">
    <?php foreach ($actions as $a): ?><li class="<?= e($a['tone']) ?>"><a href="<?= e($a['href']) ?>"><span class="ai" aria-hidden="true"><?= $a['icon'] ?></span><span class="at"><b><?= $a['title'] ?></b><small><?= e($a['sub']) ?></small></span><span class="go" aria-hidden="true">›</span></a></li><?php endforeach; ?>
  </ul><?php else: ?><p class="all-clear">All clear – nothing is waiting on you. 🎉</p><?php endif; ?>
  <?php if ($followUps['rows']): ?>
  <details class="section inner" data-remember="dash-leads"><summary>Oldest leads waiting for a call</summary>
    <ul class="lead-list"><?php foreach ($followUps['rows'] as $o): ?>
      <li><a href="<?= e(url('orders/view', ['id' => $o['id']])) ?>"><b><?= e($o['customer_name']) ?></b> <small class="muted"><?= e($o['order_no']) ?> · <?= e($ago($o['created_at'])) ?> · <?= (int)$o['calls'] ?> call(s)</small><br><small class="muted"><?= e(items_summary($o['items'])) ?></small></a>
        <a class="btn btn-sm btn-secondary" href="tel:<?= e($o['phone']) ?>"><?= icon('phone') ?>Call</a></li>
    <?php endforeach; ?></ul>
  </details>
  <?php endif; ?>
</section>

<details class="section card" data-remember="dash-trend" open>
  <summary><h2>Trend</h2><span class="muted">orders<?= $fin ? ' &amp; revenue' : '' ?> per day</span></summary>
  <div class="stat-row">
    <?= kpi_tile('Confirmation', $k['confirmation_rate'] !== null ? $k['confirmation_rate'] . '%' : '—', $k['confirmation_rate'], $pk['confirmation_rate'] ?? null, drill_url($F, ['ever' => 'confirmed']), $k['confirmed'] . ' confirmed') ?>
    <?= kpi_tile('Delivery rate', $k['delivery_rate'] !== null ? $k['delivery_rate'] . '%' : '—', $k['delivery_rate'], $pk['delivery_rate'] ?? null, drill_url($F, ['stage' => 'delivered']), $k['delivered'] . ' of ' . $k['shipped'] . ' shipped') ?>
    <?= kpi_tile('Return rate', $k['return_rate'] !== null ? $k['return_rate'] . '%' : '—', $k['return_rate'], $pk['return_rate'] ?? null, drill_url($F, ['stage' => 'returned']), (($k['rto'] ?? 0) + $k['returned']) . ' RTO (' . ($k['rto'] ?? 0) . ' returning · ' . $k['returned'] . ' received)', true) ?>
    <?php if ($fin): ?>
      <?= kpi_tile('Revenue', money($pl['revenue'], $cur_code), $pl['revenue'], $pp['revenue'] ?? null, drill_url($F, ['stage' => 'delivered', 'dfield' => 'delivered']), $pl['delivered'] . ' delivered') ?>
      <?= kpi_tile('AOV', $k['aov'] !== null ? money($k['aov'], $cur_code) : '—', $k['aov'], $pk['aov'] ?? null) ?>
      <?= kpi_tile('ROAS', $k['roas'] !== null ? $k['roas'] . '×' : '—', $k['roas'], $pk['roas'] ?? null, null, 'ads ' . money($pl['ads'], $cur_code)) ?>
    <?php endif; ?>
  </div>
  <?= svg_combo(array_map(fn($d) => ['label' => date('d M', strtotime($d['day'])), 'bar' => $d['orders'], 'line' => $fin ? $d['revenue'] : null,
      'href' => drill_url($F, ['dfrom' => $d['day'], 'dto' => $d['day']]), 'title' => date('D d M', strtotime($d['day'])) . ': ' . $d['orders'] . ' orders' . ($fin ? ', ' . money($d['revenue'], $cur_code) . ' revenue' : '')], $daily),
      'Orders', $fin ? 'Revenue' : '', $fin ? $cur_code : '') ?>
  <p class="muted fine">Tap a day to see its orders.</p>
</details>

<details class="section card" data-remember="dash-funnel">
  <summary><h2>Orders by status</h2><span class="muted">created in <?= e(mb_strtolower($dr['label'])) ?></span></summary>
  <?= svg_hbars(array_map(fn($s) => ['label' => $s['name'], 'value' => $s['n'], 'color' => $s['color'], 'href' => drill_url($F, ['status' => $s['id']])], $funnel)) ?>
</details>

<?php if ($couriers || $accounts): ?>
<details class="section card" data-remember="dash-money">
  <summary><h2>Money</h2><span class="muted"><?= $codOrders ? 'couriers owe ' . money($codOwed, ws_currency()) : 'courier COD &amp; balances' ?></span></summary>
  <div class="grid g2 flat-grid">
  <?php if ($couriers): ?>
    <div><h3>COD owed by couriers</h3>
      <table class="t"><tbody>
      <?php foreach ($couriers as $c): if (!$c['pending_count']) continue; ?>
        <tr><td><a href="<?= e(url('settlements/courier', ['id' => $c['id']])) ?>"><?= e($c['name']) ?></a> <small class="muted"><?= $c['pending_count'] ?> orders</small></td><td class="num"><b><?= money($c['pending_net'], ws_currency()) ?></b></td></tr>
      <?php endforeach; if (!$codOrders): ?><tr><td class="empty" colspan="2">Nothing pending – all settled 🎉</td></tr><?php endif; ?>
      </tbody></table>
      <p><a href="<?= e(url('receivables')) ?>">Open receivables →</a></p>
    </div>
  <?php endif; ?>
  <?php if ($accounts): ?>
    <div><h3>Account balances</h3>
      <table class="t"><tbody>
      <?php $sum = 0; foreach ($accounts as $a): $sum += convert_amount((float)$a['balance'], $a['currency'], ws_currency()); ?>
        <tr><td><a href="<?= e(url('accounts/ledger', ['id' => $a['id']])) ?>"><?= e($a['name']) ?></a></td><td class="num"><b class="<?= $a['balance'] < 0 ? 'neg' : '' ?>"><?= money($a['balance'], $a['currency']) ?></b></td></tr>
      <?php endforeach; ?>
      </tbody><tfoot><tr><td>Total</td><td class="num"><?= money($sum, ws_currency()) ?></td></tr></tfoot></table>
    </div>
  <?php endif; ?>
  </div>
</details>
<?php endif; ?>

<details class="section card" data-remember="dash-activity">
  <summary><h2>Recent activity</h2><?php if (can('activity.view')): ?><span class="muted">last 10</span><?php endif; ?></summary>
  <ul class="timeline">
  <?php foreach ($recent as $a): ?>
    <li><b><?= e($a['user_name'] ?? 'System') ?></b> <?= e(activity_label($a)) ?>
      <?php if ($a['entity'] === 'order' && $a['entity_id']): ?> <a href="<?= e(url('orders/view', ['id' => $a['entity_id']])) ?>">#<?= (int)$a['entity_id'] ?></a><?php endif; ?>
      <br><small class="muted"><?= e(fmt_dt($a['created_at'])) ?></small></li>
  <?php endforeach; if (!$recent): ?><li class="muted">No activity yet.</li><?php endif; ?>
  </ul>
  <?php if (can('activity.view')): ?><p><a href="<?= e(url('activity')) ?>">Full activity log →</a></p><?php endif; ?>
</details>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Dashboard']);
