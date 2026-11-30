<?php
require_perm('products.manage');
$id = int_in('id');
$p = $id ? one('SELECT * FROM products WHERE id = ?', [$id]) : null;
if ($p && (int)$p['country_id'] !== current_country_id()) { if (user_can_country((int)$p['country_id'])) current_country_id((int)$p['country_id']); else render_error(404, 'Product not found.'); }
if ($id && !$p) render_error(404, 'Product not found.');
$err = [];
if (is_post()) {
    try {
        $d = $_POST;
        $d['active'] = isset($_POST['active']) ? 1 : 0;
        $d['store_ids'] = (array)($_POST['store_ids'] ?? []);
        $nid = product_save($d, $id ?: null);
        flash('success', 'Product saved.');
        redirect('products');
    } catch (InvalidArgumentException $e) { $err[] = $e->getMessage(); $p = array_merge($p ?? [], $_POST); }
}
$linked = $id ? product_store_ids($id) : [];
ob_start(); ?>
<div class="page-head"><h1><?= $id ? 'Edit product' : 'Add product' ?></h1></div>
<?php foreach ($err as $x): ?><div class="alert alert-error"><?= e($x) ?></div><?php endforeach; ?>
<form class="card" method="post" action="<?= e(url('products/edit', $id ? ['id' => $id] : [])) ?>" style="max-width:820px"><?= csrf_field() ?>
  <div class="form-grid">
    <div class="field"><label class="req">SKU</label><input type="text" name="sku" value="<?= e($p['sku'] ?? '') ?>" required maxlength="60" pattern="[A-Za-z0-9._\-]+"></div>
    <div class="field span2"><label class="req">Name</label><input type="text" name="name" value="<?= e($p['name'] ?? '') ?>" required maxlength="190"></div>
    <div class="field"><label>Cost price (<?= e(ws_currency()) ?>)</label><input type="number" step="0.01" min="0" name="cost_price" value="<?= e($p['cost_price'] ?? '0') ?>"></div>
    <div class="field"><label>Sale price (<?= e(ws_currency()) ?>)</label><input type="number" step="0.01" min="0" name="sale_price" value="<?= e($p['sale_price'] ?? '0') ?>"></div>
    <div class="field"><label>Low-stock alert at</label><input type="number" min="0" name="low_stock_at" value="<?= e($p['low_stock_at'] ?? 5) ?>"></div>
    <?php if (!$id): ?><div class="field"><label>Opening stock (Sharjah)</label><input type="number" min="0" name="opening_stock" value="0"></div><?php endif; ?>
    <div class="field full"><label>Available in stores <small class="faint">(none ticked = all stores)</small></label>
      <div class="btn-group"><?php foreach (allowed_stores(false) as $s): ?><label class="check tag" style="padding:.35rem .6rem"><input type="checkbox" name="store_ids[]" value="<?= $s['id'] ?>" <?= in_array((int)$s['id'], $linked, true) ? 'checked' : '' ?>> <?= e($s['name']) ?></label><?php endforeach; ?></div></div>
    <div class="field"><label class="check"><input type="checkbox" name="active" value="1" <?= ($p['active'] ?? 1) ? 'checked' : '' ?>> Active (shown on new orders)</label></div>
  </div>
  <p class="hint">Stock changes are made from the product's Stock page (stock in / adjustments) so every movement is logged.</p>
  <div class="form-actions"><a class="btn" href="<?= e(url('products')) ?>">Cancel</a><button class="btn btn-primary">Save product</button></div>
</form>
<?php view('raw', ['html' => ob_get_clean(), 'title' => $id ? 'Edit product' : 'Add product']);
