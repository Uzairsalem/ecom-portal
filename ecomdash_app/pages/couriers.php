<?php
require_perm('settings.manage');
if (is_post()) {
    $a = str_in('action'); $id = int_in('id');
    try {
        if ($a === 'save') { $new = !$id; $cid = courier_save($_POST, $id ?: null); flash('success', 'Courier ' . ($new ? 'added' : 'saved') . '.'); }
        elseif ($a === 'toggle') { courier_toggle($id); flash('success', 'Courier updated.'); }
        elseif ($a === 'delete') { courier_delete($id); flash('success', 'Courier deleted.'); }
    } catch (ValidationError $e) { flash('error', implode(' ', $e->errors)); if ($a === 'save') redirect('couriers', array_filter(['edit' => $id ?: null, 'new' => $id ? null : 1])); }
    redirect('couriers');
}
$ws = current_country_id();
$list = all("SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.courier_id = c.id) AS orders_n,
    (SELECT COUNT(*) FROM settlement_batches b WHERE b.courier_id = c.id) AS batches_n,
    (SELECT COALESCE(SUM(cc.amount_collected - cc.courier_fee),0) FROM cod_collections cc WHERE cc.courier_id = c.id AND cc.status = 'pending') AS owed
    FROM couriers c WHERE c.country_id = ? ORDER BY c.active DESC, c.name", [$ws]);
$edit = int_in('edit'); $er = $edit ? (array_values(array_filter($list, fn($c) => (int)$c['id'] === $edit))[0] ?? null) : null;
$showForm = $er || int_in('new') || !$list;
$cur = ws_currency();
$f = $er ?? ['name' => '', 'default_fee' => '', 'return_fee' => '', 'cod_fee_percent' => '', 'contact_name' => '', 'contact_phone' => '', 'contact_email' => '', 'tracking_url' => '', 'notes' => '', 'active' => 1];
ob_start(); ?>
<div class="page-head"><h1>Couriers</h1><a class="btn btn-primary" href="<?= e(url('couriers', ['new' => 1])) ?>#courier-form"><?= icon('plus') ?>Add courier</a></div>
<p class="muted fine" style="margin:-.75rem 0 1.25rem">Delivery partners for <?= e(ws()['name'] ?? '') ?> (<?= e($cur) ?>). The standard fee fills in on new orders (you can change it per order) and is deducted from the COD the courier owes you, together with the COD commission and return fees.</p>

<?php if ($showForm): ?>
<form class="card" id="courier-form" method="post" action="<?= e(url('couriers')) ?>"><h2><?= $er ? 'Edit ' . e($er['name']) : 'Add a courier' ?></h2><?= csrf_field() ?>
  <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($er['id'] ?? 0) ?>">
  <div class="form-grid">
    <div class="field span2"><label class="req" for="c-name">Name</label><input id="c-name" type="text" name="name" required maxlength="80" value="<?= e($f['name']) ?>" placeholder="e.g. TFM Express"></div>
    <div class="field"><label class="req" for="c-fee">Standard delivery fee (<?= e($cur) ?>)</label><input id="c-fee" type="number" step="0.01" min="0" name="default_fee" required value="<?= e($f['default_fee']) ?>" placeholder="14.00"></div>
    <div class="field"><label for="c-ret">Return fee (<?= e($cur) ?>)</label><input id="c-ret" type="number" step="0.01" min="0" name="return_fee" value="<?= e($f['return_fee']) ?>" placeholder="optional"></div>
    <div class="field"><label for="c-pct">COD commission %</label><input id="c-pct" type="number" step="0.01" min="0" max="100" name="cod_fee_percent" value="<?= e($f['cod_fee_percent']) ?>" placeholder="optional, e.g. 1"></div>
    <div class="field"><label for="c-phone">Phone</label><input id="c-phone" type="tel" name="contact_phone" maxlength="40" value="<?= e($f['contact_phone'] ?? '') ?>"></div>
    <div class="field"><label for="c-contact">Contact person</label><input id="c-contact" type="text" name="contact_name" maxlength="100" value="<?= e($f['contact_name'] ?? '') ?>"></div>
    <div class="field"><label for="c-email">Email</label><input id="c-email" type="email" name="contact_email" maxlength="150" value="<?= e($f['contact_email'] ?? '') ?>"></div>
    <div class="field span2"><label for="c-track">Tracking URL template</label><input id="c-track" type="url" name="tracking_url" maxlength="255" value="<?= e($f['tracking_url'] ?? '') ?>" placeholder="https://courier.example/track?awb={tracking}"><div class="hint">{tracking} is replaced by the order's tracking number.</div></div>
    <div class="field span2"><label for="c-notes">Notes</label><input id="c-notes" type="text" name="notes" maxlength="255" value="<?= e($f['notes'] ?? '') ?>"></div>
    <div class="field"><label>&nbsp;</label><label class="check"><input type="checkbox" name="active" value="1" <?= !empty($f['active']) ? 'checked' : '' ?>> Active</label></div>
  </div>
  <div class="form-actions"><a class="btn btn-ghost" href="<?= e(url('couriers')) ?>">Cancel</a><button class="btn btn-primary"><?= $er ? 'Save changes' : 'Add courier' ?></button></div>
</form>
<?php endif; ?>

<div class="courier-list">
<?php foreach ($list as $c): $used = (int)$c['orders_n'] + (int)$c['batches_n']; ?>
  <div class="card courier <?= $c['active'] ? '' : 'is-off' ?>" data-courier-id="<?= (int)$c['id'] ?>">
    <div class="courier-head">
      <div class="who"><h2><?= e($c['name']) ?> <?= $c['active'] ? badge('Active', '#22c55e') : badge('Inactive', '#94a3b8') ?> <?= !empty($c['is_demo']) ? '<span class="tag tag-demo">demo</span>' : '' ?></h2>
        <small class="muted"><?= (int)$c['orders_n'] ?> order(s)<?= (float)$c['owed'] ? ' · net owed ' . money($c['owed'], $cur) : '' ?><?= $c['contact_phone'] ? ' · <a href="tel:' . e($c['contact_phone']) . '">' . e($c['contact_phone']) . '</a>' : '' ?></small></div>
      <div class="btn-group">
        <a class="btn btn-sm btn-secondary" href="<?= e(url('couriers', ['edit' => $c['id']])) ?>#courier-form"><?= icon('edit') ?>Edit</a>
        <form method="post" action="<?= e(url('couriers')) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-secondary"><?= $c['active'] ? 'Deactivate' : 'Activate' ?></button></form>
        <?php if ($used): ?><button class="btn btn-sm btn-ghost" type="button" disabled title="Used by <?= (int)$c['orders_n'] ?> order(s) – deactivate instead">Delete</button>
        <?php else: ?><form method="post" action="<?= e(url('couriers')) ?>" class="inline-form" data-confirm="Delete <?= e($c['name']) ?>? This cannot be undone."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-danger"><?= icon('trash') ?>Delete</button></form><?php endif; ?>
      </div>
    </div>
    <dl class="fee-grid">
      <div><dt>Standard delivery fee</dt><dd><?= money($c['default_fee'], $cur) ?></dd></div>
      <div><dt>COD commission</dt><dd><?= (float)$c['cod_fee_percent'] ? e(rtrim(rtrim(number_format((float)$c['cod_fee_percent'], 2), '0'), '.')) . '%' : '—' ?></dd></div>
      <div><dt>Return fee</dt><dd><?= (float)$c['return_fee'] ? money($c['return_fee'], $cur) : '—' ?></dd></div>
      <div><dt>Tracking</dt><dd><?= $c['tracking_url'] ? '<small>' . e(mb_strimwidth($c['tracking_url'], 0, 48, '…')) . '</small>' : '—' ?></dd></div>
    </dl>
    <?php if ($c['notes'] || $c['contact_name']): ?><p class="muted fine"><?= e(trim(($c['contact_name'] ? 'Contact: ' . $c['contact_name'] . '. ' : '') . ($c['notes'] ?? ''))) ?></p><?php endif; ?>
  </div>
<?php endforeach; if (!$list): ?><p class="empty">No couriers yet – add your first delivery partner above.</p><?php endif; ?>
</div>
<?php view('raw', ['html' => ob_get_clean(), 'title' => 'Couriers']);
