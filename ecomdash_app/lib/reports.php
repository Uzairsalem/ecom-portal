<?php
declare(strict_types=1);

/** Report filters from global date range + query string. */
function rep_filters(?array $override = null): array
{
    $dr = date_range();
    // Reports always run inside the current country workspace, in its currency (no conversion).
    $F = ['from' => $dr['from'], 'to' => $dr['to'], 'store' => selected_store(),
        'country' => current_country_id(), 'region' => (int)($_GET['region'] ?? 0), 'currency' => ws_currency()];
    return array_merge($F, $override ?? []);
}

function rep_scope(array $F, array &$p, string $a = 'o'): string
{
    $w = store_scope("$a.store_id", $p, (int)($F['store'] ?? 0));
    if (!empty($F['country'])) { $w .= " AND $a.country_id = ?"; $p[] = (int)$F['country']; }
    if (!empty($F['region'])) { $w .= " AND $a.region_id = ?"; $p[] = (int)$F['region']; }
    if (!empty($F['currency'])) { $w .= " AND $a.currency = ?"; $p[] = $F['currency']; }
    return $w;
}
function rep_fx(array $F, string $a = 'o'): string { return !empty($F['currency']) ? '1' : "$a.fx_rate"; }
/** Currency label that report amounts are in. */
function rep_currency(array $F): string { return $F['currency'] ?: base_currency(); }

function rep_between(string $col, array $F, array &$p): string
{
    $p[] = $F['from'] . ' 00:00:00';
    $p[] = $F['to'] . ' 23:59:59';
    return " AND $col >= ? AND $col <= ?";
}

function rep_expense_scope(array $F, array &$p): string
{
    $w = ' AND e.expense_date >= ? AND e.expense_date <= ?';
    $p[] = $F['from']; $p[] = $F['to'];
    if (!empty($F['store'])) { $w .= ' AND e.store_id = ?'; $p[] = (int)$F['store']; }
    else {
        $ids = user_store_ids();
        if ($ids !== null) $w .= ' AND e.store_id IN (' . implode(',', $ids) . ')';
    }
    if (!empty($F['country'])) { $w .= ' AND e.country_id = ?'; $p[] = (int)$F['country']; }
    if (!empty($F['currency'])) { $w .= ' AND e.currency = ?'; $p[] = $F['currency']; }
    return $w;
}

function report_pnl(array $F): array
{
    $fx = rep_fx($F);
    $p = [];
    $w = rep_scope($F, $p) . rep_between('o.delivered_at', $F, $p);
    $r = one("SELECT COUNT(*) AS n, COALESCE(SUM((o.total - o.vat_amount) * $fx),0) AS revenue, COALESCE(SUM(o.vat_amount * $fx),0) AS vat,
        COALESCE(SUM(o.total * $fx),0) AS gross, COALESCE(SUM(o.delivery_charge * $fx),0) AS delivery_income
        FROM orders o JOIN statuses s ON s.id = o.status_id WHERE s.stage = 'delivered' $w", $p);
    $cogsExpr = !empty($F['currency']) ? 'oi.qty * oi.unit_cost' : 'oi.qty * oi.unit_cost * o.fx_rate'; // unit cost is in the order's (country) currency
    $cogs = (float)val("SELECT COALESCE(SUM($cogsExpr),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN statuses s ON s.id = o.status_id WHERE s.stage = 'delivered' $w", $p);
    $fees = (float)val("SELECT COALESCE(SUM(cc.courier_fee * $fx),0) FROM cod_collections cc JOIN orders o ON o.id = cc.order_id JOIN statuses s ON s.id = o.status_id WHERE s.stage = 'delivered' AND cc.kind = 'delivery' $w", $p);
    $p2 = [];
    $w2 = rep_scope($F, $p2) . rep_between('COALESCE(o.rto_at, o.returned_at)', $F, $p2);
    // return fee (created on Returning/RTO, kept on RTO Received) — dated from rto_at when present
    $returnFees = (float)val("SELECT COALESCE(SUM(COALESCE(cc.courier_fee, c.return_fee) * $fx),0) FROM orders o JOIN statuses s ON s.id = o.status_id JOIN couriers c ON c.id = o.courier_id
        LEFT JOIN cod_collections cc ON cc.order_id = o.id AND cc.kind = 'return' WHERE s.stage IN ('rto', 'returned') $w2", $p2);
    $pe = [];
    $we = rep_expense_scope($F, $pe);
    $efx = !empty($F['currency']) ? '1' : 'e.fx_rate';
    $cats = all("SELECT ec.id, ec.name, ec.code, ec.in_order_profit, COALESCE(SUM(e.amount * $efx),0) AS total FROM expenses e JOIN expense_categories ec ON ec.id = e.category_id
        WHERE 1=1 $we GROUP BY ec.id, ec.name, ec.code, ec.in_order_profit ORDER BY total DESC", $pe);
    $ads = 0.0; $delivery = 0.0; $other = 0.0; $orderCosts = 0.0; $overheads = 0.0;
    foreach ($cats as &$c) {
        $c['total'] = r2($c['total']);
        $c['in_order_profit'] = (int)$c['in_order_profit'];
        if ($c['code'] === 'ads') $ads += $c['total']; elseif ($c['code'] === 'delivery') $delivery += $c['total']; else $other += $c['total'];
        if ($c['in_order_profit']) $orderCosts += $c['total']; else $overheads += $c['total'];
    }
    unset($c);
    $revenue = r2($r['revenue']);
    $gp = r2($revenue - $cogs);
    // Order profit (main figure): delivered revenue − COGS − courier deductions (delivery fee, COD %, return fees) − expenses flagged "include in order profit" (Ads by default)
    $profit = r2($gp - $fees - $returnFees - $orderCosts);
    $net = r2($profit - $overheads);   // after overheads (salary, rent, misc …)
    return ['currency' => rep_currency($F), 'delivered' => (int)$r['n'], 'revenue' => $revenue, 'vat' => r2($r['vat']), 'gross_collected' => r2($r['gross']),
        'cogs' => r2($cogs), 'gross_profit' => $gp, 'courier_fees' => r2($fees), 'return_fees' => r2($returnFees), 'ads' => r2($ads), 'delivery' => r2($delivery),
        'other' => r2($other), 'expenses_total' => r2($ads + $delivery + $other), 'categories' => $cats,
        'order_costs' => r2($orderCosts), 'overheads' => r2($overheads), 'profit' => $profit, 'net' => $net,
        'margin' => $revenue > 0 ? round($profit / $revenue * 100, 1) : null, 'net_margin' => $revenue > 0 ? round($net / $revenue * 100, 1) : null];
}

function report_kpis(array $F): array
{
    $p = [];
    $w = rep_scope($F, $p) . rep_between('o.created_at', $F, $p);
    $c = one("SELECT COUNT(*) AS orders,
        SUM(CASE WHEN o.confirmed_at IS NOT NULL THEN 1 ELSE 0 END) AS confirmed,
        SUM(CASE WHEN o.shipped_at IS NOT NULL THEN 1 ELSE 0 END) AS shipped,
        SUM(CASE WHEN s.stage = 'delivered' THEN 1 ELSE 0 END) AS delivered,
        SUM(CASE WHEN s.stage = 'rto' THEN 1 ELSE 0 END) AS rto,
        SUM(CASE WHEN s.stage = 'returned' THEN 1 ELSE 0 END) AS returned,
        SUM(CASE WHEN s.stage IN ('cancelled','discarded') THEN 1 ELSE 0 END) AS cancelled,
        SUM(CASE WHEN s.stage = 'lead' THEN 1 ELSE 0 END) AS leads
        FROM orders o JOIN statuses s ON s.id = o.status_id WHERE 1=1 $w", $p);
    $c = array_map('intval', $c);
    $c['returning_total'] = $c['rto'] + $c['returned'];
    $pl = report_pnl($F);
    $k = $c + [
        'confirmation_rate' => $c['orders'] ? round($c['confirmed'] / $c['orders'] * 100, 1) : null,
        'delivery_rate' => $c['shipped'] ? round($c['delivered'] / $c['shipped'] * 100, 1) : null,
        'return_rate' => $c['shipped'] ? round($c['returning_total'] / $c['shipped'] * 100, 1) : null,
        'aov' => $pl['delivered'] ? r2($pl['revenue'] / $pl['delivered']) : null,
        'cpo' => $c['orders'] ? r2($pl['ads'] / $c['orders']) : null,
        'cpd' => $pl['delivered'] ? r2($pl['ads'] / $pl['delivered']) : null,
        'roas' => $pl['ads'] > 0 ? round($pl['revenue'] / $pl['ads'], 2) : null,
        'ppo' => $pl['delivered'] ? r2($pl['profit'] / $pl['delivered']) : null,
    ];
    return ['kpi' => $k, 'pnl' => $pl];
}

/** Percentage change helper for compare-to-previous. */
function delta($cur, $prev): ?float
{
    if ($cur === null || $prev === null) return null;
    if ((float)$prev == 0.0) return (float)$cur == 0.0 ? 0.0 : null;
    return round(((float)$cur - (float)$prev) / abs((float)$prev) * 100, 1);
}

function report_daily(array $F): array
{
    $fx = rep_fx($F);
    $days = [];
    foreach (day_list($F['from'], $F['to']) as $d) $days[$d] = ['day' => $d, 'orders' => 0, 'confirmed' => 0, 'delivered' => 0, 'rto' => 0, 'returned' => 0, 'revenue' => 0.0,
        'cogs' => 0.0, 'fees' => 0.0, 'ads' => 0.0, 'order_costs' => 0.0, 'expenses' => 0.0, 'overheads' => 0.0, 'profit' => 0.0, 'net' => 0.0];
    $p = []; $w = rep_scope($F, $p) . rep_between('o.created_at', $F, $p);
    foreach (all("SELECT SUBSTR(o.created_at,1,10) AS d, COUNT(*) AS n, SUM(CASE WHEN o.confirmed_at IS NOT NULL THEN 1 ELSE 0 END) AS c
        FROM orders o WHERE 1=1 $w GROUP BY SUBSTR(o.created_at,1,10)", $p) as $r) {
        if (isset($days[$r['d']])) { $days[$r['d']]['orders'] = (int)$r['n']; $days[$r['d']]['confirmed'] = (int)$r['c']; }
    }
    $p = []; $w = rep_scope($F, $p) . rep_between('o.delivered_at', $F, $p);
    foreach (all("SELECT SUBSTR(o.delivered_at,1,10) AS d, COUNT(*) AS n, SUM((o.total - o.vat_amount) * $fx) AS rev
        FROM orders o JOIN statuses s ON s.id = o.status_id WHERE s.stage = 'delivered' $w GROUP BY SUBSTR(o.delivered_at,1,10)", $p) as $r) {
        if (isset($days[$r['d']])) { $days[$r['d']]['delivered'] = (int)$r['n']; $days[$r['d']]['revenue'] = r2($r['rev']); }
    }
    $cogsExpr = !empty($F['currency']) ? 'oi.qty * oi.unit_cost' : 'oi.qty * oi.unit_cost * o.fx_rate'; // unit cost is in the order's (country) currency
    foreach (all("SELECT SUBSTR(o.delivered_at,1,10) AS d, SUM($cogsExpr) AS v FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN statuses s ON s.id = o.status_id
        WHERE s.stage = 'delivered' $w GROUP BY SUBSTR(o.delivered_at,1,10)", $p) as $r) if (isset($days[$r['d']])) $days[$r['d']]['cogs'] = r2($r['v']);
    foreach (all("SELECT SUBSTR(o.delivered_at,1,10) AS d, SUM(cc.courier_fee * $fx) AS v FROM cod_collections cc JOIN orders o ON o.id = cc.order_id JOIN statuses s ON s.id = o.status_id
        WHERE s.stage = 'delivered' AND cc.kind = 'delivery' $w GROUP BY SUBSTR(o.delivered_at,1,10)", $p) as $r) if (isset($days[$r['d']])) $days[$r['d']]['fees'] = r2($r['v']);
    $p = []; $w = rep_scope($F, $p) . rep_between('COALESCE(o.rto_at, o.returned_at)', $F, $p);
    foreach (all("SELECT SUBSTR(COALESCE(o.rto_at, o.returned_at),1,10) AS d,
        SUM(CASE WHEN s.stage = 'rto' THEN 1 ELSE 0 END) AS rto_n,
        SUM(CASE WHEN s.stage = 'returned' THEN 1 ELSE 0 END) AS ret_n,
        SUM(COALESCE(cc.courier_fee, c.return_fee, 0) * $fx) AS v FROM orders o JOIN statuses s ON s.id = o.status_id
        LEFT JOIN couriers c ON c.id = o.courier_id LEFT JOIN cod_collections cc ON cc.order_id = o.id AND cc.kind = 'return'
        WHERE s.stage IN ('rto', 'returned') $w GROUP BY SUBSTR(COALESCE(o.rto_at, o.returned_at),1,10)", $p) as $r) {
        if (isset($days[$r['d']])) {
            $days[$r['d']]['rto'] = (int)$r['rto_n'];
            $days[$r['d']]['returned'] = (int)$r['ret_n'];
            $days[$r['d']]['fees'] = r2($days[$r['d']]['fees'] + $r['v']);
        }
    }
    $pe = []; $we = rep_expense_scope($F, $pe);
    $efx = !empty($F['currency']) ? '1' : 'e.fx_rate';
    foreach (all("SELECT e.expense_date AS d, SUM(e.amount * $efx) AS v, SUM(CASE WHEN ec.code = 'ads' THEN e.amount * $efx ELSE 0 END) AS ads,
        SUM(CASE WHEN ec.in_order_profit = 1 THEN e.amount * $efx ELSE 0 END) AS oc
        FROM expenses e JOIN expense_categories ec ON ec.id = e.category_id WHERE 1=1 $we GROUP BY e.expense_date", $pe) as $r) {
        $d = substr((string)$r['d'], 0, 10);
        if (isset($days[$d])) { $days[$d]['expenses'] = r2($r['v']); $days[$d]['ads'] = r2($r['ads']); $days[$d]['order_costs'] = r2($r['oc']); $days[$d]['overheads'] = r2($r['v'] - $r['oc']); }
    }
    foreach ($days as &$d) { $d['profit'] = r2($d['revenue'] - $d['cogs'] - $d['fees'] - $d['order_costs']); $d['net'] = r2($d['profit'] - $d['overheads']); }
    return array_values($days);
}

function report_dimensions(): array
{
    return ['product' => 'Product', 'source' => 'Source / platform', 'courier' => 'Courier', 'region' => 'Region / emirate',
        'store' => 'Store', 'agent' => 'Agent', 'payment' => 'Payment type', 'campaign' => 'Campaign'];
}

function report_breakdown(string $dim, array $F): array
{
    $fx = rep_fx($F);
    if ($dim === 'product') return report_by_product($F);
    $map = [
        'source' => ['o.source_id', "COALESCE(src.name, '(none)')", 'LEFT JOIN sources src ON src.id = o.source_id'],
        'courier' => ['o.courier_id', "COALESCE(c.name, '(none)')", 'LEFT JOIN couriers c ON c.id = o.courier_id'],
        'region' => ['o.region_id', "COALESCE(o.region, '(none)')", ''],
        'country' => ['o.country_id', "COALESCE(co.name, '(none)')", 'LEFT JOIN countries co ON co.id = o.country_id'],
        'store' => ['o.store_id', "COALESCE(st.name, '(none)')", 'LEFT JOIN stores st ON st.id = o.store_id'],
        'agent' => ['o.agent_id', "COALESCE(u.name, '(unassigned)')", 'LEFT JOIN users u ON u.id = o.agent_id'],
        'payment' => ['o.payment_type', 'o.payment_type', ''],
        'campaign' => ['o.campaign', "COALESCE(o.campaign, '(none)')", ''],
    ];
    if (!isset($map[$dim])) return [];
    [$key, $label, $join] = $map[$dim];
    $rows = [];
    $p = []; $w = rep_scope($F, $p) . rep_between('o.created_at', $F, $p);
    foreach (all("SELECT $key AS k, MAX($label) AS label, COUNT(*) AS orders,
        SUM(CASE WHEN o.confirmed_at IS NOT NULL THEN 1 ELSE 0 END) AS confirmed,
        SUM(CASE WHEN o.shipped_at IS NOT NULL THEN 1 ELSE 0 END) AS shipped,
        SUM(CASE WHEN s.stage = 'delivered' THEN 1 ELSE 0 END) AS delivered_c,
        SUM(CASE WHEN s.stage = 'rto' THEN 1 ELSE 0 END) AS rto,
        SUM(CASE WHEN s.stage = 'returned' THEN 1 ELSE 0 END) AS returned,
        SUM(CASE WHEN s.stage IN ('cancelled','discarded') THEN 1 ELSE 0 END) AS cancelled
        FROM orders o JOIN statuses s ON s.id = o.status_id $join WHERE 1=1 $w GROUP BY $key", $p) as $r) {
        $rows[(string)$r['k']] = $r + ['delivered' => 0, 'revenue' => 0.0, 'cogs' => 0.0, 'fees' => 0.0, 'ads' => 0.0, 'calls' => 0];
    }
    $p = []; $w = rep_scope($F, $p) . rep_between('o.delivered_at', $F, $p);
    $cogsExpr = !empty($F['currency']) ? 'oi.qty * oi.unit_cost' : 'oi.qty * oi.unit_cost * o.fx_rate'; // unit cost is in the order's (country) currency
    foreach (all("SELECT $key AS k, MAX($label) AS label, COUNT(*) AS n, SUM((o.total - o.vat_amount) * $fx) AS rev,
        SUM((SELECT COALESCE(SUM($cogsExpr),0) FROM order_items oi WHERE oi.order_id = o.id)) AS cogs,
        SUM(COALESCE((SELECT cc.courier_fee FROM cod_collections cc WHERE cc.order_id = o.id AND cc.kind = 'delivery'),0) * $fx) AS fees
        FROM orders o JOIN statuses s ON s.id = o.status_id $join WHERE s.stage = 'delivered' $w GROUP BY $key", $p) as $r) {
        $k = (string)$r['k'];
        if (!isset($rows[$k])) $rows[$k] = ['k' => $r['k'], 'label' => $r['label'], 'orders' => 0, 'confirmed' => 0, 'shipped' => 0, 'delivered_c' => 0, 'rto' => 0, 'returned' => 0, 'cancelled' => 0, 'ads' => 0.0, 'calls' => 0];
        $rows[$k]['delivered'] = (int)$r['n'];
        $rows[$k]['revenue'] = r2($r['rev']);
        $rows[$k]['cogs'] = r2($r['cogs']);
        $rows[$k]['fees'] = r2($r['fees']);
    }
    // return fees the courier deducts for returned orders (by return date), so drill-down order profit matches the P&L
    $p = []; $w = rep_scope($F, $p) . rep_between('COALESCE(o.rto_at, o.returned_at)', $F, $p);
    foreach (all("SELECT $key AS k, MAX($label) AS label, SUM(COALESCE((SELECT cc.courier_fee FROM cod_collections cc WHERE cc.order_id = o.id AND cc.kind = 'return'), (SELECT cr.return_fee FROM couriers cr WHERE cr.id = o.courier_id), 0) * $fx) AS rf
        FROM orders o JOIN statuses s ON s.id = o.status_id $join WHERE s.stage IN ('rto', 'returned') AND o.courier_id IS NOT NULL $w GROUP BY $key", $p) as $r) {
        $k = (string)$r['k'];
        if (!isset($rows[$k]) || !(float)$r['rf']) continue;
        $rows[$k]['fees'] = r2(($rows[$k]['fees'] ?? 0) + $r['rf']);
    }
    // ad spend attribution (+ any other expense category flagged "include in order profit" that carries the same dimension)
    $adCol = ['source' => 'e.source_id', 'store' => 'e.store_id', 'campaign' => 'e.campaign'][$dim] ?? null;
    if ($adCol) {
        $pe = []; $we = rep_expense_scope($F, $pe);
        $efx = !empty($F['currency']) ? '1' : 'e.fx_rate';
        foreach (all("SELECT $adCol AS k, SUM(CASE WHEN ec.code = 'ads' THEN e.amount * $efx ELSE 0 END) AS v, SUM(e.amount * $efx) AS oc FROM expenses e JOIN expense_categories ec ON ec.id = e.category_id
            WHERE (ec.code = 'ads' OR ec.in_order_profit = 1) $we GROUP BY $adCol", $pe) as $r) {
            $k = (string)$r['k'];
            if (!isset($rows[$k])) {
                $lbl = $dim === 'source' ? (lookup('sources', false)[(int)$k]['name'] ?? '(none)') : ($dim === 'store' ? (lookup('stores', false)[(int)$k]['name'] ?? '(none)') : ($k ?: '(none)'));
                $rows[$k] = ['k' => $r['k'], 'label' => $lbl, 'orders' => 0, 'confirmed' => 0, 'shipped' => 0, 'delivered_c' => 0, 'rto' => 0, 'returned' => 0, 'cancelled' => 0, 'delivered' => 0, 'revenue' => 0.0, 'cogs' => 0.0, 'fees' => 0.0, 'calls' => 0];
            }
            $rows[$k]['ads'] = r2($r['v']);
            $rows[$k]['order_costs'] = r2($r['oc']);
        }
    }
    if ($dim === 'agent') {
        $pc = [$F['from'] . ' 00:00:00', $F['to'] . ' 23:59:59'];
        foreach (all('SELECT user_id AS k, COUNT(*) AS n FROM call_attempts WHERE created_at >= ? AND created_at <= ? GROUP BY user_id', $pc) as $r) {
            if (isset($rows[(string)$r['k']])) $rows[(string)$r['k']]['calls'] = (int)$r['n'];
        }
    }
    if ($dim === 'payment') foreach ($rows as &$r) $r['label'] = payment_types(false)[$r['k']] ?? $r['k'];
    unset($r);
    foreach ($rows as &$r) {
        foreach (['orders', 'confirmed', 'shipped', 'delivered_c', 'rto', 'returned', 'cancelled'] as $x) $r[$x] = (int)($r[$x] ?? 0);
        $r['gross_profit'] = r2($r['revenue'] - $r['cogs'] - $r['fees']);
        $r['order_costs'] = r2($r['order_costs'] ?? $r['ads']);
        $r['profit'] = r2($r['gross_profit'] - $r['order_costs']);   // order profit: overheads (salary, rent, misc…) are not deducted
        $r['confirmation_rate'] = $r['orders'] ? round($r['confirmed'] / $r['orders'] * 100, 1) : null;
        $r['delivery_rate'] = $r['shipped'] ? round($r['delivered_c'] / $r['shipped'] * 100, 1) : null;
        $r['return_rate'] = $r['shipped'] ? round((($r['rto'] ?? 0) + $r['returned']) / $r['shipped'] * 100, 1) : null;
        $r['roas'] = $r['ads'] > 0 ? round($r['revenue'] / $r['ads'], 2) : null;
        $r['cpo'] = $r['ads'] > 0 && $r['orders'] ? r2($r['ads'] / $r['orders']) : null;
    }
    unset($r);
    $rows = array_values($rows);
    usort($rows, fn($a, $b) => [$b['orders'], $b['revenue']] <=> [$a['orders'], $a['revenue']]);
    return $rows;
}

function report_by_product(array $F): array
{
    $fx = rep_fx($F);
    $rows = [];
    $p = []; $w = rep_scope($F, $p) . rep_between('o.created_at', $F, $p);
    foreach (all("SELECT oi.product_id AS k, MAX(oi.name) AS label, MAX(oi.sku) AS sku, COUNT(DISTINCT o.id) AS orders, SUM(oi.qty) AS units_ordered,
        COUNT(DISTINCT CASE WHEN o.confirmed_at IS NOT NULL THEN o.id END) AS confirmed,
        COUNT(DISTINCT CASE WHEN o.shipped_at IS NOT NULL THEN o.id END) AS shipped,
        COUNT(DISTINCT CASE WHEN s.stage = 'delivered' THEN o.id END) AS delivered_c,
        COUNT(DISTINCT CASE WHEN s.stage = 'rto' THEN o.id END) AS rto,
        COUNT(DISTINCT CASE WHEN s.stage = 'returned' THEN o.id END) AS returned
        FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN statuses s ON s.id = o.status_id WHERE 1=1 $w GROUP BY oi.product_id", $p) as $r) {
        $rows[(string)$r['k']] = $r + ['cancelled' => 0, 'delivered' => 0, 'units' => 0, 'revenue' => 0.0, 'cogs' => 0.0, 'fees' => 0.0, 'ads' => 0.0, 'calls' => 0];
    }
    $p = []; $w = rep_scope($F, $p) . rep_between('o.delivered_at', $F, $p);
    $cogsExpr = !empty($F['currency']) ? 'oi.qty * oi.unit_cost' : 'oi.qty * oi.unit_cost * o.fx_rate'; // unit cost is in the order's (country) currency
    foreach (all("SELECT oi.product_id AS k, MAX(oi.name) AS label, MAX(oi.sku) AS sku, COUNT(DISTINCT o.id) AS n, SUM(oi.qty) AS units,
        SUM(oi.line_total * $fx) AS rev, SUM($cogsExpr) AS cogs,
        SUM(COALESCE((SELECT cc.courier_fee FROM cod_collections cc WHERE cc.order_id = o.id AND cc.kind = 'delivery'),0) * oi.line_total / COALESCE(NULLIF((SELECT SUM(x.line_total) FROM order_items x WHERE x.order_id = o.id),0),1) * $fx) AS fees
        FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN statuses s ON s.id = o.status_id WHERE s.stage = 'delivered' $w GROUP BY oi.product_id", $p) as $r) {
        $k = (string)$r['k'];
        if (!isset($rows[$k])) $rows[$k] = ['k' => $r['k'], 'label' => $r['label'], 'sku' => $r['sku'], 'orders' => 0, 'units_ordered' => 0, 'confirmed' => 0, 'shipped' => 0, 'delivered_c' => 0, 'rto' => 0, 'returned' => 0, 'cancelled' => 0, 'ads' => 0.0, 'calls' => 0, 'fees' => 0.0];
        $rows[$k]['delivered'] = (int)$r['n'];
        $rows[$k]['units'] = (int)$r['units'];
        $rows[$k]['revenue'] = r2($r['rev']);
        $rows[$k]['cogs'] = r2($r['cogs']);
        $rows[$k]['fees'] = r2($r['fees']);   // courier deductions split across the order's lines by value
    }
    $pe = []; $we = rep_expense_scope($F, $pe);
    $efx = !empty($F['currency']) ? '1' : 'e.fx_rate';
    foreach (all("SELECT e.product_id AS k, SUM(e.amount * $efx) AS v FROM expenses e JOIN expense_categories ec ON ec.id = e.category_id WHERE ec.code = 'ads' AND e.product_id IS NOT NULL $we GROUP BY e.product_id", $pe) as $r) {
        if (isset($rows[(string)$r['k']])) $rows[(string)$r['k']]['ads'] = r2($r['v']);
    }
    foreach ($rows as &$r) {
        foreach (['orders', 'confirmed', 'shipped', 'delivered_c', 'rto', 'returned'] as $x) $r[$x] = (int)($r[$x] ?? 0);
        $r['gross_profit'] = r2($r['revenue'] - $r['cogs'] - $r['fees']);
        $r['profit'] = r2($r['gross_profit'] - $r['ads']);
        $r['confirmation_rate'] = $r['orders'] ? round($r['confirmed'] / $r['orders'] * 100, 1) : null;
        $r['delivery_rate'] = $r['shipped'] ? round($r['delivered_c'] / $r['shipped'] * 100, 1) : null;
        $r['return_rate'] = $r['shipped'] ? round((($r['rto'] ?? 0) + $r['returned']) / $r['shipped'] * 100, 1) : null;
        $r['roas'] = $r['ads'] > 0 ? round($r['revenue'] / $r['ads'], 2) : null;
        $r['cpo'] = $r['ads'] > 0 && $r['orders'] ? r2($r['ads'] / $r['orders']) : null;
    }
    unset($r);
    $rows = array_values($rows);
    usort($rows, fn($a, $b) => [$b['revenue'], $b['orders']] <=> [$a['revenue'], $a['orders']]);
    return $rows;
}

/** Map a breakdown dimension to the order-list filter key. */
function dim_filter_key(string $dim): ?string
{
    return ['product' => 'product', 'source' => 'source', 'courier' => 'courier', 'region' => 'region', 'country' => 'country', 'store' => 'store', 'agent' => 'agent', 'payment' => 'payment', 'campaign' => 'q'][$dim] ?? null;
}

/** URL to the order list for a drill-down (does not change the global date range). */
function drill_url(array $F, array $extra = []): string
{
    $p = ['dfrom' => $extra['dfrom'] ?? $F['from'], 'dto' => $extra['dto'] ?? $F['to']];
    unset($extra['dfrom'], $extra['dto']);
    foreach (['region'] as $k) if (!empty($F[$k]) && !isset($extra[$k])) $p[$k] = $F[$k];
    if (!empty($F['store']) && !isset($extra['store'])) $p['fstore'] = $F['store'];
    if (isset($extra['store'])) { $p['fstore'] = $extra['store']; unset($extra['store']); }
    return url('orders', array_merge($p, $extra));
}

/** Home dashboard numbers for a period. */
function dash_period(string $from, string $to, array $F = []): array
{
    $F = array_merge(['store' => selected_store(), 'country' => current_country_id(), 'region' => 0, 'currency' => ws_currency()], $F, ['from' => $from, 'to' => $to]);
    return report_kpis($F);
}

function status_funnel(array $F): array
{
    $p = [];
    $w = rep_scope($F, $p) . rep_between('o.created_at', $F, $p);
    $counts = [];
    foreach (all("SELECT o.status_id, COUNT(*) AS n FROM orders o WHERE 1=1 $w GROUP BY o.status_id", $p) as $r) $counts[(int)$r['status_id']] = (int)$r['n'];
    $out = [];
    foreach (statuses(false, (int)($F['country'] ?? 0) ?: null) as $s) $out[] = ['id' => (int)$s['id'], 'name' => $s['name'], 'stage' => $s['stage'], 'color' => $s['color'], 'n' => $counts[(int)$s['id']] ?? 0];
    return $out;
}
