<?php
$id = int_in('id');
require_perm($id ? 'expenses.edit' : 'expenses.create');
$x = $id ? one('SELECT * FROM expenses WHERE id = ?', [$id]) : null;
if ($x && (int)$x['country_id'] !== current_country_id()) { if (user_can_country((int)$x['country_id'])) current_country_id((int)$x['country_id']); else render_error(404, 'Expense not found.'); }
if ($id && !$x) render_error(404, 'Expense not found.');
$err = [];
if (is_post()) {
    try {
        expense_save($_POST, $id ?: null, $_FILES['attachment'] ?? null);
        flash('success', 'Expense saved.');
        redirect(can('expenses.view') ? 'expenses' : 'expenses/edit');
    } catch (ValidationError $e) { $err = $e->errors; $x = array_merge($x ?? [], $_POST); }
}
$cats = expense_categories();
$adsId = (int)val("SELECT id FROM expense_categories WHERE code = 'ads' LIMIT 1");
ob_start(); ?>
<div class="page-head"><h1><?= $id ? 'Edit expense' : 'Add expense' ?></h1></div>
<?= $id ? '' : site_adding_to() ?>
<?php foreach ($err as $m): ?><div class="alert alert-error"><?= e($m) ?></div><?php endforeach; ?>
<form class="card" method="post" enctype="multipart/form-data" action="<?= e(url('expenses/edit', $id ? ['id' => $id] : [])) ?>" style="max-width:860px"><?= csrf_field() ?>
  <div class="form-grid">
    <div class="field"><label class="req">Category</label><select name="category_id" required><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= (int)($x['category_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label class="req">Amount</label><input type="number" name="amount" step="0.01" min="0.01" value="<?= e($x['amount'] ?? '') ?>" required data-autofocus></div>
    <input type="hidden" name="currency" value="<?= e(ws_currency()) ?>">
    <div class="field"><label class="req">Date</label><input type="date" name="expense_date" value="<?= e($x['expense_date'] ?? today()) ?>" required></div>
    <div class="field"><label>Paid from account</label><select name="account_id"><option value="">—</option><?php foreach (ws_lookup('accounts') as $a): if ($a['type'] === 'courier') continue; ?><option value="<?= $a['id'] ?>" <?= (int)($x['account_id'] ?? 0) === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?> (<?= e($a['currency']) ?>)</option><?php endforeach; ?></select></div>
    <div class="field"><label>Store</label><select name="store_id"><option value="">Shared / all stores</option><?php foreach (allowed_stores() as $s): ?><option value="<?= $s['id'] ?>" <?= (int)($x['store_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
  </div>
  <h3 style="margin-top:1rem">Ads details <small class="muted">(for the Ads category)</small></h3>
  <div class="form-grid">
    <div class="field"><label>Platform</label><select name="source_id"><option value="">—</option><?php foreach (lookup('sources') as $s): ?><option value="<?= $s['id'] ?>" <?= (int)($x['source_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Product</label><select name="product_id"><option value="">—</option><?php foreach (all('SELECT id, name FROM products WHERE active = 1 AND country_id = ? ORDER BY name', [current_country_id()]) as $p): ?><option value="<?= $p['id'] ?>" <?= (int)($x['product_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Campaign</label><input type="text" name="campaign" value="<?= e($x['campaign'] ?? '') ?>" maxlength="150"></div>
  </div>
  <div class="form-grid" style="margin-top:.8rem">
    <div class="field span2"><label>Note</label><input type="text" name="note" value="<?= e($x['note'] ?? '') ?>" maxlength="500"></div>
    <div class="field"><label>Attachment (PDF/JPG/PNG/WEBP, max 8 MB)</label><input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp">
      <?php if (!empty($x['attachment_path'])): ?><div class="hint">Current: <a href="<?= e(url('expenses/file', ['id' => $id])) ?>" target="_blank"><?= e($x['attachment_name']) ?></a> (upload to replace)</div><?php endif; ?></div>
  </div>
  <div class="form-actions"><a class="btn" href="<?= e(url('expenses')) ?>">Cancel</a><button class="btn btn-primary">Save expense</button></div>
</form>
<?php view('raw', ['html' => ob_get_clean(), 'title' => $id ? 'Edit expense' : 'Add expense']);
