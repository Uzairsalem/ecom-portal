<?php
require_login();
if (!is_post()) redirect('orders');
$ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
if (!$ids) { flash('error', 'No orders selected.'); redirect_back('orders'); }
// restrict to accessible stores
$p = [];
$p[] = current_country_id();
$allowed = array_map('intval', array_column(all('SELECT o.id FROM orders o WHERE o.id IN (' . implode(',', $ids) . ') AND o.country_id = ?' . store_scope('o.store_id', $p, 0), $p), 'id'));
$action = str_in('action');
$ok = 0; $errs = [];
if ($action === 'status') {
    require_perm('orders.bulk_status');
    $sid = int_in('status_id');
    if (!isset(statuses(true)[$sid])) { flash('error', 'Choose a status.'); redirect_back('orders'); }
    foreach ($allowed as $id) {
        try { order_change_status($id, $sid, 'Bulk update'); $ok++; }
        catch (Throwable $e) { $errs[] = "#$id: " . $e->getMessage(); }
    }
    log_activity('orders.bulk_status', 'order', null, ['count' => $ok, 'to' => statuses()[$sid]['name']]);
    flash('success', "$ok order(s) moved to " . statuses()[$sid]['name'] . '.');
} elseif ($action === 'courier') {
    require_perm('orders.bulk_courier');
    $cid = int_in('courier_id');
    if (!isset(ws_lookup('couriers')[$cid])) { flash('error', 'Choose a courier.'); redirect_back('orders'); }
    foreach ($allowed as $id) {
        $o = one('SELECT o.courier_id, s.stage FROM orders o JOIN statuses s ON s.id = o.status_id WHERE o.id = ?', [$id]);
        if ($o['stage'] === 'delivered' && (int)$o['courier_id'] !== $cid && one("SELECT id FROM cod_collections WHERE order_id = ? AND status = 'settled'", [$id])) { $errs[] = "#$id is already settled"; continue; }
        tx(function () use ($id, $cid) { update('orders', ['courier_id' => $cid, 'courier_fee' => null, 'updated_at' => now()], 'id = ?', [$id]); cod_sync($id); });
        $ok++;
    }
    log_activity('orders.bulk_courier', 'order', null, ['count' => $ok, 'courier' => lookup('couriers')[$cid]['name']]);
    flash('success', "Courier " . lookup('couriers')[$cid]['name'] . " assigned to $ok order(s).");
} elseif ($action === 'delete') {
    require_perm('orders.delete');
    foreach ($allowed as $id) {
        try { order_delete($id); $ok++; }
        catch (ValidationError $e) { $errs[] = "#$id: settled"; }
    }
    log_activity('orders.bulk_delete', 'order', null, ['count' => $ok, 'ids' => array_slice($allowed, 0, 200)]);
    flash('success', "$ok order(s) deleted.");
} else {
    flash('error', 'Unknown action.');
}
if ($errs) flash('warn', 'Skipped: ' . implode('; ', array_slice($errs, 0, 5)));
if (count($allowed) < count($ids)) flash('warn', (count($ids) - count($allowed)) . ' order(s) skipped (no store access).');
redirect_back('orders');
