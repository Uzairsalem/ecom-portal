<?php
declare(strict_types=1);

function cfg(string $key, $default = null)
{
    $c = $GLOBALS['__config'];
    foreach (explode('.', $key) as $k) {
        if (!is_array($c) || !array_key_exists($k, $c)) return $default;
        $c = $c[$k];
    }
    return $c;
}

function storage_path(string $sub = ''): string
{
    return rtrim((string)cfg('storage_path', APP_DIR . '/storage'), '/') . ($sub !== '' ? '/' . ltrim($sub, '/') : '');
}

/* ---------------- Database ---------------- */

function db(?PDO $set = null): PDO
{
    static $pdo = null;
    if ($set) { $pdo = $set; return $pdo; }
    if ($pdo) return $pdo;
    $d = cfg('db');
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (($d['driver'] ?? 'mysql') === 'sqlite') {
        $pdo = new PDO('sqlite:' . $d['sqlite_path'], null, null, $opts);
        $pdo->exec('PRAGMA journal_mode=WAL');
        $pdo->exec('PRAGMA busy_timeout=5000');
    } else {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $d['host'], (int)($d['port'] ?? 3306), $d['name'], $d['charset'] ?? 'utf8mb4');
        $pdo = new PDO($dsn, $d['user'], $d['pass'], $opts);
        $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
    }
    return $pdo;
}

function db_driver(): string
{
    return db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'sqlite' : 'mysql';
}

function q(string $sql, array $p = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st;
}
function one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { $r = q($sql, $p)->fetchColumn(); return $r === false ? null : $r; }

/** Tables that carry an is_demo flag. */
function demo_tables(): array
{
    return ['countries','couriers','users','stores','products','stock_movements','orders','order_items','order_status_history','call_attempts','blacklist',
        'cod_collections','settlement_batches','accounts','ledger_entries','transfers','expenses','receivables','activity_log'];
}

function insert(string $table, array $data): int
{
    if (!empty($GLOBALS['__demo_mode']) && in_array($table, demo_tables(), true) && !array_key_exists('is_demo', $data)) {
        $data['is_demo'] = 1;
    }
    $cols = array_keys($data);
    $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($data));
    return (int)db()->lastInsertId();
}

function update(string $table, array $data, string $where, array $params = []): int
{
    $set = [];
    foreach (array_keys($data) as $c) $set[] = "$c = ?";
    $st = q('UPDATE ' . $table . ' SET ' . implode(', ', $set) . ' WHERE ' . $where, array_merge(array_values($data), $params));
    return $st->rowCount();
}

function tx(callable $fn)
{
    $pdo = db();
    if ($pdo->inTransaction()) return $fn();
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/* ---------------- Time / format ---------------- */

function now(): string { return $GLOBALS['__now_override'] ?? date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }
function days_ago(int $n): string { return date('Y-m-d', strtotime("-$n days")); }
function valid_date(?string $d): bool { return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false; }
function fmt_dt(?string $dt): string { return $dt ? date('d M Y, H:i', strtotime($dt)) : '—'; }
function fmt_d(?string $dt): string { return $dt ? date('d M Y', strtotime($dt)) : '—'; }

function base_currency(): string { return (string)setting('base_currency', cfg('currency', 'AED')); }
function currency(): string { return base_currency(); }
function currency_meta(string $code): array
{
    static $c = null;
    if ($code === '__reset') { $c = null; return []; }
    if ($c === null) { $c = []; try { foreach (all('SELECT * FROM currencies') as $r) $c[$r['code']] = $r; } catch (Throwable $e) { } }
    return $c[$code] ?? ['code' => $code, 'symbol' => $code, 'decimals' => 2, 'symbol_position' => 'before', 'name' => $code];
}
/** Format an amount. $cur null = base currency; false = number only. */
function money($n, $cur = null): string
{
    if ($cur === false) return number_format((float)$n, 2);
    $m = currency_meta($cur ?: ($GLOBALS['__ws_currency'] ?? base_currency()));
    $s = number_format((float)$n, (int)$m['decimals']);
    $neg = (float)$n < 0 ? '-' : '';
    $s = ltrim($s, '-');
    if ($m['symbol_position'] === 'after') return $neg . $s . ' ' . $m['symbol'];
    return $neg . $m['symbol'] . (mb_strlen($m['symbol']) > 1 ? ' ' : '') . $s;
}
function r2($n): float { return round((float)$n + 0.0, 2); }
function pct($a, $b, int $dec = 1): string { return $b > 0 ? number_format($a / $b * 100, $dec) . '%' : '—'; }
function ratio($a, $b, int $dec = 2): string { return $b > 0 ? number_format($a / $b, $dec) : '—'; }

/* ---------------- Escaping / URLs ---------------- */

function e($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function base_url(): string { return rtrim((string)cfg('base_url', ''), '/'); }

function url(string $path = '', array $params = []): string
{
    $path = trim($path, '/');
    $params = array_filter($params, fn($v) => $v !== null && $v !== '');
    if (cfg('pretty_urls', true)) {
        $u = base_url() . '/' . $path;
        return $params ? $u . '?' . http_build_query($params) : $u;
    }
    $params = $path !== '' ? array_merge(['r' => $path], $params) : $params;
    return base_url() . '/index.php' . ($params ? '?' . http_build_query($params) : '');
}

function asset(string $p): string
{
    $f = defined('PUBLIC_DIR') ? PUBLIC_DIR . '/assets/' . $p : '';
    $v = ($f && is_file($f)) ? (string)filemtime($f) : APP_VERSION;
    return base_url() . '/assets/' . $p . '?v=' . $v;
}

function redirect(string $path, array $params = []): never
{
    header('Location: ' . url($path, $params));
    exit;
}
function redirect_back(string $fallback = ''): never
{
    $ref = $_POST['_back'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref && str_starts_with($ref, base_url() . '/')) { header('Location: ' . $ref); exit; }
    redirect($fallback);
}

function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function input(string $k, $d = null) { return $_POST[$k] ?? $_GET[$k] ?? $d; }
function str_in(string $k, string $d = ''): string { $v = input($k, $d); return is_string($v) ? trim($v) : $d; }
function int_in(string $k, int $d = 0): int { $v = input($k, null); return is_numeric($v) ? (int)$v : $d; }
function num_in(string $k, float $d = 0.0): float { $v = input($k, null); return is_numeric($v) ? (float)$v : $d; }

/* ---------------- Flash / CSRF ---------------- */

function flash(string $type, string $msg): void { $_SESSION['_flash'][] = [$type, $msg]; }
function flashes(): array { $f = $_SESSION['_flash'] ?? []; unset($_SESSION['_flash']); return $f; }

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void
{
    $t = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($t) || empty($_SESSION['_csrf']) || !hash_equals($_SESSION['_csrf'], $t)) {
        http_response_code(419);
        if (is_ajax()) json_out(['error' => 'Session expired, reload the page.'], 419);
        render_error(419, 'Your session expired or the form is stale. Go back, reload, and try again.');
    }
}
function is_ajax(): bool { return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest' || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json'); }

function json_out($data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------------- Settings ---------------- */

function setting(string $k, $default = null)
{
    static $cache = null;
    if ($k === '__reset') { $cache = null; return null; }
    if ($cache === null) {
        $cache = [];
        try { foreach (all('SELECT k, v FROM settings') as $r) $cache[$r['k']] = $r['v']; } catch (Throwable $e) { }
    }
    return array_key_exists($k, $cache) ? $cache[$k] : $default;
}
function set_setting(string $k, $v): void
{
    if (one('SELECT k FROM settings WHERE k = ?', [$k])) update('settings', ['v' => (string)$v], 'k = ?', [$k]);
    else insert('settings', ['k' => $k, 'v' => (string)$v]);
    setting('__reset');
}
function app_name(): string { return (string)setting('app_name', cfg('app_name', 'ECOM PORTAL')); }
function business_name(): string { return (string)setting('business_name', app_name()); }

/* ---------------- Activity log ---------------- */

function log_activity(string $action, string $entity = '', ?int $entityId = null, $details = null): void
{
    insert('activity_log', [
        'user_id' => current_user()['id'] ?? null,
        'country_id' => $GLOBALS['__ws_id'] ?? null,
        'action' => $action,
        'entity' => $entity,
        'entity_id' => $entityId,
        'details' => is_string($details) || $details === null ? $details : json_encode($details, JSON_UNESCAPED_UNICODE),
        'ip' => client_ip(),
        'created_at' => now(),
    ]);
}
function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45); }

/* ---------------- Views ---------------- */

function view(string $name, array $vars = [], string $layout = 'layout'): never
{
    $content = render_partial($name, $vars);
    if ($layout) {
        echo render_partial($layout, array_merge($vars, ['content' => $content]));
    } else {
        echo $content;
    }
    exit;
}
function render_partial(string $name, array $vars = []): string
{
    extract($vars, EXTR_SKIP);
    ob_start();
    require APP_DIR . '/views/' . $name . '.php';
    return (string)ob_get_clean();
}
function render_error(int $code, string $msg): never
{
    http_response_code($code);
    $titles = [403 => 'Access denied', 404 => 'Not found', 419 => 'Session expired', 429 => 'Too many requests', 500 => 'Server error'];
    view('error', ['title' => $titles[$code] ?? 'Error', 'code' => $code, 'message' => $msg], current_user() ? 'layout' : 'layout_bare');
}

function paginate(int $total, int $per, int $page): array
{
    $pages = max(1, (int)ceil($total / $per));
    $page = min(max(1, $page), $pages);
    return ['total' => $total, 'per' => $per, 'page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $per];
}

function emirates_default(): array
{
    return ['Dubai', 'Abu Dhabi', 'Sharjah', 'Ajman', 'Umm Al Quwain', 'Ras Al Khaimah', 'Fujairah'];
}
/** Lookup lists (cached per request). $activeOnly=false includes deactivated rows (for display of old records). */
function lookup(string $table, bool $activeOnly = true): array
{
    static $c = [];
    if ($table === '__reset') { $c = []; return []; }
    $key = $table . ($activeOnly ? ':a' : ':all');
    if (!isset($c[$key])) {
        $order = ['couriers' => 'name', 'expense_categories' => 'id', 'accounts' => 'id', 'currencies' => 'code', 'users' => 'name'][$table] ?? 'sort_order, name';
        $c[$key] = [];
        foreach (all("SELECT * FROM $table" . ($activeOnly ? ' WHERE active = 1' : '') . " ORDER BY $order") as $r) $c[$key][(int)$r['id']] = $r;
    }
    return $c[$key];
}
function emirates(bool $activeOnly = true): array { return array_values(array_map(fn($r) => $r['name'], lookup('emirates', $activeOnly))); }
function payment_types(bool $activeOnly = true): array
{
    $o = [];
    foreach (all('SELECT code, name FROM payment_types' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort_order, name') as $r) $o[$r['code']] = $r['name'];
    return $o;
}
function cod_payment_codes(): array { return array_map(fn($r) => $r['code'], all('SELECT code FROM payment_types WHERE is_cod = 1')); }
function call_outcomes(): array
{
    return ['answered' => 'Answered', 'confirmed' => 'Confirmed', 'no_answer' => 'No answer', 'busy' => 'Busy', 'switched_off' => 'Switched off',
        'call_back' => 'Call back later', 'wrong_number' => 'Wrong number', 'refused' => 'Refused / not interested'];
}
function badge(string $label, string $color): string
{
    $c = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#64748b';
    return '<span class="badge" style="--bc:' . $c . '">' . e($label) . '</span>';
}

function activity_label(array $a): string
{
    $d = json_decode((string)$a['details'], true) ?: [];
    return match ($a['action']) {
        'order.create' => 'created an order',
        'order.update' => 'edited order (' . implode(', ', array_keys($d)) . ')',
        'order.status' => 'changed status ' . ($d['from'] ?? '') . ' → ' . ($d['to'] ?? ''),
        'order.call' => 'logged call attempt #' . ($d['attempt'] ?? '') . ' (' . (call_outcomes()[$d['outcome'] ?? ''] ?? '') . ')',
        'order.delete' => 'deleted order ' . ($d['order_no'] ?? ''),
        'orders.import' => 'imported ' . ($d['created'] ?? 0) . ' orders',
        'orders.bulk_status' => 'bulk-updated ' . ($d['count'] ?? 0) . ' orders to ' . ($d['to'] ?? ''),
        'orders.bulk_courier' => 'assigned courier to ' . ($d['count'] ?? 0) . ' orders',
        'settlement.create' => 'recorded a COD settlement (' . ($d['orders'] ?? 0) . ' orders, net ' . money($d['net'] ?? 0) . ')',
        'expense.create' => 'added expense ' . money($d['amount'] ?? 0) . (isset($d['category']) ? ' (' . $d['category'] . ')' : ''),
        'orders.bulk_delete' => 'bulk-deleted ' . ($d['count'] ?? 0) . ' orders',
        'data.delete_orders' => 'deleted ' . ($d['deleted'] ?? 0) . ' orders (data management)',
        'data.delete_all' => 'deleted all ' . ($a['entity'] ?? '') . ' (' . ($d['deleted'] ?? 0) . ', ' . ($d['country'] ?? '') . ')',
        'delete' => 'deleted ' . rtrim((string)$a['entity'], 's') . ' “' . ($d['name'] ?? '') . '”' . (!empty($d['cascade']) ? ' with ' . $d['cascade'] : ''),
        'country.create' => 'added country ' . ($d['name'] ?? ''),
        'demo.seed' => 'loaded demo data', 'demo.remove' => 'removed demo data',
        'login' => 'signed in', 'logout' => 'signed out',
        default => str_replace(['.', '_'], [' ', ' '], $a['action']),
    };
}
