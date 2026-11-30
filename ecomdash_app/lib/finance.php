<?php
declare(strict_types=1);

function convert_amount(float $amount, string $from, string $to, ?string $date = null): float
{
    if ($from === $to) return r2($amount);
    return r2($amount * fx_rate($from, $date) / fx_rate($to, $date));
}

function account_types(): array { return ['bank' => 'Bank', 'cash' => 'Cash', 'card' => 'Card', 'courier' => 'Courier balance', 'wallet' => 'Wallet / gateway', 'other' => 'Other']; }

function account(int $id): ?array { return one('SELECT * FROM accounts WHERE id = ?', [$id]); }

function courier_account_id(int $courierId): int
{
    $id = (int)val("SELECT id FROM accounts WHERE type = 'courier' AND courier_id = ? ORDER BY id LIMIT 1", [$courierId]);
    if (!$id) {
        $c = one('SELECT name FROM couriers WHERE id = ?', [$courierId]);
        $cc = one('SELECT c.country_id, co.currency_code FROM couriers c LEFT JOIN countries co ON co.id = c.country_id WHERE c.id = ?', [$courierId]);
        $id = insert('accounts', ['country_id' => $cc['country_id'] ?? null, 'name' => ($c['name'] ?? 'Courier') . ' (COD held)', 'type' => 'courier', 'courier_id' => $courierId, 'currency' => $cc['currency_code'] ?? base_currency(),
            'opening_balance' => 0, 'active' => 1, 'created_at' => now()]);
    }
    return $id;
}

/** Add a ledger entry; $amount is in $currency and converted to the account currency. */
function ledger_add(int $accountId, float $amount, string $type, string $desc, ?string $refType = null, ?int $refId = null, ?string $date = null, ?string $currency = null): int
{
    $acc = account($accountId);
    if (!$acc) throw new ValidationError(['Account not found.']);
    $date = $date ?: today();
    if ($currency && $currency !== $acc['currency']) $amount = convert_amount($amount, $currency, $acc['currency'], $date);
    return insert('ledger_entries', ['account_id' => $accountId, 'entry_date' => substr($date, 0, 10), 'amount' => r2($amount), 'type' => $type,
        'ref_type' => $refType, 'ref_id' => $refId, 'description' => mb_substr($desc, 0, 255), 'user_id' => current_user()['id'] ?? null, 'created_at' => now()]);
}
function ledger_remove(string $refType, int $refId): void { q('DELETE FROM ledger_entries WHERE ref_type = ? AND ref_id = ?', [$refType, $refId]); }

function account_balance(int $id, ?string $upto = null): float
{
    $acc = account($id);
    $p = [$id];
    $w = '';
    if ($upto) { $w = ' AND entry_date <= ?'; $p[] = $upto; }
    return r2((float)($acc['opening_balance'] ?? 0) + (float)val("SELECT COALESCE(SUM(amount),0) FROM ledger_entries WHERE account_id = ?$w", $p));
}

function accounts_with_balances(bool $activeOnly = true, ?int $cid = null): array
{
    $cid = $cid ?? current_country_id();
    $rows = all('SELECT a.*, (SELECT COALESCE(SUM(amount),0) FROM ledger_entries l WHERE l.account_id = a.id) AS moved FROM accounts a WHERE a.country_id = ' . (int)$cid
        . ($activeOnly ? ' AND a.active = 1' : '') . ' ORDER BY CASE a.type WHEN \'bank\' THEN 1 WHEN \'cash\' THEN 2 WHEN \'card\' THEN 3 WHEN \'wallet\' THEN 4 WHEN \'courier\' THEN 5 ELSE 6 END, a.name');
    foreach ($rows as &$r) {
        $r['balance'] = r2((float)$r['opening_balance'] + (float)$r['moved']);
        $r['balance_base'] = to_base($r['balance'], $r['currency']);
    }
    return $rows;
}

/** Ledger with running balance. */
function account_ledger(int $id, ?string $from = null, ?string $to = null): array
{
    $acc = account($id);
    $opening = (float)$acc['opening_balance'];
    if ($from) $opening += (float)val('SELECT COALESCE(SUM(amount),0) FROM ledger_entries WHERE account_id = ? AND entry_date < ?', [$id, $from]);
    $p = [$id]; $w = '';
    if ($from) { $w .= ' AND l.entry_date >= ?'; $p[] = $from; }
    if ($to) { $w .= ' AND l.entry_date <= ?'; $p[] = $to; }
    $rows = all("SELECT l.*, u.name AS user_name FROM ledger_entries l LEFT JOIN users u ON u.id = l.user_id WHERE l.account_id = ?$w ORDER BY l.entry_date, l.id", $p);
    $bal = $opening;
    foreach ($rows as &$r) { $bal = r2($bal + (float)$r['amount']); $r['running'] = $bal; }
    return ['opening' => r2($opening), 'rows' => $rows, 'closing' => r2($bal)];
}

function transfer_create(int $from, int $to, float $amount, string $date, string $note = '', ?float $toAmount = null): int
{
    if ($from === $to) throw new ValidationError(['Choose two different accounts.']);
    if ($amount <= 0) throw new ValidationError(['Amount must be greater than zero.']);
    $a = account($from); $b = account($to);
    if (!$a || !$b) throw new ValidationError(['Account not found.']);
    if ((int)$a['country_id'] !== (int)$b['country_id']) throw new ValidationError(['Transfers must stay within one country workspace.']);
    if (!valid_date($date)) throw new ValidationError(['Invalid date.']);
    $toAmount = $toAmount && $toAmount > 0 ? $toAmount : convert_amount($amount, $a['currency'], $b['currency'], $date);
    return tx(function () use ($a, $b, $amount, $toAmount, $date, $note) {
        $id = insert('transfers', ['from_account_id' => $a['id'], 'to_account_id' => $b['id'], 'amount' => r2($amount), 'to_amount' => r2($toAmount),
            'transfer_date' => $date, 'note' => $note ?: null, 'user_id' => current_user()['id'] ?? null, 'created_at' => now()]);
        insert('ledger_entries', ['account_id' => $a['id'], 'entry_date' => $date, 'amount' => -r2($amount), 'type' => 'transfer_out', 'ref_type' => 'transfer', 'ref_id' => $id,
            'description' => 'Transfer to ' . $b['name'] . ($note ? " – $note" : ''), 'user_id' => current_user()['id'] ?? null, 'created_at' => now()]);
        insert('ledger_entries', ['account_id' => $b['id'], 'entry_date' => $date, 'amount' => r2($toAmount), 'type' => 'transfer_in', 'ref_type' => 'transfer', 'ref_id' => $id,
            'description' => 'Transfer from ' . $a['name'] . ($note ? " – $note" : ''), 'user_id' => current_user()['id'] ?? null, 'created_at' => now()]);
        log_activity('transfer.create', 'transfer', $id, ['from' => $a['name'], 'to' => $b['name'], 'amount' => $amount]);
        return $id;
    });
}

/* ---------------- COD collections & settlements ---------------- */

function courier_fee_for(array $courier, float $orderTotal): float
{
    return r2((float)$courier['default_fee'] + $orderTotal * (float)$courier['cod_fee_percent'] / 100);
}

/*
 * Courier receivable = one cod_collections row per order (unique index on order_id).
 * Couriers deduct their charges from the COD they collect and remit the NET, so each row holds
 *   amount_collected = COD the courier collected (order total for COD orders, 0 for prepaid)
 *   courier_fee      = what the courier deducts (delivery fee + COD commission %, or the return fee)
 * and the courier owes amount_collected − courier_fee.
 *   kind 'delivery': order Delivered with a courier (COD, or prepaid with a delivery fee to deduct)
 *   kind 'return'  : order Returning/RTO or RTO Received with a courier return fee (created on Returning so the fee is tracked before warehouse receipt)
 * cod_sync() is the single place that reconciles that row with the order; every status/courier/amount change calls it.
 */

/** Delivery fee for this order: the per-order override if set, else the courier's standard fee. */
function order_delivery_fee(array $o, array $c): float
{
    return r2(isset($o['courier_fee']) && $o['courier_fee'] !== null && $o['courier_fee'] !== '' ? (float)$o['courier_fee'] : (float)$c['default_fee']);
}

/** What the row for this order should look like, or null when the courier owes/charges nothing for it. */
function cod_expected(array $o, ?array $c): ?array
{
    if (!$c || empty($o['courier_id'])) return null;
    $isCod = in_array($o['payment_type'], cod_payment_codes(), true);
    if (($o['stage'] ?? '') === 'delivered') {
        $amount = $isCod ? r2((float)$o['total']) : 0.0;
        $fee = r2(order_delivery_fee($o, $c) + ($isCod ? $amount * (float)$c['cod_fee_percent'] / 100 : 0));
        if ($amount <= 0 && $fee <= 0) return null;
        return ['kind' => 'delivery', 'amount' => $amount, 'fee' => $fee, 'date' => substr((string)($o['delivered_at'] ?: now()), 0, 10)];
    }
    // Prefer fee on Returning/RTO (courier already charging); keep through RTO Received. One row per order (no double-create).
    if (in_array($o['stage'] ?? '', ['rto', 'returned'], true) && (float)$c['return_fee'] > 0) {
        $when = $o['rto_at'] ?: ($o['returned_at'] ?: now());
        return ['kind' => 'return', 'amount' => 0.0, 'fee' => r2((float)$c['return_fee']), 'date' => substr((string)$when, 0, 10)];
    }
    return null;
}

/** Backwards-compatible: true when a Delivered COD order with a courier should be owed by that courier. */
function cod_wanted(array $o): bool
{
    return ($o['stage'] ?? '') === 'delivered' && !empty($o['courier_id']) && in_array($o['payment_type'], cod_payment_codes(), true);
}

function cod_ledger_post(int $colId, int $courierId, float $amount, string $orderNo, string $date, string $currency): void
{
    ledger_remove('cod', $colId);
    if (abs($amount) >= 0.005) ledger_add(courier_account_id($courierId), $amount, 'cod_collected', 'COD collected ' . $orderNo, 'cod', $colId, $date, $currency);
}

/**
 * Create / adjust / remove the order's courier receivable so it matches the order. Idempotent.
 * Settled rows are never changed (the money is already remitted); reversing the settlement makes them pending and re-syncs.
 * Returns: created | updated | removed | settled | unchanged | none
 */
function cod_sync(int $orderId): string
{
    return tx(function () use ($orderId) {
        $o = one('SELECT o.*, s.stage FROM orders o JOIN statuses s ON s.id = o.status_id WHERE o.id = ?', [$orderId]);
        $col = one('SELECT * FROM cod_collections WHERE order_id = ?', [$orderId]);
        if ($col && $col['status'] === 'settled') return 'settled';
        $c = $o && $o['courier_id'] ? one('SELECT * FROM couriers WHERE id = ?', [$o['courier_id']]) : null;
        $x = $o ? cod_expected($o, $c) : null;
        if ($col && (!$x || ($col['kind'] ?? 'delivery') !== $x['kind'])) {
            ledger_remove('cod', (int)$col['id']);
            q('DELETE FROM cod_collections WHERE id = ?', [$col['id']]);
            if (!$x) return 'removed';
            $col = null;
        }
        if (!$x) return 'none';
        if (!$col) {
            $id = insert('cod_collections', ['order_id' => $orderId, 'courier_id' => $o['courier_id'], 'kind' => $x['kind'], 'amount_collected' => $x['amount'],
                'courier_fee' => $x['fee'], 'status' => 'pending', 'delivered_date' => $x['date'], 'created_at' => now()]);
            cod_ledger_post($id, (int)$o['courier_id'], $x['amount'], (string)$o['order_no'], $x['date'], (string)$o['currency']);
            return 'created';
        }
        $locked = !empty($col['amount_locked']);
        $courierChanged = (int)$col['courier_id'] !== (int)$o['courier_id'];
        $amountChanged = !$locked && abs((float)$col['amount_collected'] - $x['amount']) >= 0.005;
        // the fee follows the order when something that drives it changed, or the order carries an explicit fee
        $feeDriven = $courierChanged || $amountChanged || ($o['courier_fee'] !== null && $x['kind'] === 'delivery');
        $feeChanged = !$locked && $feeDriven && abs((float)$col['courier_fee'] - $x['fee']) >= 0.005;
        if (!$courierChanged && !$amountChanged && !$feeChanged) return 'unchanged';
        $amount = $amountChanged ? $x['amount'] : (float)$col['amount_collected'];
        $fee = ($feeChanged || ($courierChanged && !$locked)) ? $x['fee'] : (float)$col['courier_fee'];
        update('cod_collections', ['courier_id' => $o['courier_id'], 'amount_collected' => r2($amount), 'courier_fee' => r2($fee)], 'id = ?', [$col['id']]);
        cod_ledger_post((int)$col['id'], (int)$o['courier_id'], $amount, (string)$o['order_no'], (string)$col['delivered_date'], (string)$o['currency']);
        return 'updated';
    });
}

/** Backwards-compatible wrappers. */
function cod_collection_create(int $orderId, ?string $at = null): ?int
{
    cod_sync($orderId);
    $id = val("SELECT id FROM cod_collections WHERE order_id = ?", [$orderId]);
    return $id ? (int)$id : null;
}

function cod_collection_remove(int $orderId): void
{
    $c = one('SELECT * FROM cod_collections WHERE order_id = ?', [$orderId]);
    if (!$c || $c['status'] !== 'pending') return;
    ledger_remove('cod', (int)$c['id']);
    q('DELETE FROM cod_collections WHERE id = ?', [$c['id']]);
}

/** Manual correction of a pending receivable (e.g. courier collected a different amount). Locks the amount against auto-sync. */
function cod_collection_update(int $id, float $collected, float $fee): void
{
    $c = one('SELECT cc.*, o.currency, o.order_no FROM cod_collections cc JOIN orders o ON o.id = cc.order_id WHERE cc.id = ?', [$id]);
    if (!$c) throw new ValidationError(['Collection not found.']);
    if ($c['status'] !== 'pending') throw new ValidationError(['Settled collections cannot be edited.']);
    if ($collected < 0 || $fee < 0) throw new ValidationError(['Amounts cannot be negative.']);
    tx(function () use ($c, $collected, $fee) {
        update('cod_collections', ['amount_collected' => r2($collected), 'courier_fee' => r2($fee), 'amount_locked' => 1], 'id = ?', [$c['id']]);
        ledger_remove('cod', (int)$c['id']);
        ledger_add(courier_account_id((int)$c['courier_id']), $collected, 'cod_collected', 'COD collected ' . $c['order_no'], 'cod', (int)$c['id'], $c['delivered_date'], $c['currency']);
        log_activity('cod.update', 'cod', (int)$c['id'], ['collected' => $collected, 'fee' => $fee]);
    });
}

/**
 * Migration/backfill: bring every order's courier receivable in line with the order. Safe on real data:
 * only touches orders that are out of sync, never settled rows, never order data. Returns counts per action.
 */
function cod_backfill(?int $countryId = null): array
{
    $cw = $countryId ? ' AND o.country_id = ' . (int)$countryId : '';
    // candidates: delivered/returned orders with a courier but no row, and every pending row (cod_sync leaves correct ones untouched)
    $ids = array_map('intval', array_column(all("SELECT o.id FROM orders o JOIN statuses s ON s.id = o.status_id
        LEFT JOIN cod_collections cc ON cc.order_id = o.id
        WHERE ((cc.id IS NULL AND s.stage IN ('delivered', 'rto', 'returned') AND o.courier_id IS NOT NULL) OR cc.status = 'pending')$cw"), 'id'));
    // orphans: pending receivables whose order is gone
    $orphans = array_map('intval', array_column(all("SELECT cc.id FROM cod_collections cc LEFT JOIN orders o ON o.id = cc.order_id WHERE o.id IS NULL AND cc.status = 'pending'"), 'id'));
    $n = ['created' => 0, 'updated' => 0, 'removed' => 0];
    foreach ($ids as $id) { $r = cod_sync($id); if (isset($n[$r])) $n[$r]++; }
    foreach ($orphans as $cid) { ledger_remove('cod', $cid); q('DELETE FROM cod_collections WHERE id = ?', [$cid]); $n['removed']++; }
    if (array_sum($n)) log_activity('cod.backfill', 'cod', null, $n);
    return $n;
}

/** Per-courier summary of pending/settled amounts, in base currency (or native when $currency given). */
function courier_summary(?string $currency = null, ?int $cid = null): array
{
    $cid = $cid ?? current_country_id();
    $p = [];
    $cw = '';
    if ($currency) { $cw = ' AND o.currency = ?'; $p[] = $currency; }
    $scope = store_scope('o.store_id', $p);
    $fx = $currency ? '1' : 'o.fx_rate';
    $rows = all("SELECT c.id, c.name, c.active,
        SUM(CASE WHEN cc.status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
        COALESCE(SUM(CASE WHEN cc.status = 'pending' THEN cc.amount_collected * $fx ELSE 0 END),0) AS pending_gross,
        COALESCE(SUM(CASE WHEN cc.status = 'pending' THEN cc.courier_fee * $fx ELSE 0 END),0) AS pending_fees,
        COALESCE(SUM(CASE WHEN cc.status = 'settled' THEN cc.amount_collected * $fx ELSE 0 END),0) AS settled_gross,
        MIN(CASE WHEN cc.status = 'pending' THEN cc.delivered_date END) AS oldest_pending
        FROM couriers c LEFT JOIN cod_collections cc ON cc.courier_id = c.id LEFT JOIN orders o ON o.id = cc.order_id
        WHERE c.country_id = $cid AND (cc.id IS NULL OR (1=1 $cw $scope)) GROUP BY c.id, c.name, c.active ORDER BY c.name", $p);
    foreach ($rows as &$r) {
        foreach (['pending_gross', 'pending_fees', 'settled_gross'] as $k) $r[$k] = r2($r[$k]);
        $r['pending_net'] = r2($r['pending_gross'] - $r['pending_fees']);
        $r['pending_count'] = (int)$r['pending_count'];
    }
    return $rows;
}

function cod_pending_for(int $courierId): array
{
    $p = [$courierId];
    $scope = store_scope('o.store_id', $p);
    return all("SELECT cc.*, o.order_no, o.customer_name, o.phone, o.tracking_no, o.total, o.currency, o.region
        FROM cod_collections cc JOIN orders o ON o.id = cc.order_id WHERE cc.courier_id = ? AND cc.status = 'pending' $scope ORDER BY cc.delivered_date, cc.id", $p);
}

/**
 * Create a settlement batch for pending collections.
 * $overrides: [collection_id => ['collected' => x, 'fee' => y]] to record what the courier actually remitted.
 */
function settlement_create(int $courierId, array $collectionIds, string $date, string $reference, ?int $accountId, string $note = '', array $overrides = [], ?float $received = null): int
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $collectionIds))));
    if (!$ids) throw new ValidationError(['Select at least one delivered order to settle.']);
    if (!valid_date($date)) throw new ValidationError(['Invalid settlement date.']);
    $rows = all('SELECT cc.*, o.currency, o.order_no, o.total AS order_total FROM cod_collections cc JOIN orders o ON o.id = cc.order_id WHERE cc.id IN (' . implode(',', $ids) . ')');
    if (count($rows) !== count($ids)) throw new ValidationError(['Some collections were not found.']);
    $currencies = array_unique(array_column($rows, 'currency'));
    if (count($currencies) > 1) throw new ValidationError(['A settlement batch must contain orders in a single currency.']);
    $cur = $currencies[0];
    foreach ($rows as $r) {
        if ((int)$r['courier_id'] !== $courierId) throw new ValidationError(["Order {$r['order_no']} belongs to another courier."]);
        if ($r['status'] !== 'pending') throw new ValidationError(["Order {$r['order_no']} is already settled."]);
    }
    $acc = $accountId ? account($accountId) : null;
    if ($accountId && !$acc) throw new ValidationError(['Account not found.']);
    return tx(function () use ($rows, $courierId, $date, $reference, $acc, $note, $overrides, $cur, $received) {
        $gross = 0.0; $fees = 0.0;
        foreach ($rows as &$r) {
            if (isset($overrides[$r['id']])) {
                $r['amount_collected'] = r2($overrides[$r['id']]['collected'] ?? $r['amount_collected']);
                $r['courier_fee'] = r2($overrides[$r['id']]['fee'] ?? $r['courier_fee']);
                update('cod_collections', ['amount_collected' => $r['amount_collected'], 'courier_fee' => $r['courier_fee'], 'amount_locked' => abs((float)$r['amount_collected'] - (float)$r['order_total']) >= 0.005 ? 1 : (int)($r['amount_locked'] ?? 0)], 'id = ?', [$r['id']]);
                ledger_remove('cod', (int)$r['id']);
                ledger_add(courier_account_id($courierId), (float)$r['amount_collected'], 'cod_collected', 'COD collected ' . $r['order_no'], 'cod', (int)$r['id'], $r['delivered_date'], $cur);
            }
            $gross += (float)$r['amount_collected'];
            $fees += (float)$r['courier_fee'];
        }
        unset($r);
        $gross = r2($gross); $fees = r2($fees); $net = r2($gross - $fees);
        // reconciliation: the amount the courier actually remitted must equal COD − deductions of the selected lines
        if ($received !== null && abs(r2($received) - $net) > 0.01) {
            throw new ValidationError([sprintf('Amount received (%s) does not match the net of the selected orders (%s = COD %s − deductions %s); difference %s. Fix the COD or deduction lines to match the courier statement, or leave "Amount received" empty.',
                money($received, $cur), money($net, $cur), money($gross, $cur), money($fees, $cur), money(r2($received - $net), $cur))]);
        }
        $bid = insert('settlement_batches', ['courier_id' => $courierId, 'reference' => $reference ?: null, 'settled_date' => $date, 'currency' => $cur,
            'gross' => $gross, 'fees' => $fees, 'net' => $net, 'account_id' => $acc['id'] ?? null, 'order_count' => count($rows), 'note' => $note ?: null,
            'user_id' => current_user()['id'] ?? null, 'created_at' => now()]);
        q("UPDATE cod_collections SET status = 'settled', batch_id = ?, settled_at = ? WHERE id IN (" . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ')', [$bid, $date]);
        $cacc = courier_account_id($courierId);
        $label = 'Settlement #' . $bid . ($reference ? " ($reference)" : '');
        ledger_add($cacc, -$fees, 'courier_fee', 'Courier fees – ' . $label, 'settlement', $bid, $date, $cur);
        ledger_add($cacc, -$net, 'settlement_out', 'Remitted – ' . $label, 'settlement', $bid, $date, $cur);
        if ($acc) ledger_add((int)$acc['id'], $net, 'settlement_in', 'COD ' . $label, 'settlement', $bid, $date, $cur);
        log_activity('settlement.create', 'settlement', $bid, ['courier_id' => $courierId, 'gross' => $gross, 'fees' => $fees, 'net' => $net, 'orders' => count($rows)]);
        return $bid;
    });
}

function settlement_delete(int $batchId): void
{
    tx(function () use ($batchId) {
        $b = one('SELECT * FROM settlement_batches WHERE id = ?', [$batchId]);
        if (!$b) return;
        $orderIds = array_map('intval', array_column(all('SELECT order_id FROM cod_collections WHERE batch_id = ?', [$batchId]), 'order_id'));
        q("UPDATE cod_collections SET status = 'pending', batch_id = NULL, settled_at = NULL WHERE batch_id = ?", [$batchId]);
        ledger_remove('settlement', $batchId);
        q('DELETE FROM settlement_batches WHERE id = ?', [$batchId]);
        foreach ($orderIds as $oid) cod_sync($oid);   // e.g. an order returned after it was settled drops out of receivables
        log_activity('settlement.delete', 'settlement', $batchId, ['gross' => $b['gross'], 'net' => $b['net']]);
    });
}

/* ---------------- Expenses ---------------- */

function expense_categories(bool $activeOnly = true, ?int $cid = null): array { return ws_config_rows('expense_categories', $activeOnly, $cid); }

function expense_save(array $d, ?int $id = null, ?array $file = null): int
{
    $err = [];
    $cat = (int)($d['category_id'] ?? 0);
    if (!isset(expense_categories(false)[$cat])) $err[] = 'Choose a category.';
    $amount = r2($d['amount'] ?? 0);
    if ($amount <= 0) $err[] = 'Amount must be greater than zero.';
    $date = (string)($d['expense_date'] ?? today());
    if (!valid_date($date)) $err[] = 'Invalid date.';
    $cur = (string)($d['currency'] ?? ws_currency());
    if (!one('SELECT id FROM currencies WHERE code = ?', [$cur])) $err[] = 'Invalid currency.';
    $cid = (int)($d['country_id'] ?? 0) ?: current_country_id();
    $accId = (int)($d['account_id'] ?? 0) ?: null;
    if ($accId && (int)(account($accId)['country_id'] ?? -1) !== $cid) $err[] = 'Invalid account for this country.';
    $storeId = (int)($d['store_id'] ?? 0) ?: null;
    if ($storeId && !user_can_store($storeId)) $err[] = 'No access to that store.';
    if ($err) throw new ValidationError($err);
    $row = ['country_id' => $cid, 'category_id' => $cat, 'amount' => $amount, 'currency' => $cur, 'fx_rate' => fx_rate($cur, $date), 'store_id' => $storeId, 'expense_date' => $date,
        'account_id' => $accId, 'source_id' => (int)($d['source_id'] ?? 0) ?: null, 'product_id' => (int)($d['product_id'] ?? 0) ?: null,
        'campaign' => trim((string)($d['campaign'] ?? '')) ?: null, 'note' => trim((string)($d['note'] ?? '')) ?: null];
    if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        [$path, $name] = store_upload($file, 'expenses');
        $row['attachment_path'] = $path;
        $row['attachment_name'] = $name;
    }
    return tx(function () use ($row, $id) {
        if ($id) {
            $old = one('SELECT * FROM expenses WHERE id = ?', [$id]);
            if (!$old) throw new ValidationError(['Expense not found.']);
            if (!empty($row['attachment_path']) && $old['attachment_path']) @unlink(storage_path('uploads/' . $old['attachment_path']));
            update('expenses', $row, 'id = ?', [$id]);
            log_activity('expense.update', 'expense', $id, ['amount' => $row['amount']]);
        } else {
            $row['user_id'] = current_user()['id'] ?? null;
            $row['created_at'] = now();
            $id = insert('expenses', $row);
            log_activity('expense.create', 'expense', $id, ['amount' => $row['amount'], 'category' => expense_categories(false)[$row['category_id']]['name'] ?? '']);
        }
        ledger_remove('expense', $id);
        if ($row['account_id']) {
            $cat = expense_categories(false)[$row['category_id']]['name'] ?? 'Expense';
            ledger_add((int)$row['account_id'], -$row['amount'], 'expense', $cat . ($row['note'] ? ' – ' . $row['note'] : ''), 'expense', $id, $row['expense_date'], $row['currency']);
        }
        return $id;
    });
}

function expense_delete(int $id): void
{
    tx(function () use ($id) {
        $x = one('SELECT * FROM expenses WHERE id = ?', [$id]);
        if (!$x) return;
        ledger_remove('expense', $id);
        if ($x['attachment_path']) @unlink(storage_path('uploads/' . $x['attachment_path']));
        q('DELETE FROM expenses WHERE id = ?', [$id]);
        log_activity('expense.delete', 'expense', $id, ['amount' => $x['amount']]);
    });
}

/** Validates and stores an uploaded file under storage/uploads/<dir>. Returns [relative path, original name]. */
function store_upload(array $file, string $dir, array $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'webp']): array
{
    if (($file['error'] ?? 1) !== UPLOAD_ERR_OK) throw new ValidationError(['File upload failed (code ' . (int)($file['error'] ?? -1) . ').']);
    if ($file['size'] > 8 * 1024 * 1024) throw new ValidationError(['File is larger than 8 MB.']);
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) throw new ValidationError(['File type not allowed. Allowed: ' . implode(', ', $allowed)]);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $okMimes = ['pdf' => ['application/pdf'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'webp' => ['image/webp'], 'svg' => ['image/svg+xml']];
    if (!in_array($mime, $okMimes[$ext] ?? [], true)) throw new ValidationError(['File content does not match its extension.']);
    $sub = $dir . '/' . date('Y/m');
    $abs = storage_path('uploads/' . $sub);
    if (!is_dir($abs)) mkdir($abs, 0775, true);
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $ok = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], "$abs/$name") : rename($file['tmp_name'], "$abs/$name");
    if (!$ok) throw new ValidationError(['Could not save the uploaded file.']);
    return ["$sub/$name", mb_substr(basename((string)$file['name']), 0, 190)];
}

/* ---------------- Receivables ---------------- */

function receivable_save(array $d, ?int $id = null): int
{
    $title = trim((string)($d['title'] ?? ''));
    $amount = r2($d['amount'] ?? 0);
    if ($title === '' || $amount <= 0) throw new ValidationError(['Title and a positive amount are required.']);
    $row = ['title' => $title, 'counterparty' => trim((string)($d['counterparty'] ?? '')) ?: null, 'amount' => $amount,
        'currency' => (string)($d['currency'] ?? ws_currency()), 'due_date' => valid_date($d['due_date'] ?? null) ? $d['due_date'] : null,
        'note' => trim((string)($d['note'] ?? '')) ?: null];
    if ($id) { update('receivables', $row, 'id = ?', [$id]); log_activity('receivable.update', 'receivable', $id); return $id; }
    $row += ['country_id' => current_country_id(), 'status' => 'open', 'user_id' => current_user()['id'] ?? null, 'created_at' => now()];
    $id = insert('receivables', $row);
    log_activity('receivable.create', 'receivable', $id, ['amount' => $amount]);
    return $id;
}

function receivable_receive(int $id, int $accountId, string $date): void
{
    $r = one('SELECT * FROM receivables WHERE id = ?', [$id]);
    if (!$r || $r['status'] !== 'open') throw new ValidationError(['Receivable not open.']);
    if (!valid_date($date)) throw new ValidationError(['Invalid date.']);
    tx(function () use ($r, $accountId, $date) {
        update('receivables', ['status' => 'received', 'received_date' => $date, 'account_id' => $accountId], 'id = ?', [$r['id']]);
        ledger_add($accountId, (float)$r['amount'], 'receivable', 'Received: ' . $r['title'], 'receivable', (int)$r['id'], $date, $r['currency']);
        log_activity('receivable.received', 'receivable', (int)$r['id']);
    });
}

/** Expected payments: open manual receivables + pending courier COD grouped by courier. */
function receivables_list(): array
{
    $out = [];
    $days = (int)setting('cod_due_days', 7);
    $p = [];
    $scope = store_scope('o.store_id', $p);
    foreach (all("SELECT c.id AS courier_id, c.name, o.currency, COUNT(*) AS n, SUM(cc.amount_collected) AS gross, SUM(cc.courier_fee) AS fees,
        SUM(CASE WHEN cc.kind = 'return' THEN cc.courier_fee ELSE 0 END) AS return_fees, SUM(CASE WHEN cc.kind = 'return' THEN 1 ELSE 0 END) AS returns, SUM(cc.amount_collected - cc.courier_fee) AS net, MIN(cc.delivered_date) AS oldest
        FROM cod_collections cc JOIN couriers c ON c.id = cc.courier_id JOIN orders o ON o.id = cc.order_id
        WHERE cc.status = 'pending' AND c.country_id = " . current_country_id() . " $scope GROUP BY c.id, c.name, o.currency ORDER BY oldest", $p) as $r) {
        $out[] = ['kind' => 'cod', 'id' => (int)$r['courier_id'], 'title' => 'COD pending – ' . $r['name'] . ' (' . $r['n'] . ' orders)', 'counterparty' => $r['name'],
            'amount' => r2($r['net']), 'gross' => r2($r['gross']), 'fees' => r2($r['fees']), 'return_fees' => r2($r['return_fees']), 'delivery_fees' => r2($r['fees'] - $r['return_fees']), 'returns' => (int)$r['returns'], 'orders' => (int)$r['n'], 'oldest' => $r['oldest'], 'currency' => $r['currency'], 'due_date' => date('Y-m-d', strtotime($r['oldest'] . " +$days days")), 'status' => 'open'];
    }
    foreach (all("SELECT * FROM receivables WHERE status = 'open' AND country_id = ? ORDER BY due_date", [current_country_id()]) as $r) {
        $out[] = ['kind' => 'manual'] + $r;
    }
    usort($out, fn($a, $b) => strcmp((string)($a['due_date'] ?? '9999'), (string)($b['due_date'] ?? '9999')));
    return $out;
}

/* ---------------- Couriers (delivery partners), per country workspace ---------------- */

/** Create or update a courier in the current workspace. Fees: standard delivery fee, optional return fee and COD commission %. */
function courier_save(array $d, ?int $id = null): int
{
    $spec = settings_spec()['couriers'];
    $existing = $id ? one('SELECT * FROM couriers WHERE id = ?', [$id]) : null;
    if ($id && !$existing) throw new ValidationError(['Courier not found.']);
    $ws = current_country_id();
    if ($existing && (int)$existing['country_id'] !== $ws) throw new ValidationError(['That courier belongs to another country workspace.']);
    if (!array_key_exists('active', $d)) $d['active'] = $existing ? $existing['active'] : 1;
    [$row, $err] = spec_collect($spec, $d, $existing);
    foreach (['default_fee' => 'Standard delivery fee', 'return_fee' => 'Return fee', 'cod_fee_percent' => 'COD commission %'] as $k => $l) if ((float)($row[$k] ?? 0) < 0) $err[] = "$l cannot be negative.";
    if ((float)($row['cod_fee_percent'] ?? 0) > 100) $err[] = 'COD commission % must be between 0 and 100.';
    if (!empty($row['tracking_url']) && !preg_match('#^https?://#i', $row['tracking_url'])) $err[] = 'Tracking URL must start with http:// or https:// (use {tracking} for the number).';
    if (($row['name'] ?? '') !== '' && one('SELECT id FROM couriers WHERE country_id = ? AND LOWER(name) = ?' . ($id ? ' AND id <> ?' : ''), $id ? [$ws, mb_strtolower($row['name']), $id] : [$ws, mb_strtolower($row['name'])]))
        $err[] = 'A courier with this name already exists in this country.';
    if ($err) throw new ValidationError(array_values(array_unique($err)));
    $row['name'] = mb_substr($row['name'], 0, 80);
    if ($id) {
        update('couriers', $row, 'id = ?', [$id]);
        log_activity('courier.update', 'courier', $id, $row);
    } else {
        $id = create_courier($row['name'], (float)$row['default_fee'], (float)$row['cod_fee_percent'], array_diff_key($row, array_flip(['name', 'default_fee', 'cod_fee_percent'])) + ['country_id' => $ws]);
        log_activity('courier.create', 'courier', $id, $row);
    }
    lookup('__reset');
    return $id;
}

/** Delete a courier only when nothing uses it; otherwise tell the user to deactivate it. */
function courier_delete(int $id): void
{
    $c = one('SELECT * FROM couriers WHERE id = ?', [$id]);
    if (!$c) return;
    if ((int)$c['country_id'] !== current_country_id()) throw new ValidationError(['That courier belongs to another country workspace.']);
    $orders = (int)val('SELECT COUNT(*) FROM orders WHERE courier_id = ?', [$id]);
    $batches = (int)val('SELECT COUNT(*) FROM settlement_batches WHERE courier_id = ?', [$id]);
    $cols = (int)val('SELECT COUNT(*) FROM cod_collections WHERE courier_id = ?', [$id]);
    if ($orders || $batches || $cols) throw new ValidationError([$c['name'] . ' is used by ' . $orders . ' order(s)' . ($batches ? " and $batches settlement(s)" : '') . ' and cannot be deleted. Deactivate it instead – it stays on old orders but is hidden when creating new ones.']);
    tx(function () use ($id, $c) {
        foreach (array_column(all("SELECT id FROM accounts WHERE type = 'courier' AND courier_id = ?", [$id]), 'id') as $a) {
            if ((int)val('SELECT COUNT(*) FROM ledger_entries WHERE account_id = ?', [$a])) throw new ValidationError(['The courier balance account has ledger entries; deactivate the courier instead.']);
            q('DELETE FROM accounts WHERE id = ?', [$a]);
        }
        q('DELETE FROM couriers WHERE id = ?', [$id]);
        log_activity('courier.delete', 'courier', $id, ['name' => $c['name']]);
    });
    lookup('__reset');
}

function courier_toggle(int $id): void
{
    $c = one('SELECT * FROM couriers WHERE id = ?', [$id]);
    if (!$c || (int)$c['country_id'] !== current_country_id()) throw new ValidationError(['Courier not found.']);
    update('couriers', ['active' => $c['active'] ? 0 : 1], 'id = ?', [$id]);
    log_activity($c['active'] ? 'courier.deactivate' : 'courier.activate', 'courier', $id, ['name' => $c['name']]);
    lookup('__reset');
}
