<?php
declare(strict_types=1);

function schema_sql(): array
{
    $ID = 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $M = 'DECIMAL(12,2) NOT NULL DEFAULT 0';
    $D = 'is_demo TINYINT(1) NOT NULL DEFAULT 0';
    $t = [];
    $t[] = "CREATE TABLE settings (k VARCHAR(64) NOT NULL PRIMARY KEY, v TEXT NULL)";
    $t[] = "CREATE TABLE users ($ID, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(20) NOT NULL DEFAULT 'agent', can_add_expenses TINYINT(1) NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1,
        session_version INT NOT NULL DEFAULT 1, prefs TEXT NULL, last_login_at DATETIME NULL, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE UNIQUE INDEX ux_users_email ON users (email)";
    $t[] = "CREATE TABLE login_attempts ($ID, ip VARCHAR(45) NOT NULL, email VARCHAR(190) NOT NULL, success TINYINT(1) NOT NULL DEFAULT 0, attempted_at DATETIME NOT NULL)";
    $t[] = "CREATE INDEX ix_login_attempts ON login_attempts (attempted_at, ip)";
    $t[] = remember_tokens_ddl();
    $t[] = "CREATE TABLE statuses ($ID, name VARCHAR(60) NOT NULL, stage VARCHAR(20) NOT NULL, color VARCHAR(7) NOT NULL DEFAULT '#64748b',
        sort_order INT NOT NULL DEFAULT 0, is_system TINYINT(1) NOT NULL DEFAULT 0, country_id INT UNSIGNED NULL, active TINYINT(1) NOT NULL DEFAULT 1)";
    $t[] = "CREATE TABLE sources ($ID, name VARCHAR(60) NOT NULL, sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1)";
    $t[] = "CREATE TABLE couriers ($ID, name VARCHAR(80) NOT NULL, default_fee $M, cod_fee_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
        return_fee $M, contact_name VARCHAR(100) NULL, contact_phone VARCHAR(40) NULL, contact_email VARCHAR(150) NULL,
        tracking_url VARCHAR(255) NULL, notes VARCHAR(255) NULL, country_id INT UNSIGNED NULL, active TINYINT(1) NOT NULL DEFAULT 1, $D)";
    $t[] = "CREATE TABLE stores ($ID, name VARCHAR(100) NOT NULL, platform VARCHAR(60) NULL, url VARCHAR(255) NULL, logo_path VARCHAR(255) NULL,
        country_id INT UNSIGNED NULL, currency_code VARCHAR(3) NOT NULL DEFAULT 'AED', timezone VARCHAR(64) NULL,
        sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE TABLE user_countries (user_id INT UNSIGNED NOT NULL, country_id INT UNSIGNED NOT NULL, PRIMARY KEY (user_id, country_id))";
    $t[] = "CREATE TABLE user_stores (user_id INT UNSIGNED NOT NULL, store_id INT UNSIGNED NOT NULL, PRIMARY KEY (user_id, store_id))";
    $t[] = "CREATE TABLE product_stores (product_id INT UNSIGNED NOT NULL, store_id INT UNSIGNED NOT NULL, PRIMARY KEY (product_id, store_id))";
    $t[] = "CREATE TABLE currencies ($ID, code VARCHAR(3) NOT NULL, name VARCHAR(60) NOT NULL, symbol VARCHAR(8) NOT NULL,
        decimals INT NOT NULL DEFAULT 2, symbol_position VARCHAR(6) NOT NULL DEFAULT 'before', active TINYINT(1) NOT NULL DEFAULT 1)";
    $t[] = "CREATE UNIQUE INDEX ux_currencies_code ON currencies (code)";
    $t[] = "CREATE TABLE exchange_rates ($ID, currency_code VARCHAR(3) NOT NULL, rate_to_base DECIMAL(18,8) NOT NULL, effective_date DATE NOT NULL,
        note VARCHAR(255) NULL, user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL)";
    $t[] = "CREATE INDEX ix_fx ON exchange_rates (currency_code, effective_date)";
    $t[] = "CREATE TABLE countries ($ID, name VARCHAR(80) NOT NULL, iso2 VARCHAR(2) NOT NULL, phone_code VARCHAR(5) NOT NULL,
        trunk_prefix VARCHAR(3) NULL, nsn_lengths VARCHAR(20) NOT NULL DEFAULT '9', phone_pattern VARCHAR(190) NULL, phone_example VARCHAR(30) NULL,
        currency_code VARCHAR(3) NOT NULL, timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
        tax_enabled TINYINT(1) NOT NULL DEFAULT 0, tax_name VARCHAR(30) NOT NULL DEFAULT 'VAT', tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0,
        tax_inclusive TINYINT(1) NOT NULL DEFAULT 1, region_label VARCHAR(30) NOT NULL DEFAULT 'Region', city_label VARCHAR(30) NOT NULL DEFAULT 'City / Area',
        postal_enabled TINYINT(1) NOT NULL DEFAULT 0, postal_required TINYINT(1) NOT NULL DEFAULT 0, postal_label VARCHAR(30) NOT NULL DEFAULT 'Postal code',
        flag VARCHAR(16) NULL, warehouse_name VARCHAR(100) NULL, sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, $D)";
    $t[] = "CREATE TABLE regions ($ID, country_id INT UNSIGNED NOT NULL, name VARCHAR(80) NOT NULL, code VARCHAR(10) NULL,
        tax_rate DECIMAL(6,3) NULL, sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1)";
    $t[] = "CREATE INDEX ix_regions_country ON regions (country_id)";
    $t[] = "CREATE TABLE areas ($ID, region_id INT UNSIGNED NOT NULL, name VARCHAR(100) NOT NULL, sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1)";
    $t[] = "CREATE INDEX ix_areas_region ON areas (region_id)";
    $t[] = "CREATE TABLE payment_types ($ID, code VARCHAR(20) NOT NULL, name VARCHAR(60) NOT NULL, is_cod TINYINT(1) NOT NULL DEFAULT 0,
        sort_order INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1)";
    $t[] = "CREATE UNIQUE INDEX ux_paytypes_code ON payment_types (code)";
    $t[] = "CREATE TABLE expense_categories ($ID, name VARCHAR(60) NOT NULL, code VARCHAR(20) NOT NULL DEFAULT 'misc', is_system TINYINT(1) NOT NULL DEFAULT 0, in_order_profit TINYINT(1) NOT NULL DEFAULT 0, country_id INT UNSIGNED NULL, active TINYINT(1) NOT NULL DEFAULT 1)";
    $t[] = "CREATE TABLE products ($ID, country_id INT UNSIGNED NULL, sku VARCHAR(60) NOT NULL, name VARCHAR(190) NOT NULL, cost_price $M, sale_price $M,
        stock INT NOT NULL DEFAULT 0, low_stock_at INT NOT NULL DEFAULT 5, active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE UNIQUE INDEX ux_products_sku ON products (country_id, sku)";
    $t[] = "CREATE TABLE stock_movements ($ID, product_id INT UNSIGNED NOT NULL, type VARCHAR(20) NOT NULL, qty INT NOT NULL,
        balance_after INT NOT NULL DEFAULT 0, order_id INT UNSIGNED NULL, note VARCHAR(255) NULL, user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE INDEX ix_stock_mov ON stock_movements (product_id, created_at)";
    $t[] = "CREATE TABLE orders ($ID, order_no VARCHAR(30) NULL, customer_name VARCHAR(150) NOT NULL, phone VARCHAR(20) NOT NULL,
        alt_phone VARCHAR(20) NULL, country_id INT UNSIGNED NULL, region_id INT UNSIGNED NULL, region VARCHAR(80) NOT NULL DEFAULT '',
        area VARCHAR(100) NULL, postal_code VARCHAR(20) NULL, address TEXT NULL, landmark VARCHAR(190) NULL,
        currency VARCHAR(3) NOT NULL DEFAULT 'AED', fx_rate DECIMAL(18,8) NOT NULL DEFAULT 1, tax_rate DECIMAL(6,3) NOT NULL DEFAULT 0,
        subtotal $M, discount $M, delivery_charge $M, vat_amount $M, total $M, courier_fee DECIMAL(12,2) NULL,
        payment_type VARCHAR(20) NOT NULL DEFAULT 'cod', store_id INT UNSIGNED NULL, source_id INT UNSIGNED NULL, campaign VARCHAR(150) NULL,
        courier_id INT UNSIGNED NULL, tracking_no VARCHAR(80) NULL, notes TEXT NULL,
        status_id INT UNSIGNED NOT NULL, agent_id INT UNSIGNED NULL, created_by INT UNSIGNED NULL,
        stock_deducted TINYINT(1) NOT NULL DEFAULT 0,
        confirmed_at DATETIME NULL, shipped_at DATETIME NULL, delivered_at DATETIME NULL, rto_at DATETIME NULL, returned_at DATETIME NULL, cancelled_at DATETIME NULL,
        created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, $D)";
    foreach (['phone', 'status_id', 'created_at', 'delivered_at', 'courier_id', 'store_id', 'source_id', 'agent_id', 'region_id', 'country_id'] as $c) {
        $t[] = "CREATE INDEX ix_orders_$c ON orders ($c)";
    }
    $t[] = "CREATE TABLE order_items ($ID, order_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NULL, sku VARCHAR(60) NULL,
        name VARCHAR(190) NOT NULL, qty INT NOT NULL DEFAULT 1, unit_price $M, unit_cost $M, line_total $M, $D)";
    $t[] = "CREATE INDEX ix_items_order ON order_items (order_id)";
    $t[] = "CREATE INDEX ix_items_product ON order_items (product_id)";
    $t[] = "CREATE TABLE order_status_history ($ID, order_id INT UNSIGNED NOT NULL, from_status_id INT UNSIGNED NULL, to_status_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL, note VARCHAR(255) NULL, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE INDEX ix_hist_order ON order_status_history (order_id)";
    $t[] = "CREATE TABLE call_attempts ($ID, order_id INT UNSIGNED NOT NULL, attempt_no INT NOT NULL, outcome VARCHAR(30) NOT NULL,
        note VARCHAR(500) NULL, user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE INDEX ix_calls_order ON call_attempts (order_id)";
    $t[] = "CREATE TABLE blacklist ($ID, phone VARCHAR(20) NOT NULL, reason VARCHAR(255) NULL, user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE UNIQUE INDEX ux_blacklist_phone ON blacklist (phone)";
    $t[] = "CREATE TABLE accounts ($ID, country_id INT UNSIGNED NULL, name VARCHAR(100) NOT NULL, type VARCHAR(20) NOT NULL DEFAULT 'bank', courier_id INT UNSIGNED NULL,
        currency VARCHAR(3) NOT NULL DEFAULT 'AED',
        opening_balance $M, active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE TABLE ledger_entries ($ID, account_id INT UNSIGNED NOT NULL, entry_date DATE NOT NULL, amount $M, type VARCHAR(30) NOT NULL,
        ref_type VARCHAR(30) NULL, ref_id INT UNSIGNED NULL, description VARCHAR(255) NULL, user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE INDEX ix_ledger_acc ON ledger_entries (account_id, entry_date)";
    $t[] = "CREATE INDEX ix_ledger_ref ON ledger_entries (ref_type, ref_id)";
    $t[] = "CREATE TABLE transfers ($ID, from_account_id INT UNSIGNED NOT NULL, to_account_id INT UNSIGNED NOT NULL, amount $M, to_amount $M,
        transfer_date DATE NOT NULL, note VARCHAR(255) NULL, user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE TABLE cod_collections ($ID, order_id INT UNSIGNED NOT NULL, courier_id INT UNSIGNED NOT NULL, amount_collected $M,
        courier_fee $M, status VARCHAR(10) NOT NULL DEFAULT 'pending', batch_id INT UNSIGNED NULL, delivered_date DATE NOT NULL,
        settled_at DATE NULL, amount_locked TINYINT(1) NOT NULL DEFAULT 0, kind VARCHAR(10) NOT NULL DEFAULT 'delivery', created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE UNIQUE INDEX ux_cod_order ON cod_collections (order_id)";
    $t[] = "CREATE INDEX ix_cod_courier ON cod_collections (courier_id, status)";
    $t[] = "CREATE TABLE settlement_batches ($ID, courier_id INT UNSIGNED NOT NULL, reference VARCHAR(100) NULL, settled_date DATE NOT NULL,
        currency VARCHAR(3) NOT NULL DEFAULT 'AED', gross $M, fees $M, net $M, account_id INT UNSIGNED NULL, order_count INT NOT NULL DEFAULT 0, note VARCHAR(255) NULL,
        user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE TABLE expenses ($ID, category_id INT UNSIGNED NOT NULL, amount $M,
        currency VARCHAR(3) NOT NULL DEFAULT 'AED', fx_rate DECIMAL(18,8) NOT NULL DEFAULT 1, store_id INT UNSIGNED NULL, country_id INT UNSIGNED NULL, expense_date DATE NOT NULL, account_id INT UNSIGNED NULL,
        source_id INT UNSIGNED NULL, product_id INT UNSIGNED NULL, campaign VARCHAR(150) NULL, note VARCHAR(500) NULL,
        attachment_path VARCHAR(255) NULL, attachment_name VARCHAR(190) NULL, user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE INDEX ix_exp_date ON expenses (expense_date)";
    $t[] = "CREATE TABLE receivables ($ID, country_id INT UNSIGNED NULL, title VARCHAR(150) NOT NULL, counterparty VARCHAR(150) NULL, amount $M, currency VARCHAR(3) NOT NULL DEFAULT 'AED', due_date DATE NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'open', received_date DATE NULL, account_id INT UNSIGNED NULL, note VARCHAR(255) NULL,
        user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE TABLE activity_log ($ID, user_id INT UNSIGNED NULL, country_id INT UNSIGNED NULL, action VARCHAR(60) NOT NULL, entity VARCHAR(40) NULL, entity_id INT UNSIGNED NULL,
        details TEXT NULL, ip VARCHAR(45) NULL, created_at DATETIME NOT NULL, $D)";
    $t[] = "CREATE INDEX ix_activity ON activity_log (created_at)";
    return $t;
}

function schema_translate(string $sql, string $driver): string
{
    if ($driver === 'sqlite') {
        $sql = str_replace('INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
        $sql = str_replace('INT UNSIGNED', 'INTEGER', $sql);
        return $sql;
    }
    if (str_starts_with($sql, 'CREATE TABLE')) $sql .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return $sql;
}

function is_installed(): bool
{
    try {
        return (int)val('SELECT COUNT(*) FROM users WHERE role = ?', ['admin']) > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function tables_exist(): bool
{
    try { val('SELECT COUNT(*) FROM settings'); return true; } catch (Throwable $e) { return false; }
}

const SCHEMA_VERSION = '5';

function install_schema(): void
{
    $drv = db_driver();
    if (!tables_exist()) {
        foreach (schema_sql() as $s) db()->exec(schema_translate($s, $drv));
    } else {
        schema_upgrade();
    }
    if ((int)val('SELECT COUNT(*) FROM statuses') === 0) install_defaults();
    migrate_rto_statuses();   // v5: two-step RTO (idempotent; no-op on fresh install that already seeded Returning/RTO)
    // Delivered/RTO orders with a courier: sync receivables (idempotent, see cod_backfill()).
    if (setting('schema_version') !== SCHEMA_VERSION && (int)val('SELECT COUNT(*) FROM orders') > 0) {
        $n = cod_backfill();
        set_setting('cod_backfill_last', json_encode($n + ['at' => now(), 'version' => SCHEMA_VERSION]));
    }
    try { set_setting('schema_version', SCHEMA_VERSION); } catch (Throwable $e) { }
}

function install_defaults(): void
{
    $statuses = [
        ['Raw Lead', 'lead', '#94a3b8'], ['Confirmed', 'confirmed', '#3b82f6'], ['Shipped', 'shipped', '#a855f7'],
        ['Delivered', 'delivered', '#22c55e'], ['Returning / RTO', 'rto', '#f59e0b'], ['RTO Received', 'returned', '#ef4444'],
        ['Cancelled', 'cancelled', '#f97316'], ['Discarded', 'discarded', '#64748b'],
    ];
    foreach ($statuses as $i => $s) insert('statuses', ['name' => $s[0], 'stage' => $s[1], 'color' => $s[2], 'sort_order' => ($i + 1) * 10, 'is_system' => 1, 'active' => 1]);
    foreach (['Website/Store', 'Facebook', 'TikTok', 'Instagram', 'Snapchat', 'WhatsApp', 'Google', 'Other'] as $i => $s) {
        insert('sources', ['name' => $s, 'sort_order' => ($i + 1) * 10, 'active' => 1]);
    }
    foreach ([['AED', 'UAE Dirham', 'AED', 2, 'before'], ['USD', 'US Dollar', '$', 2, 'before'], ['SAR', 'Saudi Riyal', 'SAR', 2, 'before']] as $c) {
        insert('currencies', ['code' => $c[0], 'name' => $c[1], 'symbol' => $c[2], 'decimals' => $c[3], 'symbol_position' => $c[4], 'active' => 1]);
    }
    insert('exchange_rates', ['currency_code' => 'USD', 'rate_to_base' => 3.6725, 'effective_date' => '2020-01-01', 'note' => 'Default peg', 'created_at' => now()]);
    insert('exchange_rates', ['currency_code' => 'SAR', 'rate_to_base' => 0.9793, 'effective_date' => '2020-01-01', 'note' => 'Default', 'created_at' => now()]);
    foreach ([['cod', 'COD', 1], ['online', 'Paid online', 0], ['bank', 'Bank transfer', 0]] as $i => $pt) {
        insert('payment_types', ['code' => $pt[0], 'name' => $pt[1], 'is_cod' => $pt[2], 'sort_order' => ($i + 1) * 10, 'active' => 1]);
    }
    foreach ([['Ads', 'ads'], ['Delivery', 'delivery'], ['Salaries', 'salaries'], ['Warehouse/Rent', 'rent'], ['Packaging', 'packaging'], ['Misc', 'misc']] as $c) {
        insert('expense_categories', ['name' => $c[0], 'code' => $c[1], 'is_system' => 1, 'in_order_profit' => $c[1] === 'ads' ? 1 : 0, 'active' => 1]);
    }
    foreach ([
        'business_name' => '', 'app_name' => cfg('app_name', 'ECOM PORTAL'), 'base_currency' => cfg('currency', 'AED'), 'trn' => '', 'order_prefix' => 'ORD-',
        'business_address' => '', 'business_phone' => '', 'cod_due_days' => '7', 'default_delivery_charge' => '0', 'invoice_footer' => 'Thank you for shopping with us!',
        'site_label' => '', 'site_accent' => 'lime',
    ] as $k => $v) {
        if (setting($k) === null) set_setting($k, $v);
    }
    $uae = add_uae_preset();
    set_setting('default_country_id', (string)$uae);
    insert('stores', ['name' => 'Main Store', 'platform' => 'Website', 'url' => '', 'country_id' => $uae, 'currency_code' => 'AED',
        'timezone' => 'Asia/Dubai', 'sort_order' => 10, 'active' => 1, 'created_at' => now()]);
    foreach ([['TFM Express', 15], ['C3 Express', 14], ['Pack&Track', 16]] as $c) create_courier($c[0], $c[1], 0, ['return_fee' => 10, 'country_id' => $uae]);
}

function add_uae_preset(): int
{
    $ex = one("SELECT id FROM countries WHERE iso2 = 'AE'");
    if ($ex) return (int)$ex['id'];
    $uae = insert('countries', ['name' => 'United Arab Emirates', 'iso2' => 'AE', 'flag' => '🇦🇪', 'phone_code' => '971', 'trunk_prefix' => '0', 'nsn_lengths' => '8,9',
        'phone_pattern' => '^(5[024568]\\d{7}|[234679]\\d{7})$', 'phone_example' => '+971 50 123 4567', 'currency_code' => 'AED', 'timezone' => 'Asia/Dubai',
        'tax_enabled' => 0, 'tax_name' => 'VAT', 'tax_rate' => 5, 'tax_inclusive' => 1, 'region_label' => 'Emirate', 'city_label' => 'Area / City',
        'postal_enabled' => 0, 'postal_required' => 0, 'postal_label' => 'P.O. Box', 'warehouse_name' => 'Sharjah warehouse', 'sort_order' => 10, 'active' => 1]);
    foreach (emirates_default() as $i => $em) {
        $rid = insert('regions', ['country_id' => $uae, 'name' => $em, 'sort_order' => ($i + 1) * 10, 'active' => 1]);
        foreach (uae_areas_default()[$em] ?? [] as $j => $a) insert('areas', ['region_id' => $rid, 'name' => $a, 'sort_order' => $j, 'active' => 1]);
    }
    country_default_accounts($uae, 'AED', 'Emirates NBD');
    return $uae;
}

/** Default Bank / Cash / Card accounts for a new country workspace. */
function country_default_accounts(int $countryId, string $currency, string $bankName = 'Bank'): void
{
    foreach ([[$bankName, 'bank'], ['Cash', 'cash'], ['Company Card', 'card']] as [$n, $t]) {
        insert('accounts', ['country_id' => $countryId, 'name' => $n, 'type' => $t, 'currency' => $currency, 'opening_balance' => 0, 'active' => 1, 'created_at' => now()]);
    }
}

function create_courier(string $name, float $fee = 0, float $pct = 0, array $extra = []): int
{
    $id = insert('couriers', array_merge(['name' => $name, 'default_fee' => $fee, 'cod_fee_percent' => $pct, 'active' => 1], $extra));
    $cid = (int)($extra['country_id'] ?? 0) ?: null;
    $cur = $cid ? (string)val('SELECT currency_code FROM countries WHERE id = ?', [$cid]) : base_currency();
    insert('accounts', ['country_id' => $cid, 'name' => $name . ' (COD held)', 'type' => 'courier', 'courier_id' => $id, 'currency' => $cur, 'opening_balance' => 0, 'active' => 1, 'created_at' => now()]);
    return $id;
}

/** Create a country workspace; optionally copy statuses / expense categories from another country (or the global defaults). */
function country_create(array $row, ?int $copyFrom = null, bool $copyStatuses = false, bool $copyCategories = false): int
{
    $id = insert('countries', $row);
    if (!one('SELECT id FROM currencies WHERE code = ?', [$row['currency_code']])) {
        insert('currencies', ['code' => $row['currency_code'], 'name' => $row['currency_code'], 'symbol' => $row['currency_code'], 'decimals' => 2, 'symbol_position' => 'before', 'active' => 1]);
    }
    country_default_accounts($id, $row['currency_code']);
    if ($copyStatuses) {
        $src = $copyFrom && (int)val('SELECT COUNT(*) FROM statuses WHERE country_id = ?', [$copyFrom]) ? all('SELECT * FROM statuses WHERE country_id = ?', [$copyFrom]) : all('SELECT * FROM statuses WHERE country_id IS NULL');
        foreach ($src as $s) { unset($s['id']); $s['country_id'] = $id; insert('statuses', $s); }
    }
    if ($copyCategories) {
        $src = $copyFrom && (int)val('SELECT COUNT(*) FROM expense_categories WHERE country_id = ?', [$copyFrom]) ? all('SELECT * FROM expense_categories WHERE country_id = ?', [$copyFrom]) : all('SELECT * FROM expense_categories WHERE country_id IS NULL');
        foreach ($src as $s) { unset($s['id']); $s['country_id'] = $id; insert('expense_categories', $s); }
    }
    lookup('__reset');
    return $id;
}

function add_ksa_preset(): int
{
    $ex = one("SELECT id FROM countries WHERE iso2 = 'SA'");
    if ($ex) return (int)$ex['id'];
    $id = country_create(['name' => 'Saudi Arabia', 'iso2' => 'SA', 'flag' => '🇸🇦', 'phone_code' => '966', 'trunk_prefix' => '0', 'nsn_lengths' => '9',
        'phone_pattern' => '^(5\\d{8}|1\\d{8})$', 'phone_example' => '+966 50 123 4567', 'currency_code' => 'SAR', 'timezone' => 'Asia/Riyadh',
        'tax_enabled' => 1, 'tax_name' => 'VAT', 'tax_rate' => 15, 'tax_inclusive' => 1, 'region_label' => 'Region', 'city_label' => 'City / District',
        'postal_enabled' => 1, 'postal_required' => 0, 'postal_label' => 'Postal code', 'warehouse_name' => 'Riyadh warehouse', 'sort_order' => 20, 'active' => 1]);
    $regions = ['Riyadh' => ['Riyadh', 'Al Kharj', 'Diriyah'], 'Makkah' => ['Jeddah', 'Makkah', 'Taif'], 'Eastern Province' => ['Dammam', 'Khobar', 'Dhahran', 'Al Ahsa', 'Jubail'],
        'Madinah' => ['Madinah', 'Yanbu'], 'Qassim' => ['Buraidah', 'Unaizah'], 'Asir' => ['Abha', 'Khamis Mushait'], 'Tabuk' => ['Tabuk'], 'Hail' => ['Hail'],
        'Jazan' => ['Jazan'], 'Najran' => ['Najran'], 'Al Bahah' => ['Al Bahah'], 'Al Jawf' => ['Sakaka'], 'Northern Borders' => ['Arar']];
    $i = 0;
    foreach ($regions as $r => $cities) {
        $rid = insert('regions', ['country_id' => $id, 'name' => $r, 'sort_order' => ++$i * 10, 'active' => 1]);
        foreach ($cities as $j => $c) insert('areas', ['region_id' => $rid, 'name' => $c, 'sort_order' => $j, 'active' => 1]);
    }
    q("UPDATE accounts SET name = 'Al Rajhi Bank' WHERE country_id = ? AND type = 'bank'", [$id]);
    return $id;
}

function uae_areas_default(): array
{
    return [
        'Dubai' => ['Deira', 'Bur Dubai', 'Al Barsha', 'Jumeirah', 'Dubai Marina', 'JLT', 'Al Qusais', 'Mirdif', 'International City', 'Business Bay', 'Al Nahda', 'Karama'],
        'Abu Dhabi' => ['Khalifa City', 'Mussafah', 'Al Reem Island', 'Al Khalidiyah', 'Mohammed Bin Zayed City', 'Al Shamkha', 'Al Ain'],
        'Sharjah' => ['Al Nahda', 'Al Majaz', 'Al Qasimia', 'Muwaileh', 'Al Taawun', 'Rolla', 'Industrial Area'],
        'Ajman' => ['Al Nuaimiya', 'Al Rashidiya', 'Al Jurf', 'Al Rawda'],
        'Umm Al Quwain' => ['Al Salama', 'Al Raas', 'Al Ramlah'],
        'Ras Al Khaimah' => ['Al Nakheel', 'Al Hamra', 'Khuzam', 'Al Dhait'],
        'Fujairah' => ['Fujairah City', 'Dibba', 'Kalba', 'Khor Fakkan'],
    ];
}

/** Adds the United States with all states (used by the Settings "Add US preset" button and tests). */
function add_us_preset(): int
{
    $ex = one("SELECT id FROM countries WHERE iso2 = 'US'");
    if ($ex) return (int)$ex['id'];
    if (!one("SELECT id FROM currencies WHERE code = 'USD'")) {
        insert('currencies', ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimals' => 2, 'symbol_position' => 'before', 'active' => 1]);
    }
    $id = insert('countries', ['name' => 'United States', 'iso2' => 'US', 'phone_code' => '1', 'trunk_prefix' => '', 'nsn_lengths' => '10',
        'phone_pattern' => '^[2-9]\\d{2}[2-9]\\d{6}$', 'phone_example' => '+1 212 555 0123', 'currency_code' => 'USD', 'timezone' => 'America/New_York',
        'tax_enabled' => 1, 'tax_name' => 'Sales tax', 'tax_rate' => 0, 'tax_inclusive' => 0, 'region_label' => 'State', 'city_label' => 'City',
        'postal_enabled' => 1, 'postal_required' => 1, 'postal_label' => 'ZIP code', 'flag' => '🇺🇸', 'warehouse_name' => 'US warehouse', 'sort_order' => 30, 'active' => 1]);
    country_default_accounts($id, 'USD');
    $states = ['AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas', 'CA' => 'California', 'CO' => 'Colorado', 'CT' => 'Connecticut',
        'DE' => 'Delaware', 'DC' => 'District of Columbia', 'FL' => 'Florida', 'GA' => 'Georgia', 'HI' => 'Hawaii', 'ID' => 'Idaho', 'IL' => 'Illinois',
        'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas', 'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland',
        'MA' => 'Massachusetts', 'MI' => 'Michigan', 'MN' => 'Minnesota', 'MS' => 'Mississippi', 'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska',
        'NV' => 'Nevada', 'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York', 'NC' => 'North Carolina',
        'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma', 'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island',
        'SC' => 'South Carolina', 'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah', 'VT' => 'Vermont', 'VA' => 'Virginia',
        'WA' => 'Washington', 'WV' => 'West Virginia', 'WI' => 'Wisconsin', 'WY' => 'Wyoming'];
    $i = 0;
    foreach ($states as $code => $name) insert('regions', ['country_id' => $id, 'name' => $name, 'code' => $code, 'sort_order' => ++$i, 'active' => 1]);
    return $id;
}

/** Give a country its own copy of a shared list (statuses / expense_categories) and move its records onto the copies. */
function country_customize(int $cid, string $table): int
{
    if (!in_array($table, ['statuses', 'expense_categories'], true)) throw new InvalidArgumentException('bad table');
    if ((int)val("SELECT COUNT(*) FROM $table WHERE country_id = ?", [$cid])) return 0;
    return tx(function () use ($cid, $table) {
        $n = 0;
        foreach (all("SELECT * FROM $table WHERE country_id IS NULL ORDER BY id") as $r) {
            $old = (int)$r['id']; unset($r['id']); $r['country_id'] = $cid;
            $new = insert($table, $r); $n++;
            if ($table === 'statuses') {
                q('UPDATE orders SET status_id = ? WHERE status_id = ? AND country_id = ?', [$new, $old, $cid]);
                q('UPDATE order_status_history SET to_status_id = ? WHERE to_status_id = ? AND order_id IN (SELECT id FROM orders WHERE country_id = ?)', [$new, $old, $cid]);
                q('UPDATE order_status_history SET from_status_id = ? WHERE from_status_id = ? AND order_id IN (SELECT id FROM orders WHERE country_id = ?)', [$new, $old, $cid]);
            } else {
                q('UPDATE expenses SET category_id = ? WHERE category_id = ? AND country_id = ?', [$new, $old, $cid]);
            }
        }
        lookup('__reset');
        log_activity('country.customize', $table, $cid, ['copied' => $n]);
        return $n;
    });
}


/**
 * v5 additive migration: two-step RTO tracking.
 * - Ensure every status scope (global null + each country_id that has statuses) has a system "Returning / RTO" (stage rto).
 * - Rename display name "Returned" → "RTO Received" only when still named "Returned" (custom renames kept).
 * Safe on live data; never deletes or resets orders.
 */
function migrate_rto_statuses(): void
{
    try { db()->query('SELECT id FROM statuses LIMIT 0'); } catch (Throwable $e) { return; }
    // rename only the default English label
    try { q("UPDATE statuses SET name = 'RTO Received' WHERE stage = 'returned' AND name = 'Returned'"); } catch (Throwable $e) { }
    $scopes = all('SELECT DISTINCT country_id FROM statuses');
    if (!$scopes) return;
    foreach ($scopes as $sc) {
        $cid = $sc['country_id'];
        $isGlobal = ($cid === null || $cid === '');
        $exists = $isGlobal
            ? one("SELECT id FROM statuses WHERE stage = 'rto' AND country_id IS NULL")
            : one("SELECT id FROM statuses WHERE stage = 'rto' AND country_id = ?", [(int)$cid]);
        if ($exists) continue;
        $ret = $isGlobal
            ? one("SELECT sort_order FROM statuses WHERE stage = 'returned' AND country_id IS NULL ORDER BY sort_order, id LIMIT 1")
            : one("SELECT sort_order FROM statuses WHERE stage = 'returned' AND country_id = ? ORDER BY sort_order, id LIMIT 1", [(int)$cid]);
        // place just before Returned (between Shipped and Returned in the pipeline list)
        $sort = $ret ? ((int)$ret['sort_order'] - 5) : 65;
        if ($ret && $sort >= (int)$ret['sort_order']) $sort = (int)$ret['sort_order'] - 1;
        if ($sort < 1) $sort = 1;
        $row = ['name' => 'Returning / RTO', 'stage' => 'rto', 'color' => '#f59e0b', 'sort_order' => $sort, 'is_system' => 1, 'active' => 1];
        if (!$isGlobal) $row['country_id'] = (int)$cid;
        try { insert('statuses', $row); } catch (Throwable $e) { error_log('[ecomdash] migrate_rto: ' . $e->getMessage()); }
    }
    try { lookup('__reset'); } catch (Throwable $e) { }
}

/** Adds columns introduced after the first install (safe to run repeatedly). */
/** Long-lived "stay signed in" tokens (selector + hashed validator), DB-backed so server session GC can't log users out. */
function remember_tokens_ddl(): string
{
    return "CREATE TABLE remember_tokens (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, selector VARCHAR(32) NOT NULL UNIQUE,
        validator_hash VARCHAR(64) NOT NULL, prev_hash VARCHAR(64) NULL, rotated_at DATETIME NULL, session_version INT NOT NULL DEFAULT 1,
        user_agent VARCHAR(255) NULL, created_at DATETIME NOT NULL, last_used_at DATETIME NULL, expires_at DATETIME NOT NULL)";
}

function schema_upgrade(): array
{
    $add = [
        ['users', 'prefs', 'TEXT NULL'], ['statuses', 'country_id', 'INT NULL'], ['expense_categories', 'country_id', 'INT NULL'],
        ['couriers', 'country_id', 'INT NULL'], ['couriers', 'is_demo', 'TINYINT(1) NOT NULL DEFAULT 0'], ['products', 'country_id', 'INT NULL'],
        ['accounts', 'country_id', 'INT NULL'], ['expenses', 'country_id', 'INT NULL'], ['receivables', 'country_id', 'INT NULL'],
        ['countries', 'flag', 'VARCHAR(16) NULL'], ['countries', 'warehouse_name', 'VARCHAR(100) NULL'], ['countries', 'is_demo', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['activity_log', 'country_id', 'INT NULL'], ['cod_collections', 'amount_locked', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['cod_collections', 'kind', "VARCHAR(10) NOT NULL DEFAULT 'delivery'"], ['orders', 'courier_fee', 'DECIMAL(12,2) NULL'], ['expense_categories', 'in_order_profit', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['orders', 'rto_at', 'DATETIME NULL'],
    ];
    $done = [];
    foreach ($add as [$t, $c, $ddl]) {
        try { db()->query("SELECT $c FROM $t LIMIT 0"); continue; } catch (Throwable $e) { }
        db()->exec("ALTER TABLE $t ADD COLUMN $c $ddl");
        $done[] = "$t.$c";
    }
    try { db()->query('SELECT id FROM remember_tokens LIMIT 0'); } catch (Throwable $e) { db()->exec(schema_translate(remember_tokens_ddl(), db_driver())); $done[] = 'remember_tokens'; }
    try { db()->query('SELECT user_id FROM user_countries LIMIT 0'); } catch (Throwable $e) {
        db()->exec('CREATE TABLE user_countries (user_id INT NOT NULL, country_id INT NOT NULL, PRIMARY KEY (user_id, country_id))'); $done[] = 'user_countries';
    }
    if ($done) {   // backfill: everything existing belongs to the default country
        $dc = default_country_id();
        foreach (['couriers', 'products', 'accounts', 'receivables'] as $t) q("UPDATE $t SET country_id = ? WHERE country_id IS NULL", [$dc]);
        q('UPDATE expenses SET country_id = COALESCE((SELECT country_id FROM stores WHERE stores.id = expenses.store_id), ?) WHERE country_id IS NULL', [$dc]);
    }
    // new flag: only Ads counts towards order profit by default; salary/rent/misc are overheads (the admin can change this per category)
    if (in_array('expense_categories.in_order_profit', $done, true)) q("UPDATE expense_categories SET in_order_profit = 1 WHERE code = 'ads'");
    if (in_array('products.country_id', $done, true)) {   // SKUs are unique per country now
        try { db()->exec(db_driver() === 'sqlite' ? 'DROP INDEX IF EXISTS ux_products_sku' : 'DROP INDEX ux_products_sku ON products'); } catch (Throwable $e) { }
        try { db()->exec('CREATE UNIQUE INDEX ux_products_sku ON products (country_id, sku)'); $done[] = 'ux_products_sku(country_id, sku)'; } catch (Throwable $e) { error_log('[ecomdash] sku index: ' . $e->getMessage()); }
    }
    return $done;
}
