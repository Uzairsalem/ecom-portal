<?php
declare(strict_types=1);
/** Field specs for the generic Settings CRUD screens. */
function settings_spec(): array
{
    $countryOpts = fn() => array_map(fn($c) => $c['name'], lookup('countries', false));
    $curOpts = fn() => array_combine(array_column(lookup('currencies', false), 'code'), array_column(lookup('currencies', false), 'code'));
    return [
        'stores' => ['label' => 'Stores', 'singular' => 'store', 'fields' => [
            'name' => ['text', 'Name', 'required' => true], 'platform' => ['text', 'Platform (Shopify, WooCommerce…)'], 'url' => ['url', 'Store URL'],
            'timezone' => ['select', 'Timezone (invoices)', 'options' => fn() => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers())],
            'logo_path' => ['logo', 'Store logo (PNG/JPG/WEBP)'], 'sort_order' => ['int', 'Sort'], 'active' => ['bool', 'Active']],
            'list' => ['name', 'platform', 'url', 'active'], 'scope' => 'country',
            'in_use' => fn($id) => (int)val('SELECT COUNT(*) FROM orders WHERE store_id = ?', [$id])],
        'couriers' => ['label' => 'Couriers', 'singular' => 'courier', 'fields' => [
            'name' => ['text', 'Name', 'required' => true], 'default_fee' => ['money', 'Standard delivery fee'], 'cod_fee_percent' => ['decimal', 'COD commission %'],
            'return_fee' => ['money', 'Return fee'], 'contact_name' => ['text', 'Contact person'], 'contact_phone' => ['text', 'Contact phone'],
            'contact_email' => ['email', 'Contact email'], 'tracking_url' => ['text', 'Tracking URL ({tracking} = number)'], 'notes' => ['text', 'Notes'], 'active' => ['bool', 'Active']],
            'list' => ['name', 'default_fee', 'cod_fee_percent', 'return_fee', 'contact_phone', 'active'], 'scope' => 'country',
            'in_use' => fn($id) => (int)val('SELECT COUNT(*) FROM orders WHERE courier_id = ?', [$id]) + (int)val('SELECT COUNT(*) FROM settlement_batches WHERE courier_id = ?', [$id])],
        'statuses' => ['label' => 'Order statuses', 'singular' => 'status', 'fields' => [
            'name' => ['text', 'Name', 'required' => true], 'stage' => ['select', 'Behaves as (stage)', 'options' => fn() => stages(), 'required' => true],
            'color' => ['color', 'Badge colour'], 'sort_order' => ['int', 'Sort'], 'active' => ['bool', 'Active']],
            'list' => ['name', 'stage', 'color', 'sort_order', 'active'], 'scope' => 'country_cfg',
            'help' => 'The stage controls reports, stock (out on Shipped/Delivered/Returning, back on RTO Received or revert) and COD (return fee on Returning/RTO). Add custom statuses like "Call back" (stage Lead) or "Out for delivery" (stage Shipped).',
            'in_use' => fn($id) => (int)val('SELECT COUNT(*) FROM orders WHERE status_id = ?', [$id]) + (int)val('SELECT COUNT(*) FROM order_status_history WHERE to_status_id = ? OR from_status_id = ?', [$id, $id])],
        'sources' => ['label' => 'Order sources', 'singular' => 'source', 'fields' => ['name' => ['text', 'Name', 'required' => true], 'sort_order' => ['int', 'Sort'], 'active' => ['bool', 'Active']],
            'list' => ['name', 'sort_order', 'active'],
            'in_use' => fn($id) => (int)val('SELECT COUNT(*) FROM orders WHERE source_id = ?', [$id]) + (int)val('SELECT COUNT(*) FROM expenses WHERE source_id = ?', [$id])],
        'payment_types' => ['label' => 'Payment types', 'singular' => 'payment type', 'fields' => [
            'code' => ['code', 'Code (a-z, 0-9)', 'required' => true], 'name' => ['text', 'Name', 'required' => true], 'is_cod' => ['bool', 'Cash on delivery (creates COD collection)'],
            'sort_order' => ['int', 'Sort'], 'active' => ['bool', 'Active']],
            'list' => ['name', 'code', 'is_cod', 'active'],
            'in_use' => fn($id) => (int)val('SELECT COUNT(*) FROM orders WHERE payment_type = (SELECT code FROM payment_types WHERE id = ?)', [$id])],
        'expense_categories' => ['label' => 'Expense categories', 'singular' => 'category', 'fields' => [
            'name' => ['text', 'Name', 'required' => true], 'code' => ['select', 'Report as', 'options' => fn() => ['ads' => 'Ad spend', 'delivery' => 'Delivery', 'salaries' => 'Salaries', 'rent' => 'Warehouse / rent', 'packaging' => 'Packaging', 'misc' => 'Other']],
            'in_order_profit' => ['bool', 'Include in order profit'], 'active' => ['bool', 'Active']],
            'list' => ['name', 'code', 'in_order_profit', 'active'], 'scope' => 'country_cfg',
            'help' => 'Order profit = delivered revenue − product cost − courier fees − the categories ticked "Include in order profit" (Ads by default). Unticked categories (salary, rent, misc …) are overheads, shown separately as "Net after overheads".',
            'in_use' => fn($id) => (int)val('SELECT COUNT(*) FROM expenses WHERE category_id = ?', [$id])],
        'accounts' => ['label' => 'Accounts', 'singular' => 'account', 'fields' => [
            'name' => ['text', 'Name', 'required' => true], 'type' => ['select', 'Type', 'options' => fn() => account_types(), 'required' => true],
            'opening_balance' => ['money', 'Opening balance'],
            'courier_id' => ['select', 'Courier (for courier balance accounts)', 'options' => fn() => array_map(fn($c) => $c['name'], ws_lookup('couriers', false))], 'active' => ['bool', 'Active']],
            'list' => ['name', 'type', 'opening_balance', 'active'], 'scope' => 'country',
            'in_use' => fn($id) => (int)val('SELECT COUNT(*) FROM ledger_entries WHERE account_id = ?', [$id]) + (int)val('SELECT COUNT(*) FROM expenses WHERE account_id = ?', [$id])],
        'currencies' => ['label' => 'Currencies', 'singular' => 'currency', 'fields' => [
            'code' => ['code3', 'ISO code (e.g. USD)', 'required' => true], 'name' => ['text', 'Name', 'required' => true], 'symbol' => ['text', 'Symbol', 'required' => true],
            'decimals' => ['int', 'Decimals'], 'symbol_position' => ['select', 'Symbol position', 'options' => fn() => ['before' => 'Before amount ($10)', 'after' => 'After amount (10 €)']], 'active' => ['bool', 'Active']],
            'list' => ['code', 'name', 'symbol', 'decimals', 'active'],
            'in_use' => function ($id) { $c = val('SELECT code FROM currencies WHERE id = ?', [$id]); return $c === base_currency() ? 1 : (int)val('SELECT COUNT(*) FROM orders WHERE currency = ?', [$c]) + (int)val('SELECT COUNT(*) FROM stores WHERE currency_code = ?', [$c]) + (int)val('SELECT COUNT(*) FROM accounts WHERE currency = ?', [$c]); }],
        'countries' => ['label' => 'Countries', 'singular' => 'country', 'fields' => [
            'name' => ['text', 'Name', 'required' => true], 'iso2' => ['code2', 'ISO-2 code', 'required' => true], 'flag' => ['text', 'Flag (emoji, e.g. 🇸🇦)'],
            'currency_code' => ['select', 'Workspace currency', 'options' => $curOpts, 'required' => true], 'warehouse_name' => ['text', 'Warehouse name / location'],
            'timezone' => ['select', 'Timezone', 'options' => fn() => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers())],
            'phone_code' => ['digits', 'Phone country code (971, 1…)', 'required' => true], 'trunk_prefix' => ['digits', 'Trunk prefix (0 for UAE, empty for US)'],
            'nsn_lengths' => ['text', 'National number length(s), e.g. 8,9'], 'phone_pattern' => ['regex', 'Validation regex for national number (optional)'], 'phone_example' => ['text', 'Phone example'],
            'region_label' => ['text', 'Region label (Emirate / State)'], 'city_label' => ['text', 'City label'],
            'postal_enabled' => ['bool', 'Show postal/ZIP field'], 'postal_required' => ['bool', 'Postal/ZIP required'], 'postal_label' => ['text', 'Postal label (ZIP code)'],
            'tax_enabled' => ['bool', 'Charge tax'], 'tax_name' => ['text', 'Tax name (VAT / Sales tax)'], 'tax_rate' => ['decimal', 'Default tax rate %'], 'tax_inclusive' => ['bool', 'Prices include tax'],
            'sort_order' => ['int', 'Sort'], 'active' => ['bool', 'Active']],
            'list' => ['flag', 'name', 'phone_code', 'currency_code', 'tax_enabled', 'active'],
            'in_use' => fn($id) => (int)val('SELECT COUNT(*) FROM orders WHERE country_id = ?', [$id]) + (int)val('SELECT COUNT(*) FROM stores WHERE country_id = ?', [$id]) + (int)val('SELECT COUNT(*) FROM regions WHERE country_id = ?', [$id])],
    ];
}

function spec_options(array $f): array { $o = $f['options'] ?? []; return is_callable($o) ? $o() : $o; }

/** Validate + coerce posted values for a spec. Returns [row, errors]. */
function spec_collect(array $spec, array $in, ?array $existing = null): array
{
    $row = []; $err = [];
    foreach ($spec['fields'] as $k => $f) {
        $t = $f[0]; $label = $f[1];
        if ($t === 'logo') continue;
        $v = $in[$k] ?? null;
        switch ($t) {
            case 'bool': $row[$k] = !empty($v) ? 1 : 0; break;
            case 'int': $row[$k] = (int)$v; break;
            case 'money': case 'decimal': $row[$k] = is_numeric($v) ? round((float)$v, $t === 'money' ? 2 : 3) : 0; break;
            case 'select':
                $v = (string)$v;
                if ($v === '' && empty($f['required'])) { $row[$k] = null; break; }
                if (!array_key_exists($v, spec_options($f))) { $err[] = "$label: choose a valid option."; break; }
                $row[$k] = $v; break;
            case 'color': $row[$k] = preg_match('/^#[0-9a-fA-F]{6}$/', (string)$v) ? strtolower($v) : '#64748b'; break;
            case 'email': $v = trim((string)$v); if ($v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) $err[] = "$label is not a valid email."; $row[$k] = $v ?: null; break;
            case 'url': $v = trim((string)$v); if ($v !== '' && !preg_match('#^https?://#i', $v)) $v = 'https://' . $v; $row[$k] = $v ?: null; break;
            case 'code': $v = strtolower(trim((string)$v)); if (!preg_match('/^[a-z0-9_]{1,20}$/', $v)) $err[] = "$label: use a-z, 0-9, underscore."; $row[$k] = $v; break;
            case 'code3': $v = strtoupper(trim((string)$v)); if (!preg_match('/^[A-Z]{3}$/', $v)) $err[] = "$label must be 3 letters."; $row[$k] = $v; break;
            case 'code2': $v = strtoupper(trim((string)$v)); if (!preg_match('/^[A-Z]{2}$/', $v)) $err[] = "$label must be 2 letters."; $row[$k] = $v; break;
            case 'digits': $v = preg_replace('/\D/', '', (string)$v); $row[$k] = $v; break;
            case 'regex': $v = trim((string)$v); if ($v !== '' && @preg_match('/' . str_replace('/', '\/', $v) . '/', '') === false) $err[] = "$label is not a valid pattern."; $row[$k] = $v ?: null; break;
            default: $v = trim((string)$v); $row[$k] = $v === '' ? null : mb_substr($v, 0, 255);
        }
        if (!empty($f['required']) && ($row[$k] ?? '') === '' ) $err[] = "$label is required.";
    }
    return [$row, array_values(array_unique($err))];
}
