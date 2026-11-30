<?php
require_perm('settings.manage');
$specs = settings_spec();
$tabs = ['general' => 'General', 'stores' => 'Stores', 'couriers' => 'Couriers', 'statuses' => 'Statuses', 'sources' => 'Sources', 'payment_types' => 'Payment types',
    'expense_categories' => 'Expense categories', 'accounts' => 'Accounts', 'countries' => 'Countries & regions', 'currencies' => 'Currencies & FX', 'data' => 'Data management'];
if (str_in('tab') === 'demo') redirect('settings', ['tab' => 'data']);
if (str_in('tab') === 'couriers' && !is_post()) redirect('couriers');   // couriers have their own management page
$wsId = current_country_id(); $wsC = ws();
$tab = isset($tabs[str_in('tab')]) ? str_in('tab') : 'general';
$back = fn(array $extra = []) => redirect('settings', array_merge(['tab' => $tab], $extra));

if (is_post()) {
    $a = str_in('action');
    try {
        if ($tab === 'general') {
            foreach (['business_name', 'app_name', 'order_prefix', 'business_address', 'business_phone', 'trn', 'invoice_footer'] as $k) set_setting($k, mb_substr(str_in($k), 0, 255));
            set_setting('cod_due_days', (string)max(0, int_in('cod_due_days', 7)));
            set_setting('default_delivery_charge', (string)max(0, num_in('default_delivery_charge')));
            if (isset($_POST['site_accent'])) site_identity_save(str_in('site_label'), str_in('site_accent'));
            if (isset(countries(false)[int_in('default_country_id')])) set_setting('default_country_id', (string)int_in('default_country_id'));
            $bc = str_in('base_currency');
            if ($bc !== base_currency() && one('SELECT id FROM currencies WHERE code = ?', [$bc])) {
                set_setting('base_currency', $bc);
                flash('warn', 'Base currency changed to ' . $bc . '. Update exchange rates (rate = value of 1 unit in ' . $bc . ') and click "Re-apply rates".');
            }
            // quick tax toggle for the current country workspace
            $dc = $wsId;
            if (str_in('warehouse_name') !== '') update('countries', ['warehouse_name' => mb_substr(str_in('warehouse_name'), 0, 100)], 'id = ?', [$dc]);
            update('countries', ['tax_enabled' => isset($_POST['tax_enabled']) ? 1 : 0, 'tax_rate' => max(0, num_in('tax_rate')), 'tax_inclusive' => isset($_POST['tax_inclusive']) ? 1 : 0], 'id = ?', [$dc]);
            if (!empty($_FILES['logo']['name'])) {
                [$path] = store_upload($_FILES['logo'], 'branding', ['png', 'jpg', 'jpeg', 'webp']);
                if (setting('logo_path')) @unlink(storage_path('uploads/' . setting('logo_path')));
                set_setting('logo_path', $path);
            }
            if (isset($_POST['remove_logo']) && setting('logo_path')) { @unlink(storage_path('uploads/' . setting('logo_path'))); set_setting('logo_path', ''); }
            log_activity('settings.update', 'settings', null, ['tab' => 'general', 'site_label' => site_label(), 'site_accent' => site_accent()]);
            flash('success', 'Settings saved.');
            $back();
        }
        if ($tab === 'data') {
            if ($a === 'cod_resync') {
                if ((current_user()['role'] ?? '') !== 'admin') throw new ValidationError(['Only admins can run this.']);
                $n = cod_backfill();
                set_setting('cod_backfill_last', json_encode($n + ['at' => now(), 'version' => 'manual']));
                flash('success', "Courier receivables checked: {$n['created']} added, {$n['updated']} adjusted, {$n['removed']} removed.");
                $back();
            }
            if ($a === 'seed') { $s = demo_seed(); flash('success', 'Demo data loaded: ' . $s['orders'] . ' orders in ' . count($s['countries']) . ' countries, ' . $s['products'] . ' products, ' . $s['expenses'] . ' expenses.'); $back(); }
            if (trim(str_in('confirm')) !== 'DELETE') throw new ValidationError(['Type DELETE (in capitals) to confirm.']);
            if ($a === 'remove') { $c = demo_remove(); flash('success', 'All demo data removed (' . array_sum($c) . ' rows). Couriers, countries and everything real were kept.'); }
            elseif ($a === 'orders_range') {
                $f = ['ws' => str_in('scope') === 'all' ? 0 : $wsId, 'store' => int_in('store'), 'from' => valid_date(str_in('from')) ? str_in('from') : null, 'to' => valid_date(str_in('to')) ? str_in('to') : null];
                if ($f['store'] && !isset(allowed_stores(false)[$f['store']])) $f['store'] = 0;
                $n = orders_delete_where($f);
                log_activity('data.delete_orders', 'order', null, $f + ['deleted' => $n]);
                flash('success', "$n order(s) deleted.");
            } elseif ($a === 'delete_all') {
                $what = str_in('what');
                if (!isset(data_sets()[$what])) throw new ValidationError(['Choose what to delete.']);
                $cid = str_in('scope') === 'all' || !data_sets()[$what][1] ? 0 : $wsId;
                $n = data_delete_all($what, $cid);
                log_activity('data.delete_all', $what, null, ['country' => $cid ?: 'all', 'deleted' => $n]);
                flash('success', data_sets()[$what][0] . ": $n deleted.");
            }
            lookup('__reset');
            $back();
        }
        if ($tab === 'countries' && $a === 'create') {
            $spec = $specs['countries'];
            [$row, $err] = spec_collect($spec, $_POST, null);
            if (one('SELECT id FROM countries WHERE iso2 = ?', [$row['iso2'] ?? ''])) $err[] = 'A country with that ISO code already exists.';
            if ($err) throw new ValidationError($err);
            $src = int_in('copy_from') ?: null;
            $id = country_create($row, $src, isset($_POST['copy_statuses']), isset($_POST['copy_categories']));
            if (isset($_POST['copy_sources_regions']) && $src) {
                foreach (regions_for($src, false) as $r) { $rid = insert('regions', ['country_id' => $id, 'name' => $r['name'], 'code' => $r['code'], 'tax_rate' => $r['tax_rate'], 'sort_order' => $r['sort_order'], 'active' => $r['active']]);
                    foreach (all('SELECT * FROM areas WHERE region_id = ?', [$r['id']]) as $ar) insert('areas', ['region_id' => $rid, 'name' => $ar['name'], 'sort_order' => $ar['sort_order'], 'active' => $ar['active']]); }
            }
            if (current_user()['role'] !== 'admin') insert('user_countries', ['user_id' => current_user()['id'], 'country_id' => $id]);
            log_activity('country.create', 'country', $id, ['name' => $row['name'], 'copy_from' => $src]);
            lookup('__reset'); country(-1);
            flash('success', $row['name'] . ' workspace created. Add its regions, stores and couriers – you are now working in it.');
            redirect('settings', ['tab' => 'countries', 'country' => $id, 'ws' => $id]);
        }
        if (in_array($tab, ['statuses', 'expense_categories'], true) && $a === 'customize') {
            $n = country_customize($wsId, $tab);
            flash('success', "$n " . str_replace('_', ' ', $tab) . " copied – {$wsC['name']} now has its own list.");
            $back();
        }
        if ($tab === 'currencies' && $a === 'rate') {
            $code = str_in('currency_code');
            if (!one('SELECT id FROM currencies WHERE code = ?', [$code]) || $code === base_currency()) throw new ValidationError(['Choose a non-base currency.']);
            if (num_in('rate') <= 0 || !valid_date(str_in('effective_date'))) throw new ValidationError(['Enter a positive rate and a valid date.']);
            insert('exchange_rates', ['currency_code' => $code, 'rate_to_base' => num_in('rate'), 'effective_date' => str_in('effective_date'), 'note' => str_in('note') ?: null, 'user_id' => current_user()['id'], 'created_at' => now()]);
            fx_rate('__reset');
            log_activity('fx.add', 'currency', null, ['code' => $code, 'rate' => num_in('rate'), 'date' => str_in('effective_date')]);
            flash('success', 'Rate saved. Click "Re-apply rates" to update existing orders/expenses.');
            $back();
        }
        if ($tab === 'currencies' && $a === 'rate_delete') { q('DELETE FROM exchange_rates WHERE id = ?', [int_in('id')]); fx_rate('__reset'); flash('success', 'Rate deleted.'); $back(); }
        if ($tab === 'currencies' && $a === 'recalc') { $n = fx_recalculate(); log_activity('fx.recalculate', 'currency', null, ['rows' => $n]); flash('success', "$n order/expense rate(s) updated."); $back(); }
        if ($tab === 'countries' && $a === 'us_preset') { add_us_preset(); lookup('__reset'); flash('success', 'United States added with all 50 states + DC (sales tax off by default per state – set rates on each state).'); $back(); }
        if ($tab === 'countries' && in_array($a, ['region_save', 'region_toggle', 'region_delete', 'areas_save'], true)) {
            $cid = int_in('country');
            if ($a === 'region_save') {
                $name = str_in('name');
                if ($name === '') throw new ValidationError(['Region name is required.']);
                $row = ['name' => $name, 'code' => str_in('code') ?: null, 'tax_rate' => str_in('tax_rate') === '' ? null : num_in('tax_rate'), 'sort_order' => int_in('sort_order')];
                if (int_in('id')) update('regions', $row, 'id = ?', [int_in('id')]); else insert('regions', $row + ['country_id' => $cid, 'active' => 1]);
            } elseif ($a === 'region_toggle') { q('UPDATE regions SET active = 1 - active WHERE id = ?', [int_in('id')]); }
            elseif ($a === 'region_delete') {
                if ((int)val('SELECT COUNT(*) FROM orders WHERE region_id = ?', [int_in('id')])) throw new ValidationError(['Region is used by orders – deactivate it instead.']);
                q('DELETE FROM areas WHERE region_id = ?', [int_in('id')]); q('DELETE FROM regions WHERE id = ?', [int_in('id')]);
            } elseif ($a === 'areas_save') {
                $rid = int_in('region_id');
                q('DELETE FROM areas WHERE region_id = ?', [$rid]);
                foreach (array_values(array_unique(array_filter(array_map('trim', preg_split('/\r?\n/', (string)($_POST['areas'] ?? '')))))) as $i => $ar) insert('areas', ['region_id' => $rid, 'name' => mb_substr($ar, 0, 100), 'sort_order' => $i, 'active' => 1]);
            }
            log_activity('settings.regions', 'country', $cid, ['action' => $a]);
            flash('success', 'Saved.');
            redirect('settings', ['tab' => 'countries', 'country' => $cid]);
        }
        if (isset($specs[$tab])) {
            $spec = $specs[$tab];
            $id = int_in('id');
            if ($a === 'toggle') {
                q("UPDATE $tab SET active = 1 - active WHERE id = ?", [$id]);
                log_activity('settings.toggle', $tab, $id);
                flash('success', ucfirst($spec['singular']) . ' updated.');
            } elseif ($a === 'delete' || $a === 'cascade') {
                if ($tab === 'couriers') { courier_delete($id); flash('success', 'Courier deleted.'); redirect('couriers'); }   // never cascade: couriers in use must be deactivated
                if ($g = entity_delete_guard($tab, $id)) throw new ValidationError([$g]);
                $usage = entity_usage($tab, $id);
                if ($a === 'delete' && $usage) { lookup('__reset'); redirect('settings', ['tab' => $tab, 'confirm_delete' => $id]); }
                if ($a === 'cascade' && trim(str_in('confirm')) !== 'DELETE') { flash('error', 'Type DELETE to confirm.'); redirect('settings', ['tab' => $tab, 'confirm_delete' => $id]); }
                if ($tab === 'couriers' && !$usage) q("DELETE FROM accounts WHERE type = 'courier' AND courier_id = ? AND id NOT IN (SELECT account_id FROM ledger_entries)", [$id]);
                entity_delete($tab, $id, $a === 'cascade');
                flash('success', ucfirst($spec['singular']) . ' deleted' . ($usage ? ' with ' . usage_text($usage) : '') . '.');
                if ($tab === 'countries' && $id === $wsId) { current_country_id(-1); unset($_SESSION['ws']); }
            } elseif ($a === 'save') {
                $existing = $id ? one("SELECT * FROM $tab WHERE id = ?", [$id]) : null;
                [$row, $err] = spec_collect($spec, $_POST, $existing);
                // uniqueness
                foreach (['payment_types' => 'code', 'currencies' => 'code', 'countries' => 'iso2'] as $t => $col) {
                    if ($tab === $t && one("SELECT id FROM $t WHERE $col = ?" . ($id ? ' AND id <> ?' : ''), $id ? [$row[$col], $id] : [$row[$col]])) $err[] = strtoupper($col) . ' already exists.';
                }
                if ($tab === 'payment_types' && $existing && $existing['code'] !== $row['code'] && ($spec['in_use'])($id)) $err[] = 'Code cannot change while orders use it.';
                if ($tab === 'currencies' && $existing && $existing['code'] !== $row['code'] && ($spec['in_use'])($id)) $err[] = 'Code cannot change while in use.';
                if (($spec['scope'] ?? '') === 'country') {
                    if ($existing && (int)$existing['country_id'] !== $wsId) $err[] = 'That record belongs to another country workspace.';
                    $row['country_id'] = $wsId;
                    if ($tab === 'stores') $row['currency_code'] = $wsC['currency_code'];
                    if ($tab === 'accounts') $row['currency'] = $wsC['currency_code'];
                } elseif (($spec['scope'] ?? '') === 'country_cfg' && !$existing) {
                    $row['country_id'] = (int)val("SELECT COUNT(*) FROM $tab WHERE country_id = ?", [$wsId]) ? $wsId : null;
                }
                if ($tab === 'countries' && $existing && $existing['currency_code'] !== $row['currency_code'] && (int)val('SELECT COUNT(*) FROM orders WHERE country_id = ?', [$id])) $err[] = 'The workspace currency cannot change once the country has orders.';
                if ($err) throw new ValidationError($err);
                if ($tab === 'stores' && !empty($_FILES['logo_path']['name'])) {
                    [$path] = store_upload($_FILES['logo_path'], 'stores', ['png', 'jpg', 'jpeg', 'webp']);
                    $row['logo_path'] = $path;
                }
                if ($id) update($tab, $row, 'id = ?', [$id]);
                elseif ($tab === 'couriers') { $cid = create_courier($row['name'], (float)$row['default_fee'], (float)$row['cod_fee_percent'], array_diff_key($row, array_flip(['name', 'default_fee', 'cod_fee_percent']))); $id = $cid; }
                else { if (in_array($tab, ['stores', 'accounts'], true)) $row['created_at'] = now(); $id = insert($tab, $row); }
                log_activity('settings.save', $tab, $id, $row);
                flash('success', ucfirst($spec['singular']) . ' saved.');
                if ($tab === 'payment_types') { setting('__reset'); cod_backfill(); }   // is_cod may have changed: courier receivables follow
            }
            lookup('__reset'); currency_meta('__reset'); country(-1);
            $back();
        }
    } catch (ValidationError $e) { flash('error', implode(' ', $e->errors)); $back(array_filter(['edit' => int_in('id') ?: null])); }
}

$fieldInput = function (string $k, array $f, $val) {
    $t = $f[0]; $req = !empty($f['required']) ? ' required' : '';
    $name = e($k);
    switch ($t) {
        case 'bool': return '<label class="check"><input type="checkbox" name="' . $name . '" value="1"' . ($val ? ' checked' : '') . '> ' . e($f[1]) . '</label>';
        case 'select':
            $h = '<select name="' . $name . '"' . $req . '>' . (empty($f['required']) ? '<option value="">—</option>' : '');
            foreach (spec_options($f) as $ov => $ol) $h .= '<option value="' . e($ov) . '"' . ((string)$val === (string)$ov ? ' selected' : '') . '>' . e($ol) . '</option>';
            return $h . '</select>';
        case 'color': return '<input type="color" name="' . $name . '" value="' . e($val ?: '#14b8a6') . '" style="height:38px;padding:.2rem">';
        case 'int': return '<input type="number" step="1" name="' . $name . '" value="' . e($val ?? 0) . '">';
        case 'money': case 'decimal': return '<input type="number" step="0.001" name="' . $name . '" value="' . e($val ?? 0) . '">';
        case 'logo': return '<input type="file" name="' . $name . '" accept=".png,.jpg,.jpeg,.webp">';
        case 'email': return '<input type="email" name="' . $name . '" value="' . e($val) . '">';
        default: return '<input type="text" name="' . $name . '" value="' . e($val) . '"' . $req . '>';
    }
};
$fmtCell = function (string $k, array $f, $v) {
    if ($f[0] === 'bool') return $v ? '<span class="pos">✔</span>' : '<span class="faint">—</span>';
    if ($f[0] === 'color') return '<span class="swatch" style="background:' . e($v) . '"></span> ' . e($v);
    if ($f[0] === 'select') { $o = spec_options($f); return e($o[$v] ?? $v ?? '—'); }
    if ($f[0] === 'money') return money($v);
    return e($v ?? '—');
};
ob_start(); ?>
<div class="page-head"><h1>Settings</h1></div>
<div class="tabs"><?php foreach ($tabs as $k => $l): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= e($k === 'couriers' ? url('couriers') : url('settings', ['tab' => $k])) ?>"><?= e($l) ?></a><?php endforeach; ?></div>
<?php if ($tab === 'general'): $dc = country(default_country_id()); ?>
<form class="card" method="post" enctype="multipart/form-data" action="<?= e(url('settings', ['tab' => 'general'])) ?>" style="max-width:980px"><?= csrf_field() ?>
  <h2>Business &amp; branding</h2>
  <div class="form-grid">
    <div class="field"><label>Business name (invoices)</label><input type="text" name="business_name" value="<?= e(setting('business_name')) ?>"></div>
    <div class="field"><label>App name (header, login)</label><input type="text" name="app_name" value="<?= e(app_name()) ?>"></div>
    <div class="field"><label>Order number prefix</label><input type="text" name="order_prefix" value="<?= e(setting('order_prefix', 'ORD-')) ?>" maxlength="10"></div>
    <div class="field span2"><label>Business / warehouse address</label><input type="text" name="business_address" value="<?= e(setting('business_address')) ?>"></div>
    <div class="field"><label>Business phone</label><input type="text" name="business_phone" value="<?= e(setting('business_phone')) ?>"></div>
    <div class="field"><label>TRN (tax registration no.)</label><input type="text" name="trn" value="<?= e(setting('trn')) ?>"></div>
    <div class="field span2"><label>Invoice footer</label><input type="text" name="invoice_footer" value="<?= e(setting('invoice_footer')) ?>"></div>
    <div class="field"><label>Logo (PNG/JPG/WEBP – replaces the ECOM PORTAL logo)</label><input type="file" name="logo" accept=".png,.jpg,.jpeg,.webp">
      <?php if (setting('logo_path')): ?><div class="hint"><img src="<?= e(url('media', ['f' => 'logo'])) ?>" alt="" style="height:28px;vertical-align:middle"> <label class="check"><input type="checkbox" name="remove_logo" value="1"> remove</label></div><?php endif; ?></div>
  </div>
  <h2 style="margin-top:1.2rem" id="site-identity">Site identity</h2>
  <p class="hint" style="margin:0 0 .6rem">Choose the accent colour used for buttons, links, the selected menu item and highlights in this install. The site label is still saved here but is not shown in the current layout. Saved in this install's database.</p>
  <div class="form-grid">
    <div class="field"><label for="site_label">Site label / badge (empty = no badge)</label><input type="text" id="site_label" name="site_label" maxlength="30" value="<?= e(site_label()) ?>" placeholder="e.g. PARTNER PORTAL"></div>
    <div class="field span2"><label id="accent-lbl">Accent colour</label><div class="accent-choices" role="radiogroup" aria-labelledby="accent-lbl">
      <?php foreach (accent_presets() as $ak => $ap): ?><label class="accent-choice"><input type="radio" name="site_accent" value="<?= e($ak) ?>" <?= site_accent() === $ak ? 'checked' : '' ?>><span class="swatch" style="background:<?= e($ap['swatch']) ?>"></span><?= e($ap['label']) ?></label><?php endforeach; ?>
    </div></div>
  </div>
  <h2 style="margin-top:1.2rem">Money &amp; region</h2>
  <div class="form-grid">
    <div class="field"><label>Base / reporting currency</label><select name="base_currency"><?php foreach (lookup('currencies') as $c): ?><option <?= $c['code'] === base_currency() ? 'selected' : '' ?>><?= e($c['code']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Default country (first workspace after login)</label><select name="default_country_id"><?php foreach (countries(false) as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$c['id'] === default_country_id() ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>COD expected within (days)</label><input type="number" name="cod_due_days" min="0" value="<?= e(setting('cod_due_days', 7)) ?>"></div>
    <div class="field"><label>Default delivery charge</label><input type="number" step="0.01" min="0" name="default_delivery_charge" value="<?= e(setting('default_delivery_charge', 0)) ?>"></div>
  </div>
  <?php $dc = $wsC; ?>
  <h2 style="margin-top:1.2rem"><?= e($dc['flag'] ?? '') ?> <?= e($dc['name'] ?? '') ?> workspace – <?= e($dc['tax_name'] ?? 'VAT') ?> &amp; warehouse</h2>
  <div class="form-grid"><div class="field span2"><label>Warehouse</label><input type="text" name="warehouse_name" value="<?= e($dc['warehouse_name'] ?? '') ?>" placeholder="e.g. Sharjah warehouse"></div></div>
  <div class="form-grid">
    <div class="field"><label class="check"><input type="checkbox" name="tax_enabled" value="1" <?= !empty($dc['tax_enabled']) ? 'checked' : '' ?>> Charge <?= e($dc['tax_name'] ?? 'VAT') ?> on orders and show it on invoices</label></div>
    <div class="field"><label>Rate %</label><input type="number" step="0.001" min="0" name="tax_rate" value="<?= e($dc['tax_rate'] ?? 5) ?>"></div>
    <div class="field"><label class="check"><input type="checkbox" name="tax_inclusive" value="1" <?= !empty($dc['tax_inclusive']) ? 'checked' : '' ?>> Prices already include tax</label></div>
  </div>
  <p class="hint">Other countries/regions (e.g. US sales tax per state) are configured under Countries &amp; regions. Tax applies to new or edited orders.</p>
  <div class="form-actions"><button class="btn btn-primary">Save settings</button></div>
</form>

<?php elseif ($tab === 'data'): $wsStores = allowed_stores(false); ?>
<div class="grid g2">
<div class="card"><h2>Demo data</h2>
  <p class="muted">Two demo workspaces: 🇦🇪 UAE (AED, ~150 orders, 2 stores, 8 products, TFM / C3 / Pack&amp;Track) and 🇸🇦 Saudi Arabia (SAR, ~80 orders, 2 stores, 6 products, SMSA / Aramex / J&amp;T), 60 days of orders, expenses, settlements and accounts. Every demo row is flagged <span class="tag tag-demo">demo</span>. CLI: <code>php cli/demo.php seed|remove</code>.</p>
  <p>Status: <?= demo_loaded() ? '<b class="pos">loaded</b> (' . (int)val('SELECT COUNT(*) FROM orders WHERE is_demo = 1') . ' demo orders)' : '<b>not loaded</b>' ?></p>
  <?php $dc = demo_counts(); $dl = json_decode((string)setting('demo_remove_last'), true); ?>
  <details class="section inner" data-remember="demo-counts"><summary>Demo vs real rows</summary>
    <div class="table-wrap"><table class="t" data-demo-counts><thead><tr><th>Table</th><th class="num">Demo</th><th class="num">Real (kept)</th></tr></thead><tbody>
    <?php foreach ($dc as $t => $c): if ($t === 'activity_log') continue; ?><tr><td><?= e(str_replace('_', ' ', $t)) ?></td><td class="num" data-demo="<?= e($t) ?>"><?= (int)$c['demo'] + (int)($c['of_demo_orders'] ?? 0) ?></td><td class="num" data-real="<?= e($t) ?>"><?= (int)$c['real'] - (int)($c['of_demo_orders'] ?? 0) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php if (!empty($dc['settlement_batches']['real_with_demo_orders'])): ?><p class="alert alert-warn alert-slim" data-real-batches-with-demo="<?= (int)$dc['settlement_batches']['real_with_demo_orders'] ?>"><?= (int)$dc['settlement_batches']['real_with_demo_orders'] ?> real settlement(s) contain demo orders; they are kept but will lose those lines.</p><?php endif; ?>
    <p class="muted fine">Removal deletes demo orders, products, stores, expenses, settlements, ledger lines, accounts, users and blacklist entries. Couriers and countries are kept (un-flagged), and any demo item that real data uses is kept too. The activity log is never deleted.</p>
    <?php if ($dl): ?><p class="muted fine" data-demo-last>Last removal: <?= e($dl['at'] ?? '') ?> · <?= e(json_encode(array_diff_key($dl, ['at' => 1]))) ?></p><?php endif; ?>
  </details>
  <?php if (!demo_loaded()): ?><form method="post" action="<?= e(url('settings', ['tab' => 'data'])) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="seed"><button class="btn btn-primary">Load demo data</button></form>
  <?php else: ?><form method="post" action="<?= e(url('settings', ['tab' => 'data'])) ?>" data-confirm="Remove ALL demo data in every country? Real data is kept."><?= csrf_field() ?><input type="hidden" name="action" value="remove">
    <div class="field"><label>Type <b>DELETE</b> to confirm</label><input type="text" name="confirm" autocomplete="off" required pattern="DELETE" placeholder="DELETE"></div>
    <div class="form-actions"><button class="btn btn-danger"><?= icon('trash') ?>Delete all demo data</button></div></form><?php endif; ?>
</div>
<?php if ((current_user()['role'] ?? '') === 'admin'): $last = json_decode((string)setting('cod_backfill_last', ''), true); ?>
<form class="card" method="post" action="<?= e(url('settings', ['tab' => 'data'])) ?>"><h2>Courier receivables check</h2><?= csrf_field() ?><input type="hidden" name="action" value="cod_resync">
  <p class="muted">Every Delivered COD order with a courier is owed by that courier until you record its settlement. This check adds any that are missing and fixes courier/amount mismatches. It never changes orders or settled batches, so it is safe to run any time.</p>
  <?php if ($last): ?><p class="muted" style="font-size:.85rem">Last run <?= e(fmt_dt($last['at'] ?? '')) ?>: <?= (int)($last['created'] ?? 0) ?> added, <?= (int)($last['updated'] ?? 0) ?> adjusted, <?= (int)($last['removed'] ?? 0) ?> removed.</p><?php endif; ?>
  <div class="form-actions"><button class="btn btn-secondary">Run check now</button></div>
</form>
<?php endif; ?>
<form class="card danger-zone" method="post" action="<?= e(url('settings', ['tab' => 'data'])) ?>" data-confirm="Permanently delete the matching orders? Settlement batches containing them are reversed."><h2>Delete orders by date / country / store</h2><?= csrf_field() ?><input type="hidden" name="action" value="orders_range">
  <div class="form-grid">
    <div class="field"><label>Country</label><select name="scope"><option value="ws"><?= e(($wsC['flag'] ?? '') . ' ' . ($wsC['name'] ?? '')) ?> only</option><option value="all">All countries</option></select></div>
    <div class="field"><label>Store</label><select name="store"><option value="0">All stores</option><?php foreach ($wsStores as $st): ?><option value="<?= $st['id'] ?>"><?= e($st['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Created from</label><input type="date" name="from"></div>
    <div class="field"><label>Created to</label><input type="date" name="to"></div>
    <div class="field span2"><label>Type <b>DELETE</b> to confirm</label><input type="text" name="confirm" autocomplete="off" required pattern="DELETE" placeholder="DELETE"></div>
  </div>
  <p class="hint">Leave dates empty for all dates. Stock is returned, COD collections removed; settled batches that contain these orders are reversed (their other orders go back to pending).</p>
  <div class="form-actions"><button class="btn btn-danger"><?= icon('trash') ?>Delete orders</button></div>
</form>
<form class="card danger-zone" method="post" action="<?= e(url('settings', ['tab' => 'data'])) ?>" data-confirm="Permanently delete ALL records of this type?"><h2>Delete all of a type</h2><?= csrf_field() ?><input type="hidden" name="action" value="delete_all">
  <div class="form-grid">
    <div class="field"><label>What</label><select name="what"><?php foreach (data_sets() as $k => [$l, $scoped]): ?><option value="<?= $k ?>"><?= e($l) ?><?= $scoped ? '' : ' (all countries)' ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Country</label><select name="scope"><option value="ws"><?= e(($wsC['flag'] ?? '') . ' ' . ($wsC['name'] ?? '')) ?> only</option><option value="all">All countries</option></select></div>
    <div class="field span2"><label>Type <b>DELETE</b> to confirm</label><input type="text" name="confirm" autocomplete="off" required pattern="DELETE" placeholder="DELETE"></div>
  </div>
  <p class="hint">Cascades: deleting stores also deletes their orders; couriers take their COD accounts and settlements; products keep order lines as text. Everything is written to the activity log.</p>
  <div class="form-actions"><button class="btn btn-danger"><?= icon('trash') ?>Delete all</button></div>
</form>
<div class="card"><h2>Current counts – <?= e($wsC['name'] ?? '') ?></h2><table class="t compact"><tbody>
  <?php foreach (['Orders' => 'SELECT COUNT(*) FROM orders WHERE country_id = ?', 'Products' => 'SELECT COUNT(*) FROM products WHERE country_id = ?', 'Stores' => 'SELECT COUNT(*) FROM stores WHERE country_id = ?',
    'Couriers' => 'SELECT COUNT(*) FROM couriers WHERE country_id = ?', 'Expenses' => 'SELECT COUNT(*) FROM expenses WHERE country_id = ?', 'Accounts' => 'SELECT COUNT(*) FROM accounts WHERE country_id = ?',
    'Settlement batches' => 'SELECT COUNT(*) FROM settlement_batches b JOIN couriers c ON c.id = b.courier_id WHERE c.country_id = ?'] as $l => $sql): ?>
    <tr><td><?= e($l) ?></td><td class="num"><?= number_format((int)val($sql, [$wsId])) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
</div>

<?php elseif ($tab === 'countries' && int_in('country')):
    $c = country(int_in('country'));
    if (!$c) render_error(404, 'Country not found.');
    $regs = regions_for((int)$c['id'], false);
    $areaMap = [];
    foreach (all('SELECT a.region_id, a.name FROM areas a JOIN regions r ON r.id = a.region_id WHERE r.country_id = ? ORDER BY a.sort_order, a.name', [$c['id']]) as $ar) $areaMap[$ar['region_id']][] = $ar['name'];
    $editR = int_in('region'); ?>
  <p><a href="<?= e(url('settings', ['tab' => 'countries'])) ?>">← All countries</a></p>
  <div class="card"><div class="card-head"><h2><?= e($c['name']) ?> – <?= e($c['region_label']) ?>s</h2><a class="btn btn-sm" href="<?= e(url('settings', ['tab' => 'countries', 'edit' => $c['id']])) ?>">Edit country settings</a></div>
    <div class="table-wrap"><table class="t cards"><thead><tr><th>Name</th><th>Code</th><th class="num">Tax % override</th><th><?= e($c['city_label']) ?>s</th><th>Active</th><th></th></tr></thead><tbody>
    <?php foreach ($regs as $r): ?><tr class="<?= $r['active'] ? '' : 'muted-row' ?>">
      <td class="card-title" data-label="Name"><b><?= e($r['name']) ?></b></td><td data-label="Code"><?= e($r['code'] ?? '') ?></td><td class="num" data-label="Tax"><?= $r['tax_rate'] !== null ? e((float)$r['tax_rate']) . '%' : '<span class="faint">default</span>' ?></td>
      <td data-label="Areas"><small class="muted"><?= e(mb_strimwidth(implode(', ', $areaMap[$r['id']] ?? []), 0, 90, '…')) ?: '—' ?></small></td><td data-label="Active"><?= $r['active'] ? '✔' : '—' ?></td>
      <td class="num"><div class="btn-group"><a class="btn btn-sm" href="<?= e(url('settings', ['tab' => 'countries', 'country' => $c['id'], 'region' => $r['id']])) ?>">Edit</a>
        <form method="post" action="<?= e(url('settings', ['tab' => 'countries'])) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="region_toggle"><input type="hidden" name="country" value="<?= $c['id'] ?>"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-ghost"><?= $r['active'] ? 'Deactivate' : 'Activate' ?></button></form>
        <form method="post" action="<?= e(url('settings', ['tab' => 'countries'])) ?>" class="inline-form" data-confirm="Delete this region?"><?= csrf_field() ?><input type="hidden" name="action" value="region_delete"><input type="hidden" name="country" value="<?= $c['id'] ?>"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete">✕</button></form></div></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
  <?php $er = $editR ? one('SELECT * FROM regions WHERE id = ? AND country_id = ?', [$editR, $c['id']]) : null; ?>
  <div class="grid g2">
    <form class="card" method="post" action="<?= e(url('settings', ['tab' => 'countries'])) ?>"><h2><?= $er ? 'Edit ' . e($er['name']) : 'Add ' . e(mb_strtolower($c['region_label'])) ?></h2><?= csrf_field() ?>
      <input type="hidden" name="action" value="region_save"><input type="hidden" name="country" value="<?= $c['id'] ?>"><input type="hidden" name="id" value="<?= (int)($er['id'] ?? 0) ?>">
      <div class="form-grid"><div class="field"><label class="req">Name</label><input type="text" name="name" value="<?= e($er['name'] ?? '') ?>" required></div>
        <div class="field"><label>Code</label><input type="text" name="code" value="<?= e($er['code'] ?? '') ?>" maxlength="10"></div>
        <div class="field"><label>Tax % (blank = country default)</label><input type="number" step="0.001" min="0" name="tax_rate" value="<?= e($er['tax_rate'] ?? '') ?>"></div>
        <div class="field"><label>Sort</label><input type="number" name="sort_order" value="<?= e($er['sort_order'] ?? 0) ?>"></div></div>
      <div class="form-actions"><button class="btn btn-primary">Save</button></div></form>
    <?php if ($er): ?>
    <form class="card" method="post" action="<?= e(url('settings', ['tab' => 'countries'])) ?>"><h2><?= e($c['city_label']) ?>s in <?= e($er['name']) ?></h2><?= csrf_field() ?>
      <input type="hidden" name="action" value="areas_save"><input type="hidden" name="country" value="<?= $c['id'] ?>"><input type="hidden" name="region_id" value="<?= $er['id'] ?>">
      <textarea name="areas" rows="10" placeholder="One per line"><?= e(implode("\n", $areaMap[$er['id']] ?? [])) ?></textarea>
      <p class="hint">Used as suggestions on the order form (staff can still type any area).</p>
      <div class="form-actions"><button class="btn btn-primary">Save list</button></div></form>
    <?php endif; ?>
  </div>

<?php elseif (isset($specs[$tab]) && int_in('confirm_delete') && ($cd = one("SELECT * FROM $tab WHERE id = ?", [int_in('confirm_delete')]))):
    $spec = $specs[$tab]; $usage = entity_usage($tab, (int)$cd['id']); ?>
  <div class="card danger-zone" style="max-width:720px"><h2><?= icon('alert') ?> Delete <?= e($spec['singular']) ?> “<?= e($cd['name'] ?? $cd['code'] ?? '') ?>”?</h2>
    <?php if ($usage): ?><p>This <?= e($spec['singular']) ?> is <b>in use</b>: <?= e(usage_text($usage)) ?>.</p>
    <p class="muted">Recommended: <b>deactivate</b> it – it disappears from pick lists but history stays intact. Or delete it with cascade:
      <?= e(['stores' => 'its orders are deleted too.', 'couriers' => 'orders are un-assigned; its COD collections, settlements and courier account are deleted.', 'statuses' => 'orders move to another status of the same stage.',
        'sources' => 'orders/expenses keep no source.', 'payment_types' => 'orders keep the payment code.', 'expense_categories' => 'its expenses are deleted.',
        'accounts' => 'its ledger entries and transfers are deleted; expenses are un-linked.', 'countries' => 'EVERYTHING in this workspace (orders, stores, products, couriers, accounts, expenses, regions) is deleted.'][$tab] ?? '') ?></p>
    <?php else: ?><p>Not in use – it can be deleted safely.</p><?php endif; ?>
    <div class="btn-group" style="align-items:flex-end">
      <?php if (!empty($cd['active']) && array_key_exists('active', $cd)): ?><form method="post" action="<?= e(url('settings', ['tab' => $tab])) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $cd['id'] ?>"><button class="btn btn-primary">Deactivate instead</button></form><?php endif; ?>
      <form method="post" action="<?= e(url('settings', ['tab' => $tab])) ?>" class="inline-form" data-confirm="Delete permanently<?= $usage ? ' with everything listed' : '' ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $usage ? 'cascade' : 'delete' ?>"><input type="hidden" name="id" value="<?= $cd['id'] ?>">
        <?php if ($usage): ?><input type="text" name="confirm" placeholder="Type DELETE" required pattern="DELETE" autocomplete="off" style="max-width:150px"><?php endif; ?>
        <button class="btn btn-danger"><?= icon('trash') ?><?= $usage ? 'Delete with cascade' : 'Delete' ?></button></form>
      <a class="btn" href="<?= e(url('settings', ['tab' => $tab])) ?>">Cancel</a>
    </div></div>
<?php elseif (isset($specs[$tab])):
    $spec = $specs[$tab];
    $scope = $spec['scope'] ?? '';
    $order = in_array($tab, ['couriers', 'accounts', 'expense_categories', 'currencies'], true) ? 'active DESC, ' . ($tab === 'currencies' ? 'code' : 'name') : 'sort_order, name';
    $customized = $scope === 'country_cfg' && (int)val("SELECT COUNT(*) FROM $tab WHERE country_id = ?", [$wsId]) > 0;
    if ($scope === 'country') $rows = all("SELECT * FROM $tab WHERE country_id = ? ORDER BY $order", [$wsId]);
    elseif ($scope === 'country_cfg') $rows = $customized ? all("SELECT * FROM $tab WHERE country_id = ? ORDER BY $order", [$wsId]) : all("SELECT * FROM $tab WHERE country_id IS NULL ORDER BY $order");
    else $rows = all("SELECT * FROM $tab ORDER BY $order");
    $edit = int_in('edit') ? one("SELECT * FROM $tab WHERE id = ?", [int_in('edit')]) : null;
    $showNew = $tab === 'countries' && (int_in('new') || !$edit);
?>
  <?php if ($scope === 'country'): ?><p class="muted"><?= e(($wsC['flag'] ?? '') . ' ' . ($wsC['name'] ?? '')) ?> workspace · <?= e($spec['label']) ?> here belong to this country only (currency <?= e($wsC['currency_code'] ?? '') ?>). Switch country at the top to manage another.</p><?php endif; ?>
  <?php if ($scope === 'country_cfg'): ?><div class="alert alert-info" style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap"><span><?= $customized ? '<b>' . e($wsC['name']) . '</b> uses its own ' . e(mb_strtolower($spec['label'])) . '.' : 'These ' . e(mb_strtolower($spec['label'])) . ' are <b>shared</b> by all countries without a custom list.' ?></span>
    <?php if (!$customized): ?><form method="post" action="<?= e(url('settings', ['tab' => $tab])) ?>" class="inline-form" data-confirm="Create a separate copy of this list for <?= e($wsC['name']) ?>? Its existing records are moved to the copies."><?= csrf_field() ?><input type="hidden" name="action" value="customize"><button class="btn btn-sm">Customize for <?= e($wsC['name']) ?></button></form><?php endif; ?></div><?php endif; ?>
  <?php if (!empty($spec['help'])): ?><p class="muted"><?= e($spec['help']) ?></p><?php endif; ?>
  <?php if ($tab === 'countries'): ?><div class="btn-group" style="margin-bottom:1rem"><?php if (!one("SELECT id FROM countries WHERE iso2 = 'US'")): ?><form method="post" action="<?= e(url('settings', ['tab' => 'countries'])) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="us_preset"><button class="btn">+ Add United States preset (50 states, ZIP, +1)</button></form><?php endif; ?></div><?php endif; ?>
  <div class="grid g-2-1">
    <div class="card"><div class="table-wrap"><table class="t cards"><thead><tr><?php foreach ($spec['list'] as $col): ?><th><?= e($spec['fields'][$col][1]) ?></th><?php endforeach; ?><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): $use = ($spec['in_use'])((int)$r['id']); ?><tr class="<?= ($r['active'] ?? 1) ? '' : 'muted-row' ?>">
      <?php foreach ($spec['list'] as $i => $col): ?><td class="<?= $i === 0 ? 'card-title' : '' ?>" data-label="<?= e($spec['fields'][$col][1]) ?>"><?= $i === 0 ? '<b>' . $fmtCell($col, $spec['fields'][$col], $r[$col]) . '</b>' : $fmtCell($col, $spec['fields'][$col], $r[$col]) ?><?= $i === 0 && !empty($r['is_demo']) ? ' <span class="tag tag-demo">demo</span>' : '' ?><?= $i === 0 && $tab === 'currencies' && $r['code'] === base_currency() ? ' <span class="tag">base</span>' : '' ?></td><?php endforeach; ?>
      <td class="num"><div class="btn-group">
        <?php if ($tab === 'countries'): ?><a class="btn btn-sm" href="<?= e(url('settings', ['tab' => 'countries', 'country' => $r['id']])) ?>">Regions</a><?php endif; ?>
        <a class="btn btn-sm" href="<?= e(url('settings', ['tab' => $tab, 'edit' => $r['id']])) ?>">Edit</a>
        <form method="post" action="<?= e(url('settings', ['tab' => $tab])) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-ghost"><?= ($r['active'] ?? 1) ? 'Deactivate' : 'Activate' ?></button></form>
        <form method="post" action="<?= e(url('settings', ['tab' => $tab])) ?>" class="inline-form" <?= $use ? '' : 'data-confirm="Delete permanently?"' ?>><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete" title="<?= $use ? 'In use – you will be asked to deactivate or cascade' : 'Delete' ?>"><?= icon('trash') ?></button></form>
      </div></td></tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="9" class="empty">Nothing yet.</td></tr><?php endif; ?>
    </tbody></table></div></div>
    <form class="card" method="post" enctype="multipart/form-data" action="<?= e(url('settings', ['tab' => $tab])) ?>"><h2><?= $edit ? 'Edit ' . e($spec['singular']) : ($tab === 'countries' ? 'Add country workspace' : 'Add ' . e($spec['singular'])) ?></h2><?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $tab === 'countries' && !$edit ? 'create' : 'save' ?>"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <?php if ($tab === 'countries' && !$edit): ?>
        <div class="field" style="margin-bottom:.6rem"><label>Copy settings from</label><select name="copy_from"><option value="">— start from shared defaults —</option><?php foreach (countries(false) as $cc): ?><option value="<?= $cc['id'] ?>"><?= e(($cc['flag'] ?? '') . ' ' . $cc['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field" style="margin-bottom:.6rem"><label class="check"><input type="checkbox" name="copy_statuses" value="1" checked> Copy order statuses (own editable list)</label>
          <label class="check"><input type="checkbox" name="copy_categories" value="1" checked> Copy expense categories</label>
          <label class="check"><input type="checkbox" name="copy_sources_regions" value="1"> Copy regions/areas too</label></div>
      <?php endif; ?>
      <?php foreach ($spec['fields'] as $k => $f): $val = $edit[$k] ?? ($f[0] === 'bool' && $k === 'active' ? 1 : ($k === 'decimals' ? 2 : ($k === 'color' ? '#14b8a6' : ($k === 'currency_code' || $k === 'currency' ? ($tab === 'countries' ? base_currency() : ws_currency()) : ($k === 'timezone' ? ($wsC['timezone'] ?? 'Asia/Dubai') : null))))); ?>
        <div class="field" style="margin-bottom:.6rem"><?php if ($f[0] !== 'bool'): ?><label class="<?= !empty($f['required']) ? 'req' : '' ?>"><?= e($f[1]) ?></label><?php endif; ?><?= $fieldInput($k, $f, $val) ?></div>
      <?php endforeach; ?>
      <div class="form-actions"><?php if ($edit): ?><a class="btn" href="<?= e(url('settings', ['tab' => $tab])) ?>">Cancel</a><?php endif; ?><button class="btn btn-primary">Save</button></div>
    </form>
  </div>
  <?php if ($tab === 'currencies'): $rates = all('SELECT * FROM exchange_rates ORDER BY currency_code, effective_date DESC'); ?>
  <div class="grid g2">
    <div class="card"><div class="card-head"><h2>Exchange rates → <?= e(base_currency()) ?></h2>
      <form method="post" action="<?= e(url('settings', ['tab' => 'currencies'])) ?>" class="inline-form" data-confirm="Re-apply the dated rates to all existing orders and expenses?"><?= csrf_field() ?><input type="hidden" name="action" value="recalc"><button class="btn btn-sm">Re-apply rates</button></form></div>
      <div class="table-wrap"><table class="t cards"><thead><tr><th>Currency</th><th>Effective from</th><th class="num">1 unit =</th><th>Note</th><th></th></tr></thead><tbody>
      <?php foreach ($rates as $r): ?><tr><td data-label="Currency"><?= e($r['currency_code']) ?></td><td data-label="From"><?= e(fmt_d($r['effective_date'])) ?></td><td class="num" data-label="Rate"><?= e(rtrim(rtrim(number_format((float)$r['rate_to_base'], 6), '0'), '.')) ?> <?= e(base_currency()) ?></td><td data-label="Note"><small><?= e($r['note'] ?? '') ?></small></td>
        <td class="num"><form method="post" action="<?= e(url('settings', ['tab' => 'currencies'])) ?>" class="inline-form" data-confirm="Delete this rate?"><?= csrf_field() ?><input type="hidden" name="action" value="rate_delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-sm btn-danger">✕</button></form></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <p class="hint">Orders and expenses store the rate valid on their date; reports convert with it. Latest rate on/before the date wins.</p></div>
    <form class="card" method="post" action="<?= e(url('settings', ['tab' => 'currencies'])) ?>"><h2>Add rate</h2><?= csrf_field() ?><input type="hidden" name="action" value="rate">
      <div class="form-grid"><div class="field"><label>Currency</label><select name="currency_code"><?php foreach (lookup('currencies') as $c) if ($c['code'] !== base_currency()): ?><option><?= e($c['code']) ?></option><?php endif; ?></select></div>
        <div class="field"><label class="req">1 unit = ? <?= e(base_currency()) ?></label><input type="number" step="0.00000001" min="0" name="rate" required></div>
        <div class="field"><label>Effective date</label><input type="date" name="effective_date" value="<?= e(today()) ?>"></div>
        <div class="field"><label>Note</label><input type="text" name="note"></div></div>
      <div class="form-actions"><button class="btn btn-primary">Save rate</button></div></form>
  </div>
  <?php endif; ?>
<?php endif;
view('raw', ['html' => ob_get_clean(), 'title' => 'Settings']);
