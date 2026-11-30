<?php
require_perm('products.view');
if (is_post()) {
    require_perm('products.manage');
    $ids = str_in('action') === 'bulk_delete' ? array_map('intval', (array)($_POST['ids'] ?? [])) : [int_in('id')];
    $mode = str_in('mode'); // '' | deactivate | cascade
    $ok = 0; $inUse = [];
    foreach (array_filter($ids) as $pid) {
        $pr = one('SELECT * FROM products WHERE id = ? AND country_id = ?', [$pid, current_country_id()]);
        if (!$pr) continue;
        $u = entity_usage('products', $pid);
        if ($u && $mode === 'deactivate') { update('products', ['active' => 0], 'id = ?', [$pid]); log_activity('product.deactivate', 'product', $pid); $ok++; continue; }
        if ($u && $mode !== 'cascade') { $inUse[] = $pr['name'] . ' (' . usage_text($u) . ')'; continue; }
        entity_delete('products', $pid, true); $ok++;
    }
    if ($ok) flash('success', "$ok product(s) " . ($mode === 'deactivate' ? 'deactivated' : 'deleted') . '.');
    if ($inUse) {
        flash('warn', 'In use, not deleted: ' . implode('; ', array_slice($inUse, 0, 6)) . '. Choose “Deactivate” or “Delete with cascade” (order lines keep the SKU/name).');
        $_SESSION['pending_product_delete'] = array_values(array_filter($ids));
    }
    redirect('products', $inUse ? ['confirm' => 1] : []);
}
$q = str_in('q');
$show = str_in('show', 'active');
$store = selected_store();
$p = [];
$w = ' WHERE p.country_id = ' . current_country_id();
if ($show === 'active') $w .= ' AND p.active = 1'; elseif ($show === 'inactive') $w .= ' AND p.active = 0'; elseif ($show === 'low') $w .= ' AND p.active = 1 AND p.stock <= p.low_stock_at';
if ($q !== '') { $w .= ' AND (p.name LIKE ? OR p.sku LIKE ?)'; $p[] = "%$q%"; $p[] = "%$q%"; }
if ($store) { $w .= ' AND (NOT EXISTS (SELECT 1 FROM product_stores ps WHERE ps.product_id = p.id) OR EXISTS (SELECT 1 FROM product_stores ps2 WHERE ps2.product_id = p.id AND ps2.store_id = ?))'; $p[] = $store; }
$rows = all("SELECT p.*, (SELECT COALESCE(SUM(-m.qty),0) FROM stock_movements m WHERE m.product_id = p.id AND m.type = 'out' AND m.created_at >= ?) AS sold30
    FROM products p $w ORDER BY p.active DESC, p.name", array_merge([days_ago(29) . ' 00:00:00'], $p));
$links = [];
foreach (all('SELECT ps.product_id, s.name FROM product_stores ps JOIN stores s ON s.id = ps.store_id WHERE s.country_id = ?', [current_country_id()]) as $l) $links[$l['product_id']][] = $l['name'];
$fin = can('finance.totals');
ob_start(); ?>
<div class="page-head"><h1>Products &amp; stock</h1>
  <?php if (can('products.manage')): ?><a class="btn btn-primary" href="<?= e(url('products/edit')) ?>"><?= icon('plus') ?>Add product</a><?php endif; ?></div>
<form class="filterbar" method="get" action="<?= e(url('products')) ?>" data-pjax data-autosubmit>
  <?php if (!cfg('pretty_urls', true)): ?><input type="hidden" name="r" value="products"><?php endif; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search SKU or name" style="max-width:280px">
  <select name="show"><?php foreach (['active' => 'Active', 'low' => 'Low stock', 'inactive' => 'Inactive', 'all' => 'All'] as $k => $v): ?><option value="<?= $k ?>" <?= $show === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select>
  <?php if (count(allowed_stores()) > 1): ?><select name="store"><option value="0">All stores</option><?php foreach (allowed_stores() as $s): ?><option value="<?= $s['id'] ?>" <?= $store === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select><?php endif; ?>
  <span class="muted" style="margin-left:auto"><?= e(ws()['flag'] ?? '') ?> Warehouse: <b><?= e(ws()['warehouse_name'] ?: (ws()['name'] ?? '')) ?></b></span>
</form>
<?php if (int_in('confirm') && !empty($_SESSION['pending_product_delete']) && can('products.manage')): $pend = $_SESSION['pending_product_delete']; ?>
<div class="card danger-zone"><h2><?= icon('alert') ?> Some products are in use</h2><p class="muted">Deactivate hides them from new orders but keeps history. Cascade deletes them and their stock history; past order lines keep SKU, name and price.</p>
  <div class="btn-group">
  <form method="post" action="<?= e(url('products')) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="bulk_delete"><input type="hidden" name="mode" value="deactivate"><?php foreach ($pend as $x): ?><input type="hidden" name="ids[]" value="<?= (int)$x ?>"><?php endforeach; ?><button class="btn btn-primary">Deactivate instead</button></form>
  <form method="post" action="<?= e(url('products')) ?>" class="inline-form" data-confirm="Delete these products permanently?"><?= csrf_field() ?><input type="hidden" name="action" value="bulk_delete"><input type="hidden" name="mode" value="cascade"><?php foreach ($pend as $x): ?><input type="hidden" name="ids[]" value="<?= (int)$x ?>"><?php endforeach; ?><button class="btn btn-danger"><?= icon('trash') ?>Delete with cascade</button></form>
  <a class="btn" href="<?= e(url('products')) ?>">Cancel</a></div></div>
<?php unset($_SESSION['pending_product_delete']); endif; ?>
<div class="card"><div class="table-wrap"><table class="t cards">
  <thead><tr><?php if (can('products.manage')): ?><th class="sel"><input type="checkbox" data-check-all aria-label="Select all"></th><?php endif; ?><th>SKU</th><th>Product</th><th>Stores</th><?php if ($fin): ?><th class="num">Cost</th><?php endif; ?><th class="num">Sale price</th><th class="num">Stock</th><th class="num">Shipped 30d</th><?php if ($fin): ?><th class="num">Stock value</th><?php endif; ?><th></th></tr></thead>
  <tbody>
  <?php $val = 0; foreach ($rows as $r): $val += $r['stock'] * $r['cost_price']; ?>
    <tr class="<?= $r['active'] ? '' : 'muted-row' ?>">
      <?php if (can('products.manage')): ?><td class="sel"><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Select"></td><?php endif; ?>
      <td data-label="SKU"><code><?= e($r['sku']) ?></code></td>
      <td class="card-title" data-label="Product"><a href="<?= e(url('products/stock', ['id' => $r['id']])) ?>"><?= e($r['name']) ?></a> <?= $r['is_demo'] ? '<span class="tag tag-demo">demo</span>' : '' ?><?= $r['active'] ? '' : ' <span class="tag">inactive</span>' ?></td>
      <td data-label="Stores"><small class="muted"><?= e(isset($links[$r['id']]) ? implode(', ', $links[$r['id']]) : 'All stores') ?></small></td>
      <?php if ($fin): ?><td class="num" data-label="Cost"><?= money($r['cost_price']) ?></td><?php endif; ?>
      <td class="num" data-label="Sale price"><?= money($r['sale_price']) ?></td>
      <td class="num" data-label="Stock"><span class="<?= $r['stock'] <= 0 ? 'stock-out' : ($r['stock'] <= $r['low_stock_at'] ? 'stock-low' : '') ?>"><?= (int)$r['stock'] ?></span></td>
      <td class="num" data-label="Shipped 30d"><a class="cell-link" href="<?= e(url('orders', ['product' => $r['id'], 'dfield' => 'shipped', 'dfrom' => days_ago(29), 'dto' => today()])) ?>"><?= (int)$r['sold30'] ?></a></td>
      <?php if ($fin): ?><td class="num" data-label="Value"><?= money($r['stock'] * $r['cost_price']) ?></td><?php endif; ?>
      <td class="num"><div class="btn-group"><a class="btn btn-sm" href="<?= e(url('products/stock', ['id' => $r['id']])) ?>">Stock</a><?php if (can('products.manage')): ?><a class="btn btn-sm" href="<?= e(url('products/edit', ['id' => $r['id']])) ?>">Edit</a>
        <form method="post" action="<?= e(url('products')) ?>" class="inline-form" data-confirm="Delete <?= e($r['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete"><?= icon('trash') ?></button></form><?php endif; ?></div></td>
    </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="9" class="empty">No products yet.</td></tr><?php endif; ?>
  </tbody>
  <?php if ($fin && $rows): ?><tfoot><tr><td colspan="<?= can('products.manage') ? 8 : 7 ?>">Total stock value (cost)</td><td class="num" data-label="Total"><?= money($val) ?></td><td></td></tr></tfoot><?php endif; ?>
</table></div></div>
<?php if (can('products.manage')): ?>
<div class="bulkbar no-print"><b><span class="bulk-count">0</span> selected</b>
  <form method="post" action="<?= e(url('products')) ?>" data-bulk class="btn-group" data-confirm="Delete the selected products?"><?= csrf_field() ?><input type="hidden" name="action" value="bulk_delete"><button class="btn btn-sm btn-danger"><?= icon('trash') ?>Delete</button></form>
</div><?php endif; ?>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Products']);
