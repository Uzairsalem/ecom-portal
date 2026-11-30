<?php
declare(strict_types=1);

/* ---------------- Generic tabular IO ---------------- */

function csv_build(array $rows): string
{
    $fh = fopen('php://temp', 'w+');
    fwrite($fh, "\xEF\xBB\xBF");
    foreach ($rows as $r) {
        // neutralise spreadsheet formula injection
        $r = array_map(fn($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) && !is_numeric($v) && !preg_match('/^\+\d{6,15}$/', $v) ? "'" . $v : $v, $r);
        fputcsv($fh, $r, ',', '"', '\\');
    }
    rewind($fh);
    return (string)stream_get_contents($fh);
}

function csv_parse_file(string $path): array
{
    $data = (string)file_get_contents($path);
    if (str_starts_with($data, "\xEF\xBB\xBF")) $data = substr($data, 3);
    if (!mb_check_encoding($data, 'UTF-8')) $data = mb_convert_encoding($data, 'UTF-8', 'Windows-1252');
    $first = strtok($data, "\n") ?: '';
    $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
    $fh = fopen('php://temp', 'w+');
    fwrite($fh, $data);
    rewind($fh);
    $rows = [];
    while (($r = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
        if ($r === [null]) continue;
        $rows[] = array_map(fn($v) => trim((string)$v), $r);
    }
    return $rows;
}

/** Read an uploaded CSV/XLSX into rows. */
function tabular_read(string $path, string $originalName): array
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($ext === 'xlsx') return XlsxLite::readFile($path);
    if (in_array($ext, ['csv', 'txt'], true)) return csv_parse_file($path);
    throw new ValidationError(['Upload a .csv or .xlsx file (old .xls is not supported – save as .xlsx).']);
}

function send_download(string $content, string $filename, string $mime): never
{
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
    header('Content-Length: ' . strlen($content));
    header('Cache-Control: private, no-store');
    echo $content;
    exit;
}

function send_table(array $rows, string $basename, string $format = 'csv'): never
{
    if ($format === 'xlsx') send_download(XlsxLite::build($rows), $basename . '.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    send_download(csv_build($rows), $basename . '.csv', 'text/csv; charset=utf-8');
}

/* ---------------- Order import ---------------- */

function import_fields(): array
{
    return [
        'order_date' => 'Order date', 'store' => 'Store', 'customer_name' => 'Customer name *', 'phone' => 'Phone *', 'alt_phone' => 'Alt phone',
        'region' => 'Region / Emirate / State *', 'area' => 'Area / City', 'postal_code' => 'Postal / ZIP code',
        'address' => 'Address', 'landmark' => 'Landmark', 'sku' => 'SKU (single item)', 'qty' => 'Qty (single item)', 'unit_price' => 'Unit price (single item)',
        'items' => 'Items (SKU:qty:price|SKU:qty)', 'discount' => 'Discount', 'delivery_charge' => 'Delivery charge', 'payment_type' => 'Payment type',
        'source' => 'Source', 'campaign' => 'Campaign / ad', 'courier' => 'Courier', 'tracking_no' => 'Tracking no', 'status' => 'Status',
        'agent' => 'Agent (email or name)', 'notes' => 'Notes',
    ];
}

/** Template columns for a country workspace: field => [header, required (yes|yes*|no), description, allowed values|null]. */
function import_template_columns(?int $cid = null): array
{
    $cid = $cid ?? current_country_id();
    $c = country($cid) ?? [];
    $cur = $c['currency_code'] ?? ws_currency();
    $rl = $c['region_label'] ?? 'Region';
    $stores = array_values(array_column(allowed_stores(true, $cid), 'name'));
    $products = all('SELECT sku, name, sale_price FROM products WHERE country_id = ? AND active = 1 ORDER BY sku', [$cid]);
    $regions = array_values(array_column(regions_for($cid), 'name'));
    $couriers = array_values(array_column(ws_lookup('couriers', true, $cid), 'name'));
    $statuses = array_values(array_column(statuses(true, $cid), 'name'));
    $payments = array_values(payment_types(true));
    $sources = array_values(array_column(lookup('sources'), 'name'));
    return [
        'order_date' => ['Order date', 'yes*', 'YYYY-MM-DD HH:MM (e.g. ' . today() . ' 14:30) or DD/MM/YYYY; Excel date cells also work. *Not needed if you pick a date override on the import screen.', null],
        'store' => ['Store', 'no', 'Store name. Empty = the store picked on the import screen.', $stores],
        'customer_name' => ['Customer name', 'yes', 'Full name.', null],
        'phone' => ['Phone', 'yes', 'Local or international, e.g. ' . ($c['phone_example'] ?? '') . '. Normalised automatically; duplicates/blacklist are flagged.', null],
        'alt_phone' => ['Alt phone', 'no', 'Second number.', null],
        'region' => [$rl, 'yes', $rl . ' – must match the list (case-insensitive).', $regions],
        'area' => [$c['city_label'] ?? 'Area', 'no', 'Free text.', null],
        'postal_code' => [$c['postal_label'] ?? 'Postal code', !empty($c['postal_required']) ? 'yes' : 'no', !empty($c['postal_enabled']) ? 'Postal / ZIP code.' : 'Not used in this country.', null],
        'address' => ['Address', 'no', 'Building / villa, street.', null],
        'landmark' => ['Landmark', 'no', 'Nearby landmark for the courier.', null],
        'sku' => ['SKU', 'yes*', 'Product SKU (single-item order). *Or use the Items column for several products.', array_values(array_column($products, 'sku'))],
        'qty' => ['Qty', 'no', 'Quantity for the SKU (default 1).', null],
        'unit_price' => ['Unit price', 'no', "Price per unit in $cur. Empty = product sale price.", null],
        'items' => ['Items', 'no', 'Several products in one cell: SKU:qty:price|SKU:qty (price optional). Leave SKU/Qty empty when used.', null],
        'discount' => ['Discount', 'no', "Order discount in $cur.", null],
        'delivery_charge' => ['Delivery charge', 'no', "Charged to the customer in $cur. Empty = default (" . setting('default_delivery_charge', '0') . ').', null],
        'payment_type' => ['Payment type', 'no', 'Empty = COD.', $payments],
        'source' => ['Source', 'no', 'Where the order came from.', $sources],
        'campaign' => ['Campaign', 'no', 'Ad / campaign name (free text).', null],
        'courier' => ['Courier', 'no', 'Delivery partner.', $couriers],
        'tracking_no' => ['Tracking no', 'no', 'AWB / tracking number.', null],
        'status' => ['Status', 'no', 'Empty = default status chosen on the import screen.', $statuses],
        'agent' => ['Agent', 'no', 'Staff email or name to assign.', null],
        'notes' => ['Notes', 'no', 'Free text.', null],
    ];
}

/** CSV template (header + one example row) for the current workspace. */
function import_template_rows(?int $cid = null): array
{
    $cols = import_template_columns($cid);
    return [array_values(array_column($cols, 0)), import_template_example($cols, $cid)];
}

function import_template_example(array $cols, ?int $cid = null): array
{
    $cid = $cid ?? current_country_id();
    $c = country($cid) ?? [];
    $first = fn($k, $d = '') => $cols[$k][3][0] ?? $d;
    $sku = $first('sku', 'SKU-1');
    $price = val('SELECT sale_price FROM products WHERE sku = ? AND country_id = ?', [$sku, $cid]);
    $ex = [
        'order_date' => today() . ' 10:30', 'store' => $first('store'), 'customer_name' => 'Ahmed Khan', 'phone' => $c['phone_example'] ?? '', 'alt_phone' => '',
        'region' => $first('region'), 'area' => '', 'postal_code' => '', 'address' => 'Villa 12, Street 5', 'landmark' => 'Near the mall',
        'sku' => $sku, 'qty' => '1', 'unit_price' => $price !== null ? (string)(float)$price : '', 'items' => '', 'discount' => '0', 'delivery_charge' => '',
        'payment_type' => $cols['payment_type'][3][0] ?? 'COD', 'source' => in_array('Facebook', $cols['source'][3] ?? [], true) ? 'Facebook' : $first('source'),
        'campaign' => 'Summer sale – video 1', 'courier' => '', 'tracking_no' => '', 'status' => $first('status'), 'agent' => '', 'notes' => 'Call after 6pm',
    ];
    return array_map(fn($k) => $ex[$k] ?? '', array_keys($cols));
}

/** Real .xlsx template: Orders sheet (headers, example row, dropdowns), Instructions sheet, hidden Lists sheet. */
function import_template_xlsx(?int $cid = null): string
{
    $cid = $cid ?? current_country_id();
    $c = country($cid) ?? [];
    $cols = import_template_columns($cid);
    $keys = array_keys($cols);
    $lists = []; $val = [];
    foreach ($keys as $i => $k) {
        $opts = $cols[$k][3];
        if (!$opts) continue;
        $L = XlsxLite::colName(count($lists));
        $lists[] = array_merge([$cols[$k][0]], $opts);
        $colL = XlsxLite::colName($i);
        $val[] = ['sqref' => "{$colL}2:{$colL}2000", 'formula' => 'Lists!$' . $L . '$2:$' . $L . '$' . (count($opts) + 1),
            'title' => $cols[$k][0], 'prompt' => 'Pick from the list (see Instructions).'];
    }
    $listRows = [];
    $h = $lists ? max(array_map('count', $lists)) : 0;
    for ($r = 0; $r < $h; $r++) { $row = []; foreach ($lists as $l) $row[] = $l[$r] ?? ''; $listRows[] = $row; }
    $headerStyles = [];
    foreach ($keys as $i => $k) $headerStyles[$i] = $cols[$k][1] === 'no' ? 3 : 2;
    $wide = ['order_date' => 18, 'customer_name' => 22, 'phone' => 18, 'address' => 28, 'items' => 26, 'notes' => 24, 'campaign' => 22, 'store' => 22];
    $widths = array_map(fn($k) => $wide[$k] ?? 15, $keys);
    $textCols = array_keys(array_intersect($keys, ['order_date', 'phone', 'alt_phone', 'postal_code', 'sku', 'tracking_no', 'items']));
    $ins = [
        [app_name() . ' – order import template', '', '', ''],
        ['Workspace: ' . ($c['name'] ?? '') . ' · currency ' . ($c['currency_code'] ?? '') . ' · generated ' . date('Y-m-d H:i'), '', '', ''],
        ['Fill the Orders sheet (one row per order), keep the header row, delete the example row, then upload it on Orders › Import orders. Teal headers are required.', '', '', ''],
        ['Dates: YYYY-MM-DD HH:MM (24h) or DD/MM/YYYY – or choose "Override: all rows on a specific date" when importing.', '', '', ''],
        ['', '', '', ''],
        ['Column', 'Required', 'Format / notes', 'Allowed values'],
    ];
    foreach ($cols as $k => [$hdr, $req, $desc, $opts]) {
        $ins[] = [$hdr, $req === 'yes' ? 'Required' : ($req === 'yes*' ? 'Required (see note)' : 'Optional'), $desc,
            $opts ? implode(', ', array_slice($opts, 0, 80)) . (count($opts) > 80 ? ' …' : '') : ($opts === [] ? '(none set up yet)' : '—')];
    }
    return XlsxLite::buildWorkbook([
        ['name' => 'Orders', 'rows' => [array_values(array_column($cols, 0)), import_template_example($cols, $cid)], 'freeze' => true, 'header_styles' => $headerStyles,
            'cols' => $widths, 'validations' => $val, 'text_cols' => $textCols],
        ['name' => 'Instructions', 'rows' => $ins, 'cols' => [24, 20, 70, 70], 'row_styles' => [0 => 5, 5 => 2]],
        ['name' => 'Lists', 'rows' => $listRows, 'freeze' => true, 'state' => 'hidden'],
    ]);
}

/** Guess mapping header index => field key. */
function import_guess_mapping(array $headers): array
{
    $aliases = [
        'order_date' => ['order date', 'date', 'created', 'created at', 'order_date', 'order time'],
        'customer_name' => ['customer', 'customer name', 'name', 'full name', 'customer_name', 'consignee'],
        'phone' => ['phone', 'mobile', 'phone number', 'contact', 'whatsapp', 'tel'],
        'alt_phone' => ['alt phone', 'alternate phone', 'phone 2', 'alt_phone', 'second phone'],
        'store' => ['store', 'store name', 'shop'], 'region' => ['emirate', 'region', 'state', 'province', 'city emirate', 'governorate'],
        'area' => ['area', 'city', 'town', 'district', 'area / city', 'city / district', 'city / area'], 'postal_code' => ['zip', 'zip code', 'postal', 'postal code', 'postcode', 'postal_code', 'p.o. box'],
        'address' => ['address', 'street', 'address line', 'full address'], 'landmark' => ['landmark', 'nearby'],
        'items' => ['items', 'products', 'line items'], 'sku' => ['sku', 'product sku', 'product code', 'product'],
        'qty' => ['qty', 'quantity', 'pcs', 'pieces'], 'unit_price' => ['price', 'unit price', 'unit_price', 'sale price'],
        'discount' => ['discount'], 'delivery_charge' => ['delivery', 'delivery charge', 'shipping', 'delivery_charge', 'shipping fee'],
        'payment_type' => ['payment', 'payment type', 'payment method', 'payment_type'], 'source' => ['source', 'platform', 'channel'],
        'campaign' => ['campaign', 'ad', 'ad name', 'campaign name'], 'courier' => ['courier', 'delivery partner', 'carrier'],
        'tracking_no' => ['tracking', 'tracking no', 'awb', 'tracking number', 'tracking_no'], 'status' => ['status', 'order status'],
        'agent' => ['agent', 'agent email', 'staff', 'assigned to'], 'notes' => ['notes', 'note', 'remarks', 'comment', 'comments'],
    ];
    $wc = ws();
    foreach (['region' => 'region_label', 'area' => 'city_label', 'postal_code' => 'postal_label'] as $f => $lbl) if (!empty($wc[$lbl])) $aliases[$f][] = mb_strtolower($wc[$lbl]);
    $map = [];
    $used = [];
    foreach ($headers as $i => $h) {
        $n = mb_strtolower(trim(preg_replace('/[\s_*]+/', ' ', (string)$h)));
        foreach ($aliases as $field => $list) {
            if (isset($used[$field])) continue;
            if ($n === $field || in_array($n, $list, true) || $n === str_replace('_', ' ', $field)) { $map[$i] = $field; $used[$field] = true; break; }
        }
    }
    return $map;
}

/**
 * Convert one mapped row into order input. Returns [orderInput|null, errors[]].
 * $opts: store_id, date_mode ('column'|'fixed'|'now'), fixed_date (Y-m-d), default_status_id
 */
function import_row_to_order(array $r, array $opts): array
{
    $err = []; $ef = [];
    $bad = function (string $field, string $msg) use (&$err, &$ef) { $err[] = $msg; $ef[$field] = true; };
    $storeId = (int)($opts['store_id'] ?? 0);
    $store = one('SELECT * FROM stores WHERE id = ?', [$storeId]);
    $countryId = (int)($store['country_id'] ?? 0) ?: current_country_id();
    if (!empty($r['store'])) {
        $st = one('SELECT * FROM stores WHERE country_id = ? AND LOWER(name) = ?', [$countryId, mb_strtolower($r['store'])]);
        if ($st && user_can_store((int)$st['id'])) { $store = $st; $storeId = (int)$st['id']; }
        else $bad('store', "Unknown store '{$r['store']}' in this country.");
    }
    if (!$store) return [null, ['Store not found.'], ['store' => true]];
    $items = [];
    $parseItem = function (string $sku, $qty, $price, string $field) use (&$items, $bad, $countryId) {
        $p = one('SELECT * FROM products WHERE sku = ? AND country_id = ?', [strtoupper(trim($sku)), $countryId]);
        if (!$p) { $bad($field, "Unknown SKU '$sku'."); return; }
        if ($qty !== '' && $qty !== null && (int)$qty < 1) { $bad('qty', 'Quantity must be at least 1.'); return; }
        $items[] = ['product_id' => $p['id'], 'qty' => (int)($qty ?: 1), 'unit_price' => $price === '' || $price === null ? $p['sale_price'] : (float)str_replace(',', '', (string)$price)];
    };
    if (!empty($r['items'])) {
        foreach (preg_split('/[|;\n]+/', $r['items']) as $part) {
            $part = trim($part);
            if ($part === '') continue;
            $bits = array_map('trim', explode(':', $part));
            $parseItem($bits[0], $bits[1] ?? 1, $bits[2] ?? '', 'items');
        }
    } elseif (!empty($r['sku'])) {
        $parseItem($r['sku'], $r['qty'] ?? 1, $r['unit_price'] ?? '', 'sku');
    } else {
        $bad('sku', 'No items (fill the SKU or Items column).');
    }
    $pt = 'cod';
    if (!empty($r['payment_type'])) {
        $v = mb_strtolower($r['payment_type']);
        $found = null;
        foreach (payment_types(false) as $code => $name) if ($v === $code || $v === mb_strtolower($name)) $found = $code;
        if (!$found && in_array($v, ['cash on delivery', 'cash'], true)) $found = 'cod';
        if (!$found && in_array($v, ['paid', 'online', 'card', 'prepaid'], true)) $found = 'online';
        if ($found) $pt = $found; else $bad('payment_type', "Unknown payment type '{$r['payment_type']}'.");
    }
    $sourceId = null;
    if (!empty($r['source'])) {
        $sourceId = (int)val('SELECT id FROM sources WHERE LOWER(name) = ?', [mb_strtolower($r['source'])]);
        if (!$sourceId) $sourceId = (int)val('SELECT id FROM sources WHERE LOWER(name) LIKE ?', [mb_strtolower($r['source']) . '%']);
        if (!$sourceId) $bad('source', "Unknown source '{$r['source']}'.");
    }
    $courierId = null;
    if (!empty($r['courier'])) {
        $courierId = (int)val('SELECT id FROM couriers WHERE country_id = ? AND LOWER(name) = ?', [$countryId, mb_strtolower($r['courier'])]);
        if (!$courierId) $bad('courier', "Unknown courier '{$r['courier']}'.");
    }
    $statusId = (int)($opts['default_status_id'] ?? 0);
    if (!empty($r['status'])) {
        $s = status_by_name($r['status'], $countryId);
        if ($s) $statusId = (int)$s['id']; else $bad('status', "Unknown status '{$r['status']}'.");
    }
    $agentId = null;
    if (!empty($r['agent'])) {
        $agentId = (int)val('SELECT id FROM users WHERE LOWER(email) = ? OR LOWER(name) = ?', [mb_strtolower($r['agent']), mb_strtolower($r['agent'])]);
        if (!$agentId) $bad('agent', "Unknown agent '{$r['agent']}'.");
    }
    $mode = $opts['date_mode'] ?? 'now';
    $created = null;
    if ($mode === 'fixed') {
        if (!valid_date($opts['fixed_date'] ?? null)) $bad('order_date', 'Invalid override date.');
        else $created = $opts['fixed_date'] . ' ' . date('H:i:s');
    } elseif ($mode === 'column') {
        $raw = trim((string)($r['order_date'] ?? ''));
        if ($raw === '') $bad('order_date', 'Order date is empty.');
        else {
            if (is_numeric($raw) && (float)$raw > 20000 && (float)$raw < 80000) $raw = XlsxLite::serialToDate((float)$raw);
            // accept d/m/Y (UAE style) as well as ISO
            if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})(.*)$#', $raw, $m)) $raw = sprintf('%04d-%02d-%02d%s', $m[3], $m[2], $m[1], $m[4]);
            $ts = strtotime($raw);
            if ($ts === false) $bad('order_date', "Unreadable date '{$r['order_date']}' (use YYYY-MM-DD HH:MM).");
            elseif ($ts > time() + 86400) $bad('order_date', 'Order date is in the future.');
            else $created = date('Y-m-d H:i:s', $ts);
        }
    }
    $num = fn($v) => (float)str_replace(',', '', (string)($v ?? 0));
    $input = [
        'store_id' => $storeId, 'customer_name' => $r['customer_name'] ?? '', 'phone' => $r['phone'] ?? '',
        'alt_phone' => $r['alt_phone'] ?? '', 'region' => $r['region'] ?? '', 'area' => $r['area'] ?? '', 'postal_code' => $r['postal_code'] ?? '',
        'address' => $r['address'] ?? '', 'landmark' => $r['landmark'] ?? '', 'items' => $items,
        'discount' => $num($r['discount'] ?? 0), 'delivery_charge' => (($r['delivery_charge'] ?? '') !== '') ? $num($r['delivery_charge']) : (float)setting('default_delivery_charge', 0),
        'payment_type' => $pt, 'source_id' => $sourceId, 'campaign' => $r['campaign'] ?? '', 'courier_id' => $courierId,
        'tracking_no' => $r['tracking_no'] ?? '', 'status_id' => $statusId, 'notes' => $r['notes'] ?? '',
        '_history_note' => 'Imported', '_status_at' => $created,
    ];
    if ($agentId) $input['agent_id'] = $agentId;
    if ($created) $input['created_at'] = $created;
    foreach (['phone' => 'Phone', 'alt_phone' => 'Alt phone'] as $pf => $pl) {
        $pr = trim((string)($r[$pf] ?? ''));
        if ($pr !== '' && !is_valid_phone(normalize_phone($pr, $countryId), $countryId)) {
            $pc = country($countryId);
            $bad($pf, "$pl '$pr' is not a valid " . ($pc['name'] ?? '') . ' number' . (!empty($pc['phone_example']) ? ' (e.g. ' . $pc['phone_example'] . ')' : '') . '.');
        }
    }
    try {
        order_prepare($input);
    } catch (ValidationError $e) {
        $rl = mb_strtolower((string)(country($countryId)['region_label'] ?? 'region'));
        foreach ($e->errors as $m) {
            $lm = mb_strtolower($m);
            $f = str_contains($lm, 'alt') ? 'alt_phone' : (str_contains($lm, 'phone') || str_contains($lm, 'blacklist') ? 'phone' : (str_contains($lm, 'name') ? 'customer_name'
                : (str_contains($lm, 'postal') || str_contains($lm, 'zip') ? 'postal_code' : (str_contains($lm, $rl) || str_contains($lm, 'region') ? 'region'
                : (str_contains($lm, 'item') || str_contains($lm, 'product') || str_contains($lm, 'stock') ? 'sku' : '_')))));
            if (!in_array($m, $err, true)) $bad($f, $m);
        }
    }
    if ($err) return [null, $err, $ef];
    return [$input, [], []];
}

/** Apply a mapping to raw rows (first row = header). Returns list of assoc rows with _line. */
function import_apply_mapping(array $rows, array $mapping, bool $hasHeader = true): array
{
    $out = [];
    foreach ($rows as $i => $row) {
        if ($hasHeader && $i === 0) continue;
        if (!array_filter($row, fn($v) => trim((string)$v) !== '')) continue;
        $a = ['_line' => $i + 1];
        foreach ($mapping as $col => $field) if ($field !== '' && isset(import_fields()[$field])) $a[$field] = trim((string)($row[(int)$col] ?? ''));
        $out[] = $a;
    }
    return $out;
}

/** Validate all rows. Returns ['ok' => [[line, input]], 'errors' => [[line, msgs]], 'dupes' => n] */
function import_validate(array $assocRows, array $opts): array
{
    $ok = []; $errors = []; $dupes = 0;
    $seen = [];
    foreach ($assocRows as $r) {
        [$in, $err, $ef] = import_row_to_order($r, $opts) + [2 => []];
        if ($err) { $errors[] = [$r['_line'], $err, $r, $ef]; continue; }
        $key = normalize_phone($in['phone'], (int)val('SELECT country_id FROM stores WHERE id = ?', [$in['store_id']])) . '|' . json_encode($in['items']);
        $dup = isset($seen[$key]);
        $seen[$key] = true;
        if ($dup) $dupes++;
        $ok[] = [$r['_line'], $in, $dup];
    }
    return ['ok' => $ok, 'errors' => $errors, 'dupes' => $dupes];
}

/** Original rows that failed validation + an "Errors" column – fix and re-upload. */
function import_error_report(array $rows, array $validated): array
{
    $bad = [];
    foreach ($validated['errors'] as [$line, $errs]) $bad[$line] = implode(' ', $errs);
    $out = [array_merge(array_map('strval', $rows[0]), ['Errors'])];
    foreach ($rows as $i => $row) if (isset($bad[$i + 1])) $out[] = array_merge(array_pad(array_map('strval', $row), count($rows[0]), ''), [$bad[$i + 1]]);
    return $out;
}

function import_commit(array $validated, bool $skipDupes = true): array
{
    $created = []; $failed = [];
    foreach ($validated['ok'] as [$line, $in, $dup]) {
        if ($dup && $skipDupes) continue;
        try { $created[] = order_create($in); }
        catch (Throwable $e) { $failed[] = [$line, $e instanceof ValidationError ? implode(' ', $e->errors) : $e->getMessage()]; }
    }
    if ($created) log_activity('orders.import', 'order', null, ['created' => count($created), 'failed' => count($failed)]);
    return ['created' => $created, 'failed' => $failed];
}

/* ---------------- Order export ---------------- */

function export_rows_full(array $orders): array
{
    $rows = [['Order no', 'Order date', 'Store', 'Status', 'Customer', 'Phone', 'Alt phone', 'Country', 'Region', 'Area', 'Postal code', 'Address', 'Landmark',
        'Items', 'Qty', 'Currency', 'Subtotal', 'Discount', 'Delivery', 'Tax', 'Total', 'Payment', 'Source', 'Campaign', 'Courier', 'Tracking', 'Agent', 'Notes',
        'Confirmed at', 'Shipped at', 'Delivered at', 'RTO at', 'Returned at']];
    $countries = lookup('countries', false);
    foreach ($orders as $o) {
        $rows[] = [$o['order_no'], $o['created_at'], $o['store_name'] ?? '', $o['status_name'], $o['customer_name'], $o['phone'], $o['alt_phone'] ?? '',
            $countries[(int)$o['country_id']]['iso2'] ?? '', $o['region'], $o['area'] ?? '', $o['postal_code'] ?? '', $o['address'] ?? '', $o['landmark'] ?? '',
            implode(' | ', array_map(fn($i) => ($i['sku'] ?: $i['name']) . ':' . $i['qty'] . ':' . $i['unit_price'], $o['items'])),
            array_sum(array_map(fn($i) => (int)$i['qty'], $o['items'])), $o['currency'], $o['subtotal'], $o['discount'], $o['delivery_charge'], $o['vat_amount'], $o['total'],
            payment_types(false)[$o['payment_type']] ?? $o['payment_type'], $o['source_name'] ?? '', $o['campaign'] ?? '', $o['courier_name'] ?? '', $o['tracking_no'] ?? '',
            $o['agent_name'] ?? '', $o['notes'] ?? '', $o['confirmed_at'] ?? '', $o['shipped_at'] ?? '', $o['delivered_at'] ?? '', $o['rto_at'] ?? '', $o['returned_at'] ?? ''];
    }
    return $rows;
}

/** Simple courier upload format. */
function export_rows_courier(array $orders): array
{
    $rows = [['Reference', 'Consignee', 'Phone', 'Alt Phone', 'Country', 'Emirate/State', 'City/Area', 'Postal Code', 'Address', 'Landmark', 'Pieces', 'Description', 'COD Amount', 'Currency', 'Remarks']];
    $cod = cod_payment_codes();
    $countries = lookup('countries', false);
    foreach ($orders as $o) {
        $rows[] = [$o['order_no'], $o['customer_name'], $o['phone'], $o['alt_phone'] ?? '', $countries[(int)$o['country_id']]['iso2'] ?? '', $o['region'], $o['area'] ?? '',
            $o['postal_code'] ?? '', $o['address'] ?? '', $o['landmark'] ?? '', array_sum(array_map(fn($i) => (int)$i['qty'], $o['items'])),
            mb_substr(items_summary($o['items']), 0, 200), in_array($o['payment_type'], $cod, true) ? number_format((float)$o['total'], 2, '.', '') : '0.00', $o['currency'], $o['notes'] ?? ''];
    }
    return $rows;
}
