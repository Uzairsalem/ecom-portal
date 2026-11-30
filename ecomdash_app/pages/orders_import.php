<?php
require_perm('orders.import');
$wsC = ws();
$slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', (string)($wsC['iso2'] ?? 'ws')));
if (isset($_GET['template'])) {
    log_activity('orders.template', 'order', null, ['format' => $_GET['template'], 'country' => $wsC['name'] ?? '']);
    if ($_GET['template'] === 'csv') send_table(import_template_rows(), "orders-import-template-$slug", 'csv');
    send_download(import_template_xlsx(), "orders-import-template-$slug.xlsx", 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
}
$step = str_in('step', 'upload');
$token = preg_replace('/[^a-f0-9]/', '', str_in('token'));
$cacheFile = fn($t) => storage_path('cache/import_' . $t . '.json');
$stores = allowed_stores();
$load = function () use ($token, $cacheFile) {
    if (!$token || !is_file($cacheFile($token)) || ($_SESSION['import'][$token] ?? null) === null) { flash('error', 'Import session expired. Upload the file again.'); redirect('orders/import'); }
    return json_decode((string)file_get_contents($cacheFile($token)), true);
};
foreach (glob(storage_path('cache/import_*.json')) ?: [] as $old) if (filemtime($old) < time() - 86400) @unlink($old);
$required = function (array $map, array $opts): array {
    $fields = array_values($map);
    $missing = array_diff(['customer_name', 'phone', 'region'], $fields);
    if (!in_array('items', $fields, true) && !in_array('sku', $fields, true)) $missing[] = 'SKU or Items';
    if (($opts['date_mode'] ?? '') === 'column' && !in_array('order_date', $fields, true)) $missing[] = 'Order date (or choose a date override)';
    return $missing;
};

if (is_post() && $step === 'upload') {
    try {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new ValidationError(['Choose a CSV or XLSX file.']);
        if ($f['size'] > 10 * 1024 * 1024) throw new ValidationError(['File is larger than 10 MB.']);
        if (!isset($stores[int_in('store_id')])) throw new ValidationError(['Choose a store of this country.']);
        $rows = tabular_read($f['tmp_name'], $f['name']);
        if (count($rows) < 2) throw new ValidationError(['The file has no data rows.']);
        if (count($rows) > 5001) throw new ValidationError(['Maximum 5000 rows per import.']);
        $t = bin2hex(random_bytes(12));
        if (!is_dir(storage_path('cache'))) @mkdir(storage_path('cache'), 0775, true);
        file_put_contents($cacheFile($t), json_encode(['rows' => $rows, 'name' => $f['name']]));
        $opts = ['store_id' => int_in('store_id'), 'date_mode' => str_in('date_mode', 'column'), 'fixed_date' => str_in('fixed_date'), 'default_status_id' => int_in('default_status_id'), 'country' => current_country_id()];
        $_SESSION['import'][$t] = $opts;
        $_SESSION['import_last_opts'] = $opts;
        $map = import_guess_mapping($rows[0]);
        $_SESSION['import_map'][$t] = $map;
        // template headers recognised → skip straight to the preview
        redirect('orders/import', ['step' => $required($map, $opts) ? 'map' : 'preview', 'token' => $t]);
    } catch (ValidationError $e) { flash('error', implode(' ', $e->errors)); redirect('orders/import'); }
    catch (Throwable $e) { flash('error', 'Could not read the file: ' . $e->getMessage()); redirect('orders/import'); }
}

$title = 'Import orders';
ob_start();
echo '<div class="page-head"><h1>Import orders <small class="muted" style="font-size:.9rem">' . e(($wsC['flag'] ?? '') . ' ' . ($wsC['name'] ?? '')) . '</small></h1><div class="btn-group">'
    . '<a class="btn btn-primary-soft" data-no-pjax href="' . e(url('orders/import', ['template' => 'xlsx'])) . '">' . icon('download') . 'Download template (.xlsx)</a>'
    . '<a class="btn" data-no-pjax href="' . e(url('orders/import', ['template' => 'csv'])) . '">' . icon('download') . 'CSV template</a></div></div>';
$steps = ['upload' => '1. Upload', 'map' => '2. Map columns', 'preview' => '3. Preview & fix', 'commit' => '4. Done'];
echo '<div class="tabs">';
foreach ($steps as $k => $v) echo '<a class="' . ($k === $step || ($k === 'preview' && $step === 'errors') ? 'on' : '') . '">' . e($v) . '</a>';
echo '</div>';

if ($step === 'upload') { $last = $_SESSION['import_last_opts'] ?? []; ?>
<div class="grid g-2-1">
<form class="card" method="post" enctype="multipart/form-data" action="<?= e(url('orders/import', ['step' => 'upload'])) ?>">
  <?= csrf_field() ?>
  <div class="form-grid">
    <div class="field span2"><label class="req">File (.xlsx or .csv, max 5000 rows)</label><input type="file" name="file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required></div>
    <div class="field"><label class="req">Default store</label><select name="store_id" required><?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" <?= (int)($last['store_id'] ?? selected_store()) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?> (<?= e($s['currency_code']) ?>)</option><?php endforeach; ?></select><div class="hint">Rows with a Store column value use that store instead.</div></div>
    <div class="field"><label>Default status (if the Status cell is empty)</label><select name="default_status_id"><option value="">Raw Lead</option><?php foreach (statuses(true) as $s): ?><option value="<?= $s['id'] ?>" <?= (int)($last['default_status_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Order date</label><select name="date_mode">
      <?php foreach (['column' => 'From the Order date column', 'fixed' => 'Override: all rows on a specific date', 'now' => 'Use the import time'] as $k => $v): ?><option value="<?= $k ?>" <?= ($last['date_mode'] ?? 'column') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="field"><label>Override date</label><input type="date" name="fixed_date" value="<?= e($last['fixed_date'] ?? today()) ?>" max="<?= e(today()) ?>"><div class="hint">Used with "Override" – e.g. to import yesterday's orders.</div></div>
  </div>
  <div class="form-actions"><button class="btn btn-primary"><?= icon('upload') ?>Upload &amp; check →</button></div>
</form>
<div class="card"><h2>How it works</h2>
  <ol class="muted" style="padding-left:1.1rem;line-height:1.7">
    <li><b>Download the template</b> – it is generated for <?= e($wsC['name'] ?? '') ?> with dropdowns for store, <?= e(mb_strtolower($wsC['region_label'] ?? 'region')) ?>, SKU, payment, source, courier and status, plus an <i>Instructions</i> sheet.</li>
    <li>Fill one row per order and upload it. Template headers are mapped automatically (other files go through a mapping step).</li>
    <li>Review the preview: rows with problems are highlighted with the reason.</li>
    <li>Import only the valid rows, or download the <b>error report</b>, fix it and upload it again.</li>
  </ol>
  <p class="hint">Several products in one order: use the Items column, e.g. <code>SKU-1:2:149|SKU-2:1</code> (sku:qty:price).</p>
</div>
</div>
<?php
} elseif ($step === 'map') {
    $data = $load();
    $opts = $_SESSION['import'][$token];
    $headers = $data['rows'][0];
    $guess = $_SESSION['import_map'][$token] ?? import_guess_mapping($headers);
    $miss = $required($guess, $opts);
    ?>
<?php if ($miss): ?><div class="alert alert-warn">Some required fields could not be matched automatically: <b><?= e(implode(', ', $miss)) ?></b>. Pick the right column below.</div><?php endif; ?>
<form class="card" method="post" action="<?= e(url('orders/import', ['step' => 'preview', 'token' => $token])) ?>">
  <?= csrf_field() ?>
  <p class="muted"><b><?= e($data['name']) ?></b> · <?= count($data['rows']) - 1 ?> data rows · default store <b><?= e($stores[$opts['store_id']]['name'] ?? '?') ?></b> · dates: <b><?= e(['column' => 'from column', 'fixed' => 'override ' . $opts['fixed_date'], 'now' => 'import time'][$opts['date_mode']] ?? '') ?></b></p>
  <div class="table-wrap"><table class="t cards"><thead><tr><th>File column</th><th>Sample values</th><th>Maps to</th></tr></thead><tbody>
  <?php foreach ($headers as $i => $h): $samples = array_filter(array_map(fn($r) => $r[$i] ?? '', array_slice($data['rows'], 1, 3)), fn($v) => $v !== ''); ?>
    <tr><td class="card-title" data-label="Column"><b><?= e($h !== '' ? $h : 'Column ' . ($i + 1)) ?></b></td>
      <td data-label="Sample"><small class="muted"><?= e(mb_strimwidth(implode(' · ', $samples), 0, 90, '…')) ?></small></td>
      <td data-label="Maps to"><select name="map[<?= $i ?>]"><option value="">— ignore —</option><?php foreach (import_fields() as $k => $v): ?><option value="<?= $k ?>" <?= ($guess[$i] ?? '') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <div class="form-actions"><a class="btn" href="<?= e(url('orders/import')) ?>">← Start over</a><button class="btn btn-primary">Validate &amp; preview →</button></div>
</form>
<?php
} elseif (in_array($step, ['preview', 'commit', 'errors'], true)) {
    $data = $load();
    $opts = $_SESSION['import'][$token];
    if ((int)($opts['country'] ?? 0) !== current_country_id()) { flash('error', 'This import belongs to another country workspace.'); redirect('orders/import'); }
    if ($step === 'preview' && is_post()) {
        $map = array_filter(array_map('strval', (array)($_POST['map'] ?? [])));
        $_SESSION['import_map'][$token] = $map;
    } else {
        $map = $_SESSION['import_map'][$token] ?? [];
    }
    $fields = array_values($map);
    if (count($fields) !== count(array_unique($fields))) { flash('error', 'Each field can only be mapped once.'); redirect('orders/import', ['step' => 'map', 'token' => $token]); }
    if ($miss = $required($map, $opts)) { flash('error', 'Map the required fields: ' . implode(', ', $miss)); redirect('orders/import', ['step' => 'map', 'token' => $token]); }
    $assoc = import_apply_mapping($data['rows'], $map, true);
    $v = import_validate($assoc, $opts);
    if ($step === 'errors') {
        $rep = import_error_report($data['rows'], $v);
        send_table($rep, 'import-errors-' . date('Ymd-His'), str_in('fmt') === 'csv' ? 'csv' : 'xlsx');
    }
    if ($step === 'commit') {
        if (!is_post()) redirect('orders/import', ['step' => 'preview', 'token' => $token]);
        $res = import_commit($v, !isset($_POST['include_dupes']));
        $errCount = count($v['errors']);
        if (!$errCount) { @unlink($cacheFile($token)); unset($_SESSION['import'][$token], $_SESSION['import_map'][$token]); }
        ?>
        <div class="card"><h2>Import finished</h2>
          <p><b class="pos"><?= count($res['created']) ?></b> order(s) created<?= $res['failed'] ? ', <b class="neg">' . count($res['failed']) . '</b> failed' : '' ?><?= $errCount ? ', <b class="neg">' . $errCount . '</b> invalid row(s) not imported' : '' ?>.</p>
          <?php foreach ($res['failed'] as [$line, $msg]): ?><div class="alert alert-error">Row <?= (int)$line ?>: <?= e($msg) ?></div><?php endforeach; ?>
          <div class="btn-group"><a class="btn btn-primary" href="<?= e(url('orders', ['preset' => 'all', 'sort' => 'new'])) ?>">View orders</a>
            <?php if ($errCount): ?><a class="btn" data-no-pjax href="<?= e(url('orders/import', ['step' => 'errors', 'token' => $token, 'fmt' => 'xlsx'])) ?>"><?= icon('download') ?>Download the <?= $errCount ?> rows to fix (.xlsx)</a><?php endif; ?>
            <a class="btn" href="<?= e(url('orders/import')) ?>">Import another file</a></div>
        </div>
        <?php
    } else {
        $errByLine = []; foreach ($v['errors'] as $er) $errByLine[$er[0]] = $er;
        $okByLine = []; foreach ($v['ok'] as $ok) $okByLine[$ok[0]] = $ok;
        $only = str_in('only') === 'errors';
        $cols = array_values(array_unique(array_merge(['order_date', 'store', 'customer_name', 'phone', 'region'], array_intersect(array_keys(import_fields()), $fields))));
        $cols = array_values(array_filter($cols, fn($c) => in_array($c, $fields, true)));
        $shown = 0;
        $toImport = count($v['ok']) - (int)$v['dupes'];
        ?>
        <div class="kpis">
          <div class="kpi"><div class="k-label">Rows in file</div><div class="k-val"><?= count($assoc) ?></div></div>
          <div class="kpi"><div class="k-label">Valid</div><div class="k-val pos"><?= count($v['ok']) ?></div></div>
          <div class="kpi"><div class="k-label">With errors</div><div class="k-val <?= $v['errors'] ? 'neg' : '' ?>"><?= count($v['errors']) ?></div></div>
          <div class="kpi"><div class="k-label">Duplicates in file</div><div class="k-val"><?= (int)$v['dupes'] ?></div></div>
        </div>
        <?php if ($v['errors']): ?><div class="alert alert-warn" style="display:flex;gap:.8rem;flex-wrap:wrap;align-items:center"><span><b><?= count($v['errors']) ?></b> row(s) have problems (highlighted in red). Import the valid rows now and fix the rest later, or fix the file and upload it again.</span>
          <span class="btn-group"><a class="btn btn-sm" data-no-pjax href="<?= e(url('orders/import', ['step' => 'errors', 'token' => $token, 'fmt' => 'xlsx'])) ?>"><?= icon('download') ?>Error report .xlsx</a><a class="btn btn-sm" data-no-pjax href="<?= e(url('orders/import', ['step' => 'errors', 'token' => $token, 'fmt' => 'csv'])) ?>">.csv</a>
          <a class="btn btn-sm" href="<?= e(url('orders/import', ['step' => 'preview', 'token' => $token, 'only' => $only ? null : 'errors'])) ?>"><?= $only ? 'Show all rows' : 'Show only errors' ?></a></span></div><?php endif; ?>
        <div class="card"><div class="card-head"><h2>Preview</h2><a class="btn btn-sm btn-ghost" href="<?= e(url('orders/import', ['step' => 'map', 'token' => $token])) ?>">Adjust column mapping</a></div>
        <div class="table-wrap"><table class="t cards import-preview"><thead><tr><th>Row</th><th>Result</th><?php foreach ($cols as $c): ?><th><?= e(preg_replace('/\s*\(.*|\s*\*$/', '', import_fields()[$c])) ?></th><?php endforeach; ?><th>Total</th></tr></thead><tbody>
          <?php foreach ($assoc as $r): $line = $r['_line']; $er = $errByLine[$line] ?? null; if ($only && !$er) continue; if (++$shown > 500) break;
            $pr = null; if (!$er) { try { $pr = order_prepare($okByLine[$line][1]); } catch (Throwable $x) { } } $dup = !$er && !empty($okByLine[$line][2]); ?>
          <tr class="<?= $er ? 'row-err' : 'row-ok' ?>"><td data-label="Row"><?= (int)$line ?></td>
            <td class="import-result" data-label="Result"><?= $er ? '<span class="neg">' . e(implode(' ', $er[1])) . '</span>' : ($dup ? '<span class="tag tag-demo">duplicate</span>' : '<span class="pos">✔ ready</span>') ?></td>
            <?php foreach ($cols as $c): $bad = $er && (!empty($er[3][$c]) || ($c === 'sku' && !empty($er[3]['items'])) || ($c === 'items' && !empty($er[3]['sku']))); ?><td data-label="<?= e(import_fields()[$c]) ?>"><span class="<?= $bad ? 'cell-err' : '' ?>"><?= e(mb_strimwidth((string)($r[$c] ?? ''), 0, 40, '…')) ?: ($bad ? '<i class="faint">empty</i>' : '') ?></span></td><?php endforeach; ?>
            <td class="num" data-label="Total"><?= $pr ? money($pr['row']['total'], $pr['row']['currency']) : '—' ?></td>
</tr>
          <?php endforeach; ?>
          <?php if ($shown > 500): ?><tr><td colspan="<?= count($cols) + 3 ?>" class="empty">Showing the first 500 rows.</td></tr><?php endif; ?>
        </tbody></table></div></div>
        <form class="card" method="post" action="<?= e(url('orders/import', ['step' => 'commit', 'token' => $token])) ?>"><?= csrf_field() ?>
          <?php if ($v['dupes']): ?><label class="check"><input type="checkbox" name="include_dupes" value="1"> Also import <?= (int)$v['dupes'] ?> duplicate row(s)</label><?php endif; ?>
          <div class="form-actions"><a class="btn" href="<?= e(url('orders/import')) ?>"><?= icon('upload') ?>Fix &amp; re-upload</a>
          <button class="btn btn-primary" <?= $v['ok'] ? '' : 'disabled' ?>>Import <?= $toImport ?> valid order(s)<?= $v['errors'] ? ' – skip ' . count($v['errors']) . ' with errors' : '' ?></button></div>
        </form>
    <?php }
}
view('raw', ['html' => ob_get_clean(), 'title' => $title]);
