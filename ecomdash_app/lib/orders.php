<?php
declare(strict_types=1);

class ValidationError extends RuntimeException
{
    public array $errors;
    public function __construct(array $errors) { $this->errors = $errors; parent::__construct(implode(' ', $errors)); }
}

function statuses(bool $activeOnly = false, ?int $cid = null): array { return ws_config_rows('statuses', $activeOnly, $cid); }
function stages(): array
{
    return ['lead' => 'Lead (new)', 'confirmed' => 'Confirmed', 'shipped' => 'Shipped / in transit', 'delivered' => 'Delivered',
        'rto' => 'Returning / RTO', 'returned' => 'RTO Received', 'cancelled' => 'Cancelled', 'discarded' => 'Discarded'];
}
function status_id_for_stage(string $stage, ?int $cid = null): int
{
    $rows = array_values(array_filter(statuses(false, $cid), fn($s) => $s['stage'] === $stage));
    usort($rows, fn($a, $b) => [(int)$b['is_system'], (int)$b['active'], (int)$a['sort_order']] <=> [(int)$a['is_system'], (int)$a['active'], (int)$b['sort_order']]);
    return (int)($rows[0]['id'] ?? 0);
}
function status_by_name(string $name, ?int $cid = null): ?array
{
    foreach (statuses(false, $cid) as $s) if (mb_strtolower($s['name']) === mb_strtolower(trim($name))) return $s;
    return null;
}

/** Pure calculation: returns [subtotal, tax, total]. */
function order_calc(array $items, float $discount, float $delivery, float $taxRate = 0.0, bool $inclusive = true): array
{
    $sub = 0.0;
    foreach ($items as $it) $sub += r2(max(0, (int)$it['qty']) * (float)$it['unit_price']);
    $sub = r2($sub);
    $base = r2(max(0, $sub - max(0, $discount) + max(0, $delivery)));
    $tax = 0.0;
    $total = $base;
    if ($taxRate > 0) {
        if ($inclusive) { $tax = r2($base * $taxRate / (100 + $taxRate)); }
        else { $tax = r2($base * $taxRate / 100); $total = r2($base + $tax); }
    }
    return [$sub, $tax, $total];
}

/** Validate and normalise order input. Throws ValidationError. */
function order_prepare(array $d, ?array $existing = null): array
{
    $err = [];
    $storeId = (int)($d['store_id'] ?? ($existing['store_id'] ?? 0));
    $store = $storeId ? one('SELECT * FROM stores WHERE id = ?', [$storeId]) : null;
    if (!$store) {
        $store = one('SELECT * FROM stores WHERE active = 1 ORDER BY sort_order, id LIMIT 1');
        $storeId = (int)($store['id'] ?? 0);
    }
    if (!$store) $err[] = 'Create a store first (Settings → Stores).';
    elseif (!user_can_store($storeId)) $err[] = 'You do not have access to this store.';
    $countryId = (int)($store['country_id'] ?? 0) ?: default_country_id(); // a store belongs to exactly one country workspace
    $country = country($countryId);
    if (!$country) $err[] = 'Invalid country.';

    $name = trim((string)($d['customer_name'] ?? ''));
    if ($name === '') $err[] = 'Customer name is required.';
    $phone = normalize_phone($d['phone'] ?? '', $countryId);
    if ($phone === '') $err[] = 'Phone is required.';
    $alt = normalize_phone($d['alt_phone'] ?? '', $countryId);

    $regionId = (int)($d['region_id'] ?? 0);
    $regionName = '';
    if (!$regionId && !empty($d['region'])) {
        $regionId = (int)val('SELECT id FROM regions WHERE country_id = ? AND (LOWER(name) = ? OR LOWER(code) = ?)', [$countryId, mb_strtolower(trim($d['region'])), mb_strtolower(trim($d['region']))]);
    }
    if ($regionId) {
        $r = region($regionId);
        if (!$r || (int)$r['country_id'] !== $countryId) { $err[] = 'Region does not belong to the selected country.'; }
        else $regionName = $r['name'];
    } else {
        $err[] = trim((string)($d['region'] ?? '')) !== '' ? 'Unknown ' . mb_strtolower($country['region_label'] ?? 'region') . " '" . trim($d['region']) . "' for " . ($country['name'] ?? 'this country') . '.' : ($country['region_label'] ?? 'Region') . ' is required.';
    }
    $postal = trim((string)($d['postal_code'] ?? ''));
    if ($country && !empty($country['postal_required']) && $postal === '') $err[] = $country['postal_label'] . ' is required.';

    $pt = (string)($d['payment_type'] ?? 'cod');
    if (!isset(payment_types(false)[$pt])) $err[] = 'Invalid payment type.';

    $items = [];
    foreach ((array)($d['items'] ?? []) as $it) {
        $pid = (int)($it['product_id'] ?? 0);
        $qty = (int)($it['qty'] ?? 0);
        if (!$pid && trim((string)($it['name'] ?? '')) === '') continue;
        if ($qty <= 0) { $err[] = 'Item quantity must be at least 1.'; continue; }
        $p = $pid ? one('SELECT * FROM products WHERE id = ?', [$pid]) : null;
        if ($pid && (!$p || ((int)$p['country_id'] && (int)$p['country_id'] !== $countryId))) { $err[] = 'Unknown product for this country.'; continue; }
        $price = isset($it['unit_price']) && $it['unit_price'] !== '' ? (float)$it['unit_price'] : (float)($p['sale_price'] ?? 0);
        if ($price < 0) { $err[] = 'Price cannot be negative.'; continue; }
        $items[] = ['product_id' => $p ? (int)$p['id'] : null, 'sku' => $p['sku'] ?? null, 'name' => $p['name'] ?? trim((string)$it['name']),
            'qty' => $qty, 'unit_price' => r2($price), 'unit_cost' => r2($p['cost_price'] ?? ($it['unit_cost'] ?? 0)), 'line_total' => r2($qty * $price)];
    }
    if (!$items) $err[] = 'Add at least one item.';
    $statusId = (int)($d['status_id'] ?? 0);
    if ($statusId && !isset(statuses(false, $countryId)[$statusId])) $err[] = 'Invalid status.';
    $courierId = (int)($d['courier_id'] ?? 0) ?: null;
    if ($courierId && (int)(lookup('couriers', false)[$courierId]['country_id'] ?? -1) !== $countryId) $err[] = 'Invalid courier for this country.';
    // per-order delivery fee: blank or equal to the courier's standard fee => NULL (follow the standard)
    $courierFee = array_key_exists('courier_fee', $d) ? $d['courier_fee'] : ($existing['courier_fee'] ?? null);
    if ($courierFee !== null && $courierFee !== '' && (!is_numeric($courierFee) || (float)$courierFee < 0)) $err[] = 'Courier fee must be a positive number.';
    $courierFee = ($courierId && $courierFee !== null && $courierFee !== '' && is_numeric($courierFee)) ? r2((float)$courierFee) : null;
    if ($courierFee !== null && $existing && (int)($existing['courier_id'] ?? 0) !== (int)$courierId && !array_key_exists('courier_fee', $d)) $courierFee = null;
    if ($courierFee !== null && abs($courierFee - (float)(lookup('couriers', false)[$courierId]['default_fee'] ?? -1)) < 0.005) $courierFee = null;
    $sourceId = (int)($d['source_id'] ?? 0) ?: null;
    if ($sourceId && !isset(lookup('sources', false)[$sourceId])) $err[] = 'Invalid source.';
    if ($err) throw new ValidationError(array_values(array_unique($err)));

    $discount = r2(max(0, (float)($d['discount'] ?? 0)));
    $delivery = r2(max(0, (float)($d['delivery_charge'] ?? 0)));
    $taxRate = tax_rate_for($countryId, $regionId);
    [$sub, $tax, $total] = order_calc($items, $discount, $delivery, $taxRate, !empty($country['tax_inclusive']));
    $createdAt = $existing['created_at'] ?? (!empty($d['created_at']) ? date('Y-m-d H:i:s', strtotime((string)$d['created_at'])) : now());
    $currency = $existing['currency'] ?? ($store['currency_code'] ?? base_currency());
    return [
        'row' => [
            'customer_name' => mb_substr($name, 0, 150), 'phone' => $phone, 'alt_phone' => $alt ?: null,
            'store_id' => $storeId, 'country_id' => $countryId, 'region_id' => $regionId, 'region' => $regionName,
            'area' => trim((string)($d['area'] ?? '')) ?: null, 'postal_code' => $postal ?: null,
            'address' => trim((string)($d['address'] ?? '')) ?: null, 'landmark' => trim((string)($d['landmark'] ?? '')) ?: null,
            'currency' => $currency, 'fx_rate' => $existing['fx_rate'] ?? fx_rate($currency, $createdAt), 'tax_rate' => $taxRate,
            'subtotal' => $sub, 'discount' => $discount, 'delivery_charge' => $delivery, 'vat_amount' => $tax, 'total' => $total,
            'payment_type' => $pt, 'source_id' => $sourceId, 'campaign' => trim((string)($d['campaign'] ?? '')) ?: null,
            'courier_id' => $courierId, 'courier_fee' => $courierFee, 'tracking_no' => trim((string)($d['tracking_no'] ?? '')) ?: null,
            'notes' => trim((string)($d['notes'] ?? '')) ?: null,
            'agent_id' => array_key_exists('agent_id', $d) ? ((int)$d['agent_id'] ?: null) : ($existing['agent_id'] ?? (current_user()['id'] ?? null)),
        ],
        'items' => $items,
        'status_id' => $statusId,
        'created_at' => $createdAt,
    ];
}

function order_create(array $d): int
{
    $p = order_prepare($d);
    return tx(function () use ($p, $d) {
        $row = $p['row'];
        $lead = status_id_for_stage('lead', (int)$row['country_id']);
        $row += ['status_id' => $lead, 'created_by' => current_user()['id'] ?? null, 'created_at' => $p['created_at'], 'updated_at' => $p['created_at']];
        $id = insert('orders', $row);
        update('orders', ['order_no' => setting('order_prefix', 'ORD-') . (10000 + $id)], 'id = ?', [$id]);
        foreach ($p['items'] as $it) insert('order_items', $it + ['order_id' => $id]);
        insert('order_status_history', ['order_id' => $id, 'from_status_id' => null, 'to_status_id' => $lead, 'user_id' => current_user()['id'] ?? null,
            'note' => $d['_history_note'] ?? 'Order created', 'created_at' => $p['created_at']]);
        log_activity('order.create', 'order', $id, ['total' => $row['total'], 'phone' => $row['phone']]);
        if ($p['status_id'] && $p['status_id'] !== $lead) order_change_status($id, $p['status_id'], $d['_status_note'] ?? '', $d['_status_at'] ?? null);
        return $id;
    });
}

function order_get(int $id): ?array
{
    $o = one('SELECT o.*, s.name AS status_name, s.stage, s.color AS status_color FROM orders o JOIN statuses s ON s.id = o.status_id WHERE o.id = ?', [$id]);
    if (!$o) return null;
    $o['items'] = all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$id]);
    return $o;
}

function order_update(int $id, array $d): void
{
    $old = order_get($id);
    if (!$old) throw new ValidationError(['Order not found.']);
    $p = order_prepare($d + ['store_id' => $old['store_id']], $old);
    tx(function () use ($id, $old, $p) {
        $row = $p['row'] + ['updated_at' => now()];
        $diff = [];
        foreach ($row as $k => $v) {
            if ($k === 'updated_at' || $k === 'fx_rate') continue;
            if ((string)($old[$k] ?? '') !== (string)($v ?? '') && !(is_numeric($old[$k] ?? null) && is_numeric($v) && (float)$old[$k] === (float)$v)) {
                $diff[$k] = [$old[$k], $v];
            }
        }
        $oldItems = array_map(fn($i) => [$i['product_id'], (int)$i['qty'], (float)$i['unit_price']], $old['items']);
        $newItems = array_map(fn($i) => [$i['product_id'], (int)$i['qty'], (float)$i['unit_price']], $p['items']);
        $itemsChanged = $oldItems != $newItems;
        if ($itemsChanged && $old['stock_deducted']) order_stock_apply($id, +1, 'edit', 'Order ' . $old['order_no'] . ' edited (old items back)');
        update('orders', $row, 'id = ?', [$id]);
        if ($itemsChanged) {
            q('DELETE FROM order_items WHERE order_id = ?', [$id]);
            foreach ($p['items'] as $it) insert('order_items', $it + ['order_id' => $id]);
            if ($old['stock_deducted']) order_stock_apply($id, -1, 'edit', 'Order ' . $old['order_no'] . ' edited (new items out)');
            $diff['items'] = [count($oldItems) . ' line(s)', count($newItems) . ' line(s)'];
        }
        $col = one('SELECT status FROM cod_collections WHERE order_id = ?', [$id]);
        if ($col && $col['status'] === 'settled' && isset($diff['courier_id'])) throw new ValidationError(['This order is already in a courier settlement, so its courier cannot be changed. Reverse the settlement first.']);
        if ($diff) log_activity('order.update', 'order', $id, $diff);
        if ($p['status_id'] && $p['status_id'] !== (int)$old['status_id']) order_change_status($id, $p['status_id']);
        cod_sync($id);   // courier receivable follows courier, total and payment type changes
    });
}

/** Change order status: history, stage timestamps, stock and COD side-effects. */
function order_change_status(int $id, int $statusId, string $note = '', ?string $at = null): void
{
    tx(function () use ($id, $statusId, $note, $at) {
        $o = order_get($id);
        if (!$o) throw new ValidationError(['Order not found.']);
        $st = statuses(false, (int)$o['country_id'])[$statusId] ?? null;
        if (!$st) throw new ValidationError(['Invalid status.']);
        if ((int)$o['status_id'] === $statusId) return;
        $at = $at ?: now();
        $stage = $st['stage'];
        $oldStage = $o['stage'];
        $upd = ['status_id' => $statusId, 'updated_at' => $at];
        $setIfEmpty = function (string $col) use (&$upd, $o, $at) { if (empty($o[$col])) $upd[$col] = $at; };
        switch ($stage) {
            case 'confirmed': $setIfEmpty('confirmed_at'); break;
            case 'shipped': $setIfEmpty('confirmed_at'); $setIfEmpty('shipped_at'); break;
            case 'delivered': $setIfEmpty('confirmed_at'); $setIfEmpty('shipped_at'); $upd['delivered_at'] = $at; break;
            case 'rto': $setIfEmpty('confirmed_at'); $setIfEmpty('shipped_at'); $upd['rto_at'] = $at; break;
            case 'returned': $setIfEmpty('confirmed_at'); $setIfEmpty('shipped_at'); $setIfEmpty('rto_at'); $upd['returned_at'] = $at; break;
            case 'cancelled': case 'discarded': $upd['cancelled_at'] = $at; break;
        }
        if ($oldStage === 'delivered' && $stage !== 'delivered') $upd['delivered_at'] = null;
        if ($oldStage === 'rto' && !in_array($stage, ['rto', 'returned'], true)) $upd['rto_at'] = null;
        if ($oldStage === 'returned' && $stage !== 'returned') $upd['returned_at'] = null;
        // stock: out on shipped/delivered/rto (parcel not in warehouse); back in on returned (received) or any other non-stock-out stage
        $stockOut = ['shipped', 'delivered', 'rto'];
        $deducted = (int)$o['stock_deducted'];
        if (in_array($stage, $stockOut, true) && !$deducted) {
            order_stock_apply($id, -1, 'out');
            $upd['stock_deducted'] = 1;
        } elseif (!in_array($stage, $stockOut, true) && $deducted) {
            order_stock_apply($id, +1, $stage === 'returned' ? 'return' : 'reversal');
            $upd['stock_deducted'] = 0;
        }
        update('orders', $upd, 'id = ?', [$id]);
        insert('order_status_history', ['order_id' => $id, 'from_status_id' => $o['status_id'], 'to_status_id' => $statusId,
            'user_id' => current_user()['id'] ?? null, 'note' => $note !== '' ? mb_substr($note, 0, 255) : null, 'created_at' => $at]);
        // COD
        cod_sync($id);   // Delivered + courier + COD => receivable owed by the courier; any other state removes a pending one
        log_activity('order.status', 'order', $id, ['from' => $o['status_name'], 'to' => $st['name'], 'note' => $note]);
    });
}

/** $force: also reverse the courier settlement batch the order belongs to (other orders in it go back to pending). */
function order_delete(int $id, bool $force = false, bool $log = true): void
{
    tx(function () use ($id, $force, $log) {
        $o = order_get($id);
        if (!$o) return;
        $col = one('SELECT status, batch_id FROM cod_collections WHERE order_id = ?', [$id]);
        if ($col && $col['status'] === 'settled') {
            if (!$force) throw new ValidationError(['This order is part of a courier settlement and cannot be deleted. Change its status instead, or use Data management to force-delete.']);
            settlement_delete((int)$col['batch_id']);
        }
        if ($o['stock_deducted']) order_stock_apply($id, +1, 'reversal', 'Order ' . $o['order_no'] . ' deleted');
        cod_collection_remove($id);
        foreach (['order_items', 'order_status_history', 'call_attempts'] as $t) q("DELETE FROM $t WHERE order_id = ?", [$id]);
        q('DELETE FROM orders WHERE id = ?', [$id]);
        if ($log) log_activity('order.delete', 'order', $id, ['order_no' => $o['order_no'], 'customer' => $o['customer_name'], 'total' => $o['total']]);
    });
}

function order_add_call(int $orderId, string $outcome, string $note = ''): int
{
    if (!isset(call_outcomes()[$outcome])) throw new ValidationError(['Invalid call outcome.']);
    $n = (int)val('SELECT COUNT(*) FROM call_attempts WHERE order_id = ?', [$orderId]) + 1;
    $id = insert('call_attempts', ['order_id' => $orderId, 'attempt_no' => $n, 'outcome' => $outcome, 'note' => mb_substr(trim($note), 0, 500) ?: null,
        'user_id' => current_user()['id'] ?? null, 'created_at' => now()]);
    log_activity('order.call', 'order', $orderId, ['attempt' => $n, 'outcome' => $outcome]);
    return $id;
}

/**
 * Build WHERE for order lists/exports/drill-downs.
 * Filters: q, status, stage, courier, source, store, country, region, agent, product, payment, currency, from, to, dfield
 */
function orders_where(array $f, array &$params): string
{
    $w = ' WHERE 1=1';
    $ws = array_key_exists('ws', $f) ? (int)$f['ws'] : current_country_id();
    if ($ws) { $w .= ' AND o.country_id = ?'; $params[] = $ws; }
    $w .= store_scope('o.store_id', $params, isset($f['store']) ? (int)$f['store'] : null);
    $dfields = ['created' => 'o.created_at', 'confirmed' => 'o.confirmed_at', 'shipped' => 'o.shipped_at', 'delivered' => 'o.delivered_at', 'rto' => 'o.rto_at', 'returned' => 'o.returned_at', 'updated' => 'o.updated_at'];
    $df = $dfields[$f['dfield'] ?? 'created'] ?? 'o.created_at';
    if (!empty($f['from']) && valid_date($f['from'])) { $w .= " AND $df >= ?"; $params[] = $f['from'] . ' 00:00:00'; }
    if (!empty($f['to']) && valid_date($f['to'])) { $w .= " AND $df <= ?"; $params[] = $f['to'] . ' 23:59:59'; }
    if (!empty($f['status'])) {
        $ids = array_filter(array_map('intval', (array)$f['status']));
        if ($ids) $w .= ' AND o.status_id IN (' . implode(',', $ids) . ')';
    }
    if (!empty($f['stage'])) {
        $stg = array_intersect((array)(is_string($f['stage']) ? explode(',', $f['stage']) : $f['stage']), array_keys(stages()));
        if ($stg) { $w .= ' AND s.stage IN (' . implode(',', array_fill(0, count($stg), '?')) . ')'; array_push($params, ...array_values($stg)); }
    }
    if (!empty($f['ever'])) { // ever reached a stage (cohort metrics)
        $map = ['confirmed' => 'o.confirmed_at', 'shipped' => 'o.shipped_at'];
        if (isset($map[$f['ever']])) $w .= ' AND ' . $map[$f['ever']] . ' IS NOT NULL';
    }
    foreach (['courier' => 'o.courier_id', 'source' => 'o.source_id', 'country' => 'o.country_id', 'region' => 'o.region_id', 'agent' => 'o.agent_id'] as $k => $col) {
        if (isset($f[$k]) && $f[$k] !== '' && $f[$k] !== null) {
            if ((string)$f[$k] === 'none') $w .= " AND $col IS NULL";
            elseif ((int)$f[$k]) { $w .= " AND $col = ?"; $params[] = (int)$f[$k]; }
        }
    }
    if (!empty($f['payment'])) { $w .= ' AND o.payment_type = ?'; $params[] = (string)$f['payment']; }
    if (!empty($f['currency'])) { $w .= ' AND o.currency = ?'; $params[] = (string)$f['currency']; }
    if (!empty($f['product'])) { $w .= ' AND EXISTS (SELECT 1 FROM order_items oi WHERE oi.order_id = o.id AND oi.product_id = ?)'; $params[] = (int)$f['product']; }
    if (!empty($f['ids'])) { $ids = array_filter(array_map('intval', (array)$f['ids'])); if ($ids) $w .= ' AND o.id IN (' . implode(',', $ids) . ')'; }
    if (!empty($f['cod']) && $f['cod'] === 'pending') $w .= " AND EXISTS (SELECT 1 FROM cod_collections cc WHERE cc.order_id = o.id AND cc.status = 'pending')";
    if (isset($f['q']) && trim((string)$f['q']) !== '') {
        $qq = trim((string)$f['q']);
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $qq) . '%';
        $digits = preg_replace('/\D+/', '', $qq);
        $w .= ' AND (o.customer_name LIKE ? OR o.order_no LIKE ? OR o.tracking_no LIKE ? OR o.area LIKE ? OR o.campaign LIKE ?';
        array_push($params, $like, $like, $like, $like, $like);
        if (strlen($digits) >= 4) {
            $w .= ' OR o.phone LIKE ? OR o.alt_phone LIKE ?';
            $tail = '%' . ltrim(substr($digits, -9), '0') . '%';
            array_push($params, $tail, $tail);
        }
        $w .= ')';
    }
    return $w;
}

function orders_search(array $f, int $limit = 50, int $offset = 0, string $sort = 'new'): array
{
    $params = [];
    $w = orders_where($f, $params);
    $order = ['new' => 'o.created_at DESC, o.id DESC', 'old' => 'o.created_at ASC, o.id ASC', 'total' => 'o.total DESC', 'updated' => 'o.updated_at DESC'][$sort] ?? 'o.created_at DESC, o.id DESC';
    $total = (int)val("SELECT COUNT(*) FROM orders o JOIN statuses s ON s.id = o.status_id $w", $params);
    $rows = all("SELECT o.*, s.name AS status_name, s.stage, s.color AS status_color, c.name AS courier_name, src.name AS source_name,
        st.name AS store_name, u.name AS agent_name
        FROM orders o JOIN statuses s ON s.id = o.status_id
        LEFT JOIN couriers c ON c.id = o.courier_id LEFT JOIN sources src ON src.id = o.source_id
        LEFT JOIN stores st ON st.id = o.store_id LEFT JOIN users u ON u.id = o.agent_id
        $w ORDER BY $order LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset, $params);
    if ($rows) {
        $ids = implode(',', array_map(fn($r) => (int)$r['id'], $rows));
        $items = [];
        foreach (all("SELECT order_id, name, sku, qty, unit_price FROM order_items WHERE order_id IN ($ids) ORDER BY id") as $it) $items[$it['order_id']][] = $it;
        $calls = [];
        foreach (all("SELECT order_id, COUNT(*) AS n FROM call_attempts WHERE order_id IN ($ids) GROUP BY order_id") as $c) $calls[$c['order_id']] = (int)$c['n'];
        foreach ($rows as &$r) { $r['items'] = $items[$r['id']] ?? []; $r['calls'] = $calls[$r['id']] ?? 0; }
        unset($r);
    }
    return ['total' => $total, 'rows' => $rows];
}

function order_can_access(array $o): bool { return user_can_country((int)$o['country_id']) && user_can_store($o['store_id'] !== null ? (int)$o['store_id'] : null); }

function items_summary(array $items): string
{
    return implode(', ', array_map(fn($i) => $i['qty'] . '× ' . $i['name'], $items));
}
