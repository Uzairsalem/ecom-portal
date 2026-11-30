<?php
declare(strict_types=1);

function stock_types(): array
{
    return ['in' => 'Stock in', 'out' => 'Out (shipped)', 'return' => 'Back (returned)', 'reversal' => 'Back (status reverted)', 'adjust' => 'Adjustment', 'edit' => 'Order edited'];
}

/** Apply a signed stock movement and record it. */
function stock_move(int $productId, string $type, int $qty, ?int $orderId = null, string $note = ''): void
{
    if ($qty === 0) return;
    tx(function () use ($productId, $type, $qty, $orderId, $note) {
        q('UPDATE products SET stock = stock + ? WHERE id = ?', [$qty, $productId]);
        $bal = (int)val('SELECT stock FROM products WHERE id = ?', [$productId]);
        insert('stock_movements', ['product_id' => $productId, 'type' => $type, 'qty' => $qty, 'balance_after' => $bal, 'order_id' => $orderId,
            'note' => $note ?: null, 'user_id' => current_user()['id'] ?? null, 'created_at' => now()]);
    });
}

/** Move stock for all items of an order. $sign -1 = out of warehouse, +1 = back in. */
function order_stock_apply(int $orderId, int $sign, string $type, string $note = ''): void
{
    $no = (string)val('SELECT order_no FROM orders WHERE id = ?', [$orderId]);
    foreach (all('SELECT product_id, qty FROM order_items WHERE order_id = ? AND product_id IS NOT NULL', [$orderId]) as $it) {
        stock_move((int)$it['product_id'], $type, $sign * (int)$it['qty'], $orderId, $note ?: ('Order ' . $no));
    }
}

function stock_adjust(int $productId, int $qty, string $type, string $note): void
{
    if (!in_array($type, ['in', 'adjust'], true)) throw new InvalidArgumentException('Invalid movement type');
    if ($qty === 0) throw new InvalidArgumentException('Quantity cannot be zero.');
    if ($type === 'in' && $qty < 0) throw new InvalidArgumentException('Stock-in quantity must be positive (use adjustment for decreases).');
    stock_move($productId, $type, $qty, null, $note);
    log_activity('stock.' . $type, 'product', $productId, ['qty' => $qty, 'note' => $note]);
}

function product_save(array $d, ?int $id = null): int
{
    $sku = strtoupper(trim((string)($d['sku'] ?? '')));
    $name = trim((string)($d['name'] ?? ''));
    if ($sku === '' || $name === '') throw new InvalidArgumentException('SKU and name are required.');
    if (!preg_match('/^[A-Z0-9._\-]{1,60}$/', $sku)) throw new InvalidArgumentException('SKU may contain only letters, digits, dot, dash and underscore.');
    $cid = $id ? (int)val('SELECT country_id FROM products WHERE id = ?', [$id]) : (int)($d['country_id'] ?? current_country_id());
    $dup = one('SELECT id FROM products WHERE sku = ? AND country_id = ?' . ($id ? ' AND id <> ?' : ''), $id ? [$sku, $cid, $id] : [$sku, $cid]);
    if ($dup) throw new InvalidArgumentException("SKU $sku already exists.");
    $row = ['sku' => $sku, 'name' => $name, 'cost_price' => r2($d['cost_price'] ?? 0), 'sale_price' => r2($d['sale_price'] ?? 0),
        'low_stock_at' => (int)($d['low_stock_at'] ?? 5), 'active' => isset($d['active']) ? (int)(bool)$d['active'] : 1];
    return tx(function () use ($row, $id, $d, $cid) {
        if ($id) {
            update('products', $row, 'id = ?', [$id]);
            log_activity('product.update', 'product', $id, $row);
        } else {
            $row['stock'] = 0;
            $row['country_id'] = $cid;
            $row['created_at'] = now();
            $id = insert('products', $row);
            if (!empty($d['opening_stock'])) stock_move($id, 'in', (int)$d['opening_stock'], null, 'Opening stock');
            log_activity('product.create', 'product', $id, ['sku' => $row['sku']]);
        }
        if (array_key_exists('store_ids', $d)) {
            q('DELETE FROM product_stores WHERE product_id = ?', [$id]);
            foreach (array_unique(array_map('intval', (array)$d['store_ids'])) as $sid) if ($sid && (int)val('SELECT country_id FROM stores WHERE id = ?', [$sid]) === $cid) insert('product_stores', ['product_id' => $id, 'store_id' => $sid]);
        }
        return $id;
    });
}

function product_store_ids(int $pid): array
{
    return array_map('intval', array_column(all('SELECT store_id FROM product_stores WHERE product_id = ?', [$pid]), 'store_id'));
}

/** Products available for a store (a product with no store links is available everywhere). */
function products_for_store(?int $storeId, bool $activeOnly = true): array
{
    $sql = 'SELECT p.* FROM products p WHERE p.country_id = ?' . ($activeOnly ? ' AND p.active = 1' : '');
    $p = [$storeId ? (int)val('SELECT country_id FROM stores WHERE id = ?', [$storeId]) : current_country_id()];
    if ($storeId) {
        $sql .= ' AND (NOT EXISTS (SELECT 1 FROM product_stores ps WHERE ps.product_id = p.id) OR EXISTS (SELECT 1 FROM product_stores ps2 WHERE ps2.product_id = p.id AND ps2.store_id = ?))';
        $p[] = $storeId;
    }
    return all($sql . ' ORDER BY p.name', $p);
}
