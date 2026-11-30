<?php
declare(strict_types=1);

/* ---------- Store access & global store filter ---------- */

/** Store restriction inside a country workspace. null = all stores of that country.
 *  Store assignments are per country: if a user has no stores assigned in a country, they see all of its stores. */
function user_store_ids(?array $u = null, ?int $cid = null): ?array
{
    $u = $u ?? current_user();
    if (!$u || $u['role'] === 'admin') return null;
    $cid = $cid ?? current_country_id();
    $ids = array_map('intval', array_column(all('SELECT us.store_id FROM user_stores us JOIN stores s ON s.id = us.store_id WHERE us.user_id = ? AND s.country_id = ?', [(int)$u['id'], $cid]), 'store_id'));
    return $ids ?: null;
}

function allowed_stores(bool $activeOnly = true, ?int $cid = null): array
{
    $cid = $cid ?? current_country_id();
    $all = array_filter(lookup('stores', $activeOnly), fn($s) => (int)$s['country_id'] === $cid);
    $ids = user_store_ids();
    return $ids === null ? $all : array_filter($all, fn($s) => in_array((int)$s['id'], $ids, true));
}

function user_can_store(?int $storeId, ?array $u = null): bool
{
    $cid = $storeId ? (int)val('SELECT country_id FROM stores WHERE id = ?', [$storeId]) : null;
    $ids = user_store_ids($u, $cid ?: null);
    if ($ids === null) return true;
    return $storeId !== null && in_array($storeId, $ids, true);
}

/** Currently selected store filter (0 = all allowed stores). Persisted in session. */
function selected_store(): int
{
    if (isset($_GET['store'])) {
        $_SESSION['f_store'] = (int)$_GET['store'];
    }
    $s = (int)($_SESSION['f_store'] ?? 0);
    if ($s && (!user_can_store($s) || !isset(allowed_stores(false)[$s]))) $s = 0;
    return $s;
}

/** SQL fragment restricting $col to selected/allowed stores. */
function store_scope(string $col, array &$params, ?int $selected = null): string
{
    $selected = $selected ?? selected_store();
    if ($selected) { $params[] = $selected; return " AND $col = ?"; }
    $ids = user_store_ids();
    if ($ids === null) return '';
    return " AND $col IN (" . implode(',', array_map('intval', $ids)) . ')';
}

/* ---------- Global date range ---------- */

function date_presets(): array
{
    return ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days',
        'this_month' => 'This month', 'last_month' => 'Last month', 'all' => 'All time', 'custom' => 'Custom'];
}

function preset_range(string $p): array
{
    $t = today();
    switch ($p) {
        case 'today': return [$t, $t];
        case 'yesterday': $y = days_ago(1); return [$y, $y];
        case '7d': return [days_ago(6), $t];
        case 'this_month': return [date('Y-m-01'), $t];
        case 'last_month': return [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))];
        case 'all':
            $min = null;
            try { $min = val('SELECT MIN(created_at) FROM orders WHERE country_id = ?', [current_country_id()]); } catch (Throwable $e) { }
            return [$min ? substr((string)$min, 0, 10) : days_ago(29), $t];
        case '30d':
        default: return [days_ago(29), $t];
    }
}

/** Global date range, persisted in the session, overridable by ?preset= or ?from=&to= */
function date_range(): array
{
    $sess = $_SESSION['f_range'] ?? ['preset' => '30d'];
    if (isset($_GET['preset']) && isset(date_presets()[$_GET['preset']]) && $_GET['preset'] !== 'custom') {
        $sess = ['preset' => $_GET['preset']];
    } elseif (valid_date($_GET['from'] ?? null) && valid_date($_GET['to'] ?? null)) {
        $sess = ['preset' => 'custom', 'from' => $_GET['from'], 'to' => $_GET['to']];
    }
    if (isset($_GET['compare'])) $_SESSION['f_compare'] = $_GET['compare'] ? 1 : 0;
    $changed = ($_SESSION['f_range'] ?? null) !== $sess || isset($_GET['compare']);
    $_SESSION['f_range'] = $sess;
    if ($changed) save_user_prefs();
    if ($sess['preset'] === 'custom') {
        [$f, $t] = [$sess['from'], $sess['to']];
        if ($f > $t) [$f, $t] = [$t, $f];
    } else {
        [$f, $t] = preset_range($sess['preset']);
    }
    $days = (int)round((strtotime($t) - strtotime($f)) / 86400) + 1;
    $pt = date('Y-m-d', strtotime($f . ' -1 day'));
    $pf = date('Y-m-d', strtotime($pt . ' -' . ($days - 1) . ' days'));
    $label = $sess['preset'] === 'custom' ? (fmt_d($f) . ' – ' . fmt_d($t)) : date_presets()[$sess['preset']];
    return ['from' => $f, 'to' => $t, 'preset' => $sess['preset'], 'days' => $days, 'label' => $label,
        'prev_from' => $pf, 'prev_to' => $pt, 'compare' => !empty($_SESSION['f_compare'])];
}

function day_list(string $from, string $to): array
{
    $out = [];
    for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) $out[] = date('Y-m-d', $d);
    return $out;
}

/* ---------- Country workspaces ---------- */

/** null = all countries. */
function user_country_ids(?array $u = null): ?array
{
    $u = $u ?? current_user();
    if (!$u || $u['role'] === 'admin') return null;
    $ids = array_map('intval', array_column(all('SELECT country_id FROM user_countries WHERE user_id = ?', [(int)$u['id']]), 'country_id'));
    return $ids ?: null;
}
function user_can_country(int $cid, ?array $u = null): bool { $ids = user_country_ids($u); return $ids === null || in_array($cid, $ids, true); }
function allowed_countries(): array
{
    $ids = user_country_ids();
    return array_filter(lookup('countries'), fn($c) => $ids === null || in_array((int)$c['id'], $ids, true));
}

/** The active country workspace (validated against user access). ?ws=ID switches. */
function current_country_id(?int $set = null): int
{
    static $cur = null;
    if ($set === -1) { $cur = null; return 0; }
    if ($set !== null) {
        $cur = $set; $GLOBALS['__ws_id'] = $set;
        if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['ws'] = $set;
        $GLOBALS['__ws_currency'] = (string)(country($set)['currency_code'] ?? base_currency());
        return $cur;
    }
    if ($cur !== null) return $cur;
    $allowed = allowed_countries();
    $want = isset($_GET['ws']) ? (int)$_GET['ws'] : (int)($_SESSION['ws'] ?? 0);
    if (!$want || !isset($allowed[$want])) {
        $def = default_country_id();
        $want = isset($allowed[$def]) ? $def : (int)(array_key_first($allowed) ?? $def);
    }
    if (isset($_GET['ws']) && ($_SESSION['ws'] ?? null) !== $want) { unset($_SESSION['f_store']); }
    return current_country_id($want);
}
function ws(): array { return country(current_country_id()) ?? []; }
function ws_currency(): string { current_country_id(); return (string)($GLOBALS['__ws_currency'] ?? base_currency()); }

/** Rows of a country-scoped table for the current workspace. */
function ws_lookup(string $table, bool $activeOnly = true, ?int $cid = null): array
{
    $cid = $cid ?? current_country_id();
    return array_filter(lookup($table, $activeOnly), fn($r) => (int)($r['country_id'] ?? 0) === $cid);
}

/** Per-country configurable sets (statuses, expense categories): country-specific rows if any exist, else global ones. */
function ws_config_rows(string $table, bool $activeOnly = true, ?int $cid = null): array
{
    $cid = $cid ?? current_country_id();
    $all = lookup($table, $activeOnly);
    $own = array_filter($all, fn($r) => (int)($r['country_id'] ?? 0) === $cid && $cid);
    if ($own) return $own;
    $hasOwn = $cid && (int)val("SELECT COUNT(*) FROM $table WHERE country_id = ?", [$cid]) > 0;
    return $hasOwn ? [] : array_filter($all, fn($r) => $r['country_id'] === null);
}

function save_user_prefs(): void
{
    $u = current_user();
    if (!$u) return;
    $prefs = ['f_range' => $_SESSION['f_range'] ?? null, 'f_compare' => $_SESSION['f_compare'] ?? 0, 'ws' => $_SESSION['ws'] ?? null];
    $json = json_encode($prefs);
    if ($json !== ($u['prefs'] ?? null)) { update('users', ['prefs' => $json], 'id = ?', [$u['id']]); }
}
function load_user_prefs(array $u): void
{
    $p = json_decode((string)($u['prefs'] ?? ''), true) ?: [];
    foreach (['f_range', 'f_compare', 'ws'] as $k) if (isset($p[$k])) $_SESSION[$k] = $p[$k];
}
