<?php
declare(strict_types=1);
/**
 * Deletion with in-use checks and optional cascade.
 * entity_usage() tells what references a record; entity_delete() refuses when in use unless $cascade.
 */

function deletable_entities(): array
{
    return ['stores' => 'store', 'couriers' => 'courier', 'statuses' => 'status', 'sources' => 'source', 'payment_types' => 'payment type',
        'expense_categories' => 'expense category', 'accounts' => 'account', 'currencies' => 'currency', 'countries' => 'country',
        'products' => 'product', 'users' => 'user', 'regions' => 'region'];
}

function cnt(string $sql, array $p = []): int { return (int)val($sql, $p); }

/** [label => count] of records referencing the entity (only non-zero). */
function entity_usage(string $type, int $id): array
{
    $u = [];
    switch ($type) {
        case 'stores': $u = ['orders' => cnt('SELECT COUNT(*) FROM orders WHERE store_id = ?', [$id]), 'expenses' => cnt('SELECT COUNT(*) FROM expenses WHERE store_id = ?', [$id])]; break;
        case 'couriers': $u = ['orders' => cnt('SELECT COUNT(*) FROM orders WHERE courier_id = ?', [$id]), 'COD collections' => cnt('SELECT COUNT(*) FROM cod_collections WHERE courier_id = ?', [$id]),
            'settlement batches' => cnt('SELECT COUNT(*) FROM settlement_batches WHERE courier_id = ?', [$id])]; break;
        case 'statuses': $u = ['orders' => cnt('SELECT COUNT(*) FROM orders WHERE status_id = ?', [$id])]; break;
        case 'sources': $u = ['orders' => cnt('SELECT COUNT(*) FROM orders WHERE source_id = ?', [$id]), 'expenses' => cnt('SELECT COUNT(*) FROM expenses WHERE source_id = ?', [$id])]; break;
        case 'payment_types': $c = val('SELECT code FROM payment_types WHERE id = ?', [$id]); $u = ['orders' => cnt('SELECT COUNT(*) FROM orders WHERE payment_type = ?', [$c])]; break;
        case 'expense_categories': $u = ['expenses' => cnt('SELECT COUNT(*) FROM expenses WHERE category_id = ?', [$id])]; break;
        case 'accounts': $u = ['ledger entries' => cnt('SELECT COUNT(*) FROM ledger_entries WHERE account_id = ?', [$id]), 'expenses' => cnt('SELECT COUNT(*) FROM expenses WHERE account_id = ?', [$id]),
            'transfers' => cnt('SELECT COUNT(*) FROM transfers WHERE from_account_id = ? OR to_account_id = ?', [$id, $id])]; break;
        case 'currencies':
            $c = (string)val('SELECT code FROM currencies WHERE id = ?', [$id]);
            $u = ['base currency' => $c === base_currency() ? 1 : 0, 'countries' => cnt('SELECT COUNT(*) FROM countries WHERE currency_code = ?', [$c]),
                'stores' => cnt('SELECT COUNT(*) FROM stores WHERE currency_code = ?', [$c]), 'orders' => cnt('SELECT COUNT(*) FROM orders WHERE currency = ?', [$c]),
                'accounts' => cnt('SELECT COUNT(*) FROM accounts WHERE currency = ?', [$c])]; break;
        case 'countries': $u = ['orders' => cnt('SELECT COUNT(*) FROM orders WHERE country_id = ?', [$id]), 'stores' => cnt('SELECT COUNT(*) FROM stores WHERE country_id = ?', [$id]),
            'products' => cnt('SELECT COUNT(*) FROM products WHERE country_id = ?', [$id]), 'couriers' => cnt('SELECT COUNT(*) FROM couriers WHERE country_id = ?', [$id]),
            'expenses' => cnt('SELECT COUNT(*) FROM expenses WHERE country_id = ?', [$id]),
            'account entries' => cnt('SELECT COUNT(*) FROM ledger_entries WHERE account_id IN (SELECT id FROM accounts WHERE country_id = ?)', [$id])]; break;
        case 'products': $u = ['order lines' => cnt('SELECT COUNT(*) FROM order_items WHERE product_id = ?', [$id]), 'expenses' => cnt('SELECT COUNT(*) FROM expenses WHERE product_id = ?', [$id]),
            'stock movements' => cnt("SELECT COUNT(*) FROM stock_movements WHERE product_id = ? AND COALESCE(note, '') <> 'Opening stock'", [$id])]; break;
        case 'users': $u = ['orders' => cnt('SELECT COUNT(*) FROM orders WHERE agent_id = ? OR created_by = ?', [$id, $id]), 'expenses' => cnt('SELECT COUNT(*) FROM expenses WHERE user_id = ?', [$id])]; break;
        case 'regions': $u = ['orders' => cnt('SELECT COUNT(*) FROM orders WHERE region_id = ?', [$id])]; break;
    }
    return array_filter($u);
}

function usage_text(array $u): string { return implode(', ', array_map(fn($k, $v) => number_format($v) . ' ' . $k, array_keys($u), $u)); }

/** Guards that cannot be overridden by cascade. */
function entity_delete_guard(string $type, int $id): ?string
{
    if ($type === 'users') {
        if ((int)(current_user()['id'] ?? 0) === $id) return 'You cannot delete your own account.';
        $u = one('SELECT role, active FROM users WHERE id = ?', [$id]);
        if ($u && $u['role'] === 'admin' && cnt("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1 AND id <> ?", [$id]) === 0) return 'This is the last active admin.';
    }
    if ($type === 'countries') {
        if (cnt('SELECT COUNT(*) FROM countries') <= 1) return 'At least one country workspace must remain.';
        if ($id === default_country_id()) return 'This is the default country – choose another default in Settings › General first.';
    }
    if ($type === 'currencies') {
        $u = entity_usage('currencies', $id);
        if ($u) return 'Currency is in use (' . usage_text($u) . ') – deactivate it instead.';
    }
    if ($type === 'statuses') {
        $s = one('SELECT * FROM statuses WHERE id = ?', [$id]);
        if ($s && $s['is_system'] && cnt('SELECT COUNT(*) FROM statuses WHERE stage = ? AND id <> ? AND ' . ($s['country_id'] === null ? 'country_id IS NULL' : 'country_id = ' . (int)$s['country_id']), [$s['stage'], $id]) === 0)
            return 'Built-in statuses cannot be deleted (rename or deactivate instead).';
    }
    if ($type === 'expense_categories' && (int)val('SELECT is_system FROM expense_categories WHERE id = ?', [$id])) return 'Built-in categories cannot be deleted (rename or deactivate instead).';
    return null;
}

function entity_delete(string $type, int $id, bool $cascade = false): void
{
    if (!isset(deletable_entities()[$type])) throw new ValidationError(['Unknown entity.']);
    if ($g = entity_delete_guard($type, $id)) throw new ValidationError([$g]);
    $usage = entity_usage($type, $id);
    if ($usage && !$cascade) throw new ValidationError(['This ' . deletable_entities()[$type] . ' is in use (' . usage_text($usage) . '). Deactivate it, or delete with cascade.']);
    $row = one("SELECT * FROM $type WHERE id = ?", [$id]);
    if (!$row) return;
    tx(function () use ($type, $id, $row, $usage) {
        switch ($type) {
            case 'stores':
                foreach (array_column(all('SELECT id FROM orders WHERE store_id = ?', [$id]), 'id') as $oid) order_delete((int)$oid, true, false);
                q('UPDATE expenses SET store_id = NULL WHERE store_id = ?', [$id]);
                q('DELETE FROM product_stores WHERE store_id = ?', [$id]);
                q('DELETE FROM user_stores WHERE store_id = ?', [$id]);
                if (!empty($row['logo_path'])) @unlink(storage_path('uploads/' . $row['logo_path']));
                break;
            case 'couriers':
                foreach (array_column(all('SELECT id FROM settlement_batches WHERE courier_id = ?', [$id]), 'id') as $b) settlement_delete((int)$b);
                foreach (array_column(all('SELECT order_id FROM cod_collections WHERE courier_id = ?', [$id]), 'order_id') as $oid) cod_collection_remove((int)$oid);
                q('UPDATE orders SET courier_id = NULL WHERE courier_id = ?', [$id]);
                foreach (array_column(all("SELECT id FROM accounts WHERE type = 'courier' AND courier_id = ?", [$id]), 'id') as $a) { q('DELETE FROM ledger_entries WHERE account_id = ?', [$a]); q('DELETE FROM accounts WHERE id = ?', [$a]); }
                break;
            case 'statuses':
                $to = (int)val('SELECT id FROM statuses WHERE stage = ? AND id <> ? ORDER BY is_system DESC, active DESC, sort_order LIMIT 1', [$row['stage'], $id])
                    ?: (int)val("SELECT id FROM statuses WHERE stage = 'lead' AND id <> ? ORDER BY is_system DESC LIMIT 1", [$id]);
                q('UPDATE orders SET status_id = ? WHERE status_id = ?', [$to, $id]);
                break;
            case 'sources':
                q('UPDATE orders SET source_id = NULL WHERE source_id = ?', [$id]);
                q('UPDATE expenses SET source_id = NULL WHERE source_id = ?', [$id]);
                break;
            case 'payment_types': break; // orders keep the payment code as text
            case 'expense_categories':
                foreach (array_column(all('SELECT id FROM expenses WHERE category_id = ?', [$id]), 'id') as $x) expense_delete((int)$x);
                break;
            case 'accounts':
                foreach (all('SELECT id FROM transfers WHERE from_account_id = ? OR to_account_id = ?', [$id, $id]) as $t) { ledger_remove('transfer', (int)$t['id']); q('DELETE FROM transfers WHERE id = ?', [$t['id']]); }
                q('DELETE FROM ledger_entries WHERE account_id = ?', [$id]);
                q('UPDATE expenses SET account_id = NULL WHERE account_id = ?', [$id]);
                q('UPDATE settlement_batches SET account_id = NULL WHERE account_id = ?', [$id]);
                q('UPDATE receivables SET account_id = NULL WHERE account_id = ?', [$id]);
                break;
            case 'products':
                q('UPDATE order_items SET product_id = NULL WHERE product_id = ?', [$id]); // order lines keep SKU/name/price snapshot
                q('UPDATE expenses SET product_id = NULL WHERE product_id = ?', [$id]);
                q('DELETE FROM stock_movements WHERE product_id = ?', [$id]);
                q('DELETE FROM product_stores WHERE product_id = ?', [$id]);
                break;
            case 'users':
                q('UPDATE orders SET agent_id = NULL WHERE agent_id = ?', [$id]);
                q('UPDATE orders SET created_by = NULL WHERE created_by = ?', [$id]);
                foreach (['expenses', 'transfers', 'settlement_batches', 'receivables', 'blacklist', 'stock_movements'] as $t) q("UPDATE $t SET user_id = NULL WHERE user_id = ?", [$id]);
                q('DELETE FROM user_stores WHERE user_id = ?', [$id]);
                q('DELETE FROM user_countries WHERE user_id = ?', [$id]);
                break;
            case 'regions':
                q('UPDATE orders SET region_id = NULL WHERE region_id = ?', [$id]);
                q('DELETE FROM areas WHERE region_id = ?', [$id]);
                break;
            case 'countries':
                country_wipe($id, true);
                break;
        }
        q("DELETE FROM $type WHERE id = ?", [$id]);
        log_activity('delete', $type, $id, ['name' => $row['name'] ?? ($row['code'] ?? ''), 'cascade' => $usage ? usage_text($usage) : null]);
    });
    lookup('__reset');
}

/** Delete every record of a country workspace. $includeConfig also removes stores/couriers/accounts/regions/etc. */
function country_wipe(int $cid, bool $includeConfig = false): array
{
    $n = ['orders' => orders_delete_where(['ws' => $cid])];
    foreach (array_column(all('SELECT id FROM expenses WHERE country_id = ?', [$cid]), 'id') as $x) expense_delete((int)$x);
    q('DELETE FROM receivables WHERE country_id = ?', [$cid]);
    if ($includeConfig) {
        foreach (['couriers', 'stores', 'products', 'accounts'] as $t) foreach (array_column(all("SELECT id FROM $t WHERE country_id = ?", [$cid]), 'id') as $x) {
            if ($t === 'accounts' && !one('SELECT id FROM accounts WHERE id = ?', [$x])) continue;
            entity_delete_raw($t, (int)$x);
        }
        foreach (array_column(all('SELECT id FROM regions WHERE country_id = ?', [$cid]), 'id') as $r) q('DELETE FROM areas WHERE region_id = ?', [$r]);
        q('DELETE FROM regions WHERE country_id = ?', [$cid]);
        q('DELETE FROM statuses WHERE country_id = ?', [$cid]);
        q('DELETE FROM expense_categories WHERE country_id = ?', [$cid]);
        q('DELETE FROM user_countries WHERE country_id = ?', [$cid]);
    }
    return $n;
}

/** Cascade-delete without guards/logging (used inside bigger wipes). */
function entity_delete_raw(string $type, int $id): void
{
    $u = current_user();
    $guardless = ['stores', 'couriers', 'products', 'accounts'];
    if (!in_array($type, $guardless, true)) throw new LogicException('raw delete not allowed for ' . $type);
    entity_delete($type, $id, true);
}

/**
 * Delete orders matching filters: ws (country), store, from/to (created date), demo (bool). Returns number deleted.
 * Settled orders are force-deleted (their settlement batches are reversed).
 */
function orders_delete_where(array $f): int
{
    $w = ' WHERE 1=1'; $p = [];
    if (!empty($f['ws'])) { $w .= ' AND country_id = ?'; $p[] = (int)$f['ws']; }
    if (!empty($f['store'])) { $w .= ' AND store_id = ?'; $p[] = (int)$f['store']; }
    if (!empty($f['from'])) { $w .= ' AND created_at >= ?'; $p[] = $f['from'] . ' 00:00:00'; }
    if (!empty($f['to'])) { $w .= ' AND created_at <= ?'; $p[] = $f['to'] . ' 23:59:59'; }
    if (!empty($f['demo'])) $w .= ' AND is_demo = 1';
    $ids = array_column(all("SELECT id FROM orders $w", $p), 'id');
    foreach ($ids as $id) order_delete((int)$id, true, false);
    return count($ids);
}

function orders_count_where(array $f): int
{
    $w = ' WHERE 1=1'; $p = [];
    if (!empty($f['ws'])) { $w .= ' AND country_id = ?'; $p[] = (int)$f['ws']; }
    if (!empty($f['store'])) { $w .= ' AND store_id = ?'; $p[] = (int)$f['store']; }
    if (!empty($f['from'])) { $w .= ' AND created_at >= ?'; $p[] = $f['from'] . ' 00:00:00'; }
    if (!empty($f['to'])) { $w .= ' AND created_at <= ?'; $p[] = $f['to'] . ' 23:59:59'; }
    return cnt("SELECT COUNT(*) FROM orders $w", $p);
}

/** Per-entity "delete all" for Data management. $cid = 0 → all countries. Returns count. */
function data_delete_all(string $what, int $cid): int
{
    $cw = fn(string $col = 'country_id') => $cid ? " WHERE $col = " . $cid : '';
    $n = 0;
    switch ($what) {
        case 'orders': return orders_delete_where(['ws' => $cid]);
        case 'expenses': foreach (array_column(all('SELECT id FROM expenses' . $cw()), 'id') as $x) { expense_delete((int)$x); $n++; } return $n;
        case 'settlements':
            foreach (array_column(all('SELECT b.id FROM settlement_batches b JOIN couriers c ON c.id = b.courier_id' . ($cid ? ' WHERE c.country_id = ' . $cid : '')), 'id') as $b) { settlement_delete((int)$b); $n++; }
            return $n;
        case 'products': case 'couriers': case 'stores':
            foreach (array_column(all("SELECT id FROM $what" . $cw()), 'id') as $x) { entity_delete($what, (int)$x, true); $n++; } return $n;
        case 'receivables': $n = cnt('SELECT COUNT(*) FROM receivables' . $cw()); q('DELETE FROM receivables' . $cw()); return $n;
        case 'ledger':
            $ids = array_column(all('SELECT id FROM accounts' . $cw()), 'id');
            if (!$ids) return 0;
            $in = implode(',', array_map('intval', $ids));
            $n = cnt("SELECT COUNT(*) FROM ledger_entries WHERE account_id IN ($in) AND ref_type IN ('manual', 'transfer')");
            foreach (all("SELECT id FROM transfers WHERE from_account_id IN ($in)") as $t) { ledger_remove('transfer', (int)$t['id']); q('DELETE FROM transfers WHERE id = ?', [$t['id']]); }
            q("DELETE FROM ledger_entries WHERE account_id IN ($in) AND ref_type = 'manual'");
            return $n;
        case 'blacklist': $n = cnt('SELECT COUNT(*) FROM blacklist'); q('DELETE FROM blacklist'); return $n;
        case 'activity': $n = cnt('SELECT COUNT(*) FROM activity_log'); q('DELETE FROM activity_log'); return $n;
    }
    throw new ValidationError(['Unknown data set.']);
}

function data_sets(): array
{
    return ['orders' => ['Orders', true], 'expenses' => ['Expenses', true], 'settlements' => ['Courier settlement batches (collections go back to pending)', true],
        'products' => ['Products & stock (order lines keep their snapshot)', true], 'couriers' => ['Couriers (+ their COD accounts & settlements)', true],
        'stores' => ['Stores (+ their orders)', true], 'receivables' => ['Manual receivables', true], 'ledger' => ['Manual ledger entries & transfers', true],
        'blacklist' => ['Phone blacklist', false], 'activity' => ['Activity log', false]];
}
