<?php
require_perm('products.view');
$id = int_in('id');
$p = one('SELECT * FROM products WHERE id = ?', [$id]);
if ($p && (int)$p['country_id'] !== current_country_id()) { if (user_can_country((int)$p['country_id'])) current_country_id((int)$p['country_id']); else $p = null; }
if (!$p) render_error(404, 'Product not found.');
if (is_post()) {
    require_perm('stock.adjust');
    try {
        $type = str_in('type');
        $qty = int_in('qty');
        if ($type === 'out_adj') { $type = 'adjust'; $qty = -abs($qty); }
        stock_adjust($id, $qty, $type, str_in('note'));
        flash('success', 'Stock updated.');
    } catch (InvalidArgumentException $e) { flash('error', $e->getMessage()); }
    redirect('products/stock', ['id' => $id]);
}
$moves = all('SELECT m.*, u.name AS user_name, o.order_no FROM stock_movements m LEFT JOIN users u ON u.id = m.user_id LEFT JOIN orders o ON o.id = m.order_id WHERE m.product_id = ? ORDER BY m.id DESC LIMIT 300', [$id]);
$sum = [];
foreach (all('SELECT type, SUM(qty) AS q FROM stock_movements WHERE product_id = ? GROUP BY type', [$id]) as $r) $sum[$r['type']] = (int)$r['q'];
ob_start(); ?>
<div class="page-head"><h1><?= e($p['name']) ?> <small class="muted"><?= e($p['sku']) ?></small></h1><?php if (can('products.manage')): ?><a class="btn" href="<?= e(url('products/edit', ['id' => $id])) ?>">Edit product</a><?php endif; ?></div>
<div class="kpis">
  <div class="kpi"><div class="k-label">In stock (Sharjah)</div><div class="k-val <?= $p['stock'] <= $p['low_stock_at'] ? 'neg' : '' ?>"><?= (int)$p['stock'] ?></div></div>
  <?php foreach (stock_types() as $k => $v): if (!isset($sum[$k])) continue; ?><div class="kpi"><div class="k-label"><?= e($v) ?></div><div class="k-val"><?= $sum[$k] > 0 ? '+' : '' ?><?= $sum[$k] ?></div></div><?php endforeach; ?>
</div>
<div class="grid g-2-1">
  <div class="card"><h2>Stock movements</h2><div class="table-wrap"><table class="t cards"><thead><tr><th>When</th><th>Type</th><th class="num">Qty</th><th class="num">Balance</th><th>Order / note</th><th>By</th></tr></thead><tbody>
  <?php foreach ($moves as $m): ?><tr><td data-label="When" class="nowrap"><small><?= e(fmt_dt($m['created_at'])) ?></small></td><td data-label="Type"><?= e(stock_types()[$m['type']] ?? $m['type']) ?></td>
    <td class="num <?= $m['qty'] < 0 ? 'neg' : 'pos' ?>" data-label="Qty"><?= $m['qty'] > 0 ? '+' : '' ?><?= (int)$m['qty'] ?></td><td class="num" data-label="Balance"><?= (int)$m['balance_after'] ?></td>
    <td data-label="Ref"><?= $m['order_id'] ? '<a href="' . e(url('orders/view', ['id' => $m['order_id']])) . '">' . e($m['order_no'] ?? '#' . $m['order_id']) . '</a> ' : '' ?><small class="muted"><?= e($m['note'] ?? '') ?></small></td><td data-label="By"><small><?= e($m['user_name'] ?? '') ?></small></td></tr>
  <?php endforeach; if (!$moves): ?><tr><td colspan="6" class="empty">No movements yet.</td></tr><?php endif; ?>
  </tbody></table></div></div>
  <?php if (can('stock.adjust')): ?>
  <form class="card" method="post" action="<?= e(url('products/stock', ['id' => $id])) ?>"><h2>Add movement</h2><?= csrf_field() ?>
    <div class="field"><label>Type</label><select name="type"><option value="in">Stock in (purchase / receiving)</option><option value="adjust">Adjustment (+/-)</option><option value="out_adj">Write-off / damaged (−)</option></select></div>
    <div class="field" style="margin-top:.6rem"><label>Quantity</label><input type="number" name="qty" required step="1"><div class="hint">For adjustments use a negative number to decrease.</div></div>
    <div class="field" style="margin-top:.6rem"><label>Note</label><input type="text" name="note" maxlength="255" placeholder="e.g. PO #123 from supplier" required></div>
    <div class="form-actions"><button class="btn btn-primary">Save movement</button></div>
    <p class="hint">Orders move stock automatically: out when Shipped/Delivered/Returning, back when RTO Received (warehouse) or reverted.</p>
  </form>
  <?php endif; ?>
</div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => $p['name']]);
