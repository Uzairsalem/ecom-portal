<?php
declare(strict_types=1);

/* ---------- Countries / regions / FX / tax ---------- */

function country(?int $id): ?array
{
    static $c = [];
    if ($id === -1) { $c = []; return null; }
    if (!$id) $id = (int)setting('default_country_id', 1);
    if (!array_key_exists($id, $c)) $c[$id] = one('SELECT * FROM countries WHERE id = ?', [$id]);
    return $c[$id];
}
function default_country_id(): int { return (int)setting('default_country_id', 1); }
function countries(bool $activeOnly = true): array { return lookup('countries', $activeOnly); }
function regions_for(int $countryId, bool $activeOnly = true): array
{
    return all('SELECT * FROM regions WHERE country_id = ?' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY sort_order, name', [$countryId]);
}
function region(?int $id): ?array { return $id ? one('SELECT * FROM regions WHERE id = ?', [$id]) : null; }

/** Rate: 1 unit of $code = X units of base currency, effective on $date (latest rate on/before date, else earliest). */
function fx_rate(string $code, ?string $date = null): float
{
    static $cache = [];
    if ($code === '__reset') { $cache = []; return 1.0; }
    if ($code === '' || $code === base_currency()) return 1.0;
    $date = $date ? substr($date, 0, 10) : today();
    $k = "$code|$date";
    if (!isset($cache[$k])) {
        $r = val('SELECT rate_to_base FROM exchange_rates WHERE currency_code = ? AND effective_date <= ? ORDER BY effective_date DESC, id DESC LIMIT 1', [$code, $date]);
        if ($r === null) $r = val('SELECT rate_to_base FROM exchange_rates WHERE currency_code = ? ORDER BY effective_date ASC LIMIT 1', [$code]);
        $cache[$k] = $r === null ? 1.0 : (float)$r;
    }
    return $cache[$k];
}
function to_base(float $amount, string $code, ?string $date = null): float { return r2($amount * fx_rate($code, $date)); }

/** Re-snapshot fx_rate on orders/expenses (after admin edits rates). Returns rows updated. */
function fx_recalculate(): int
{
    fx_rate('__reset');
    $n = 0;
    foreach (all('SELECT id, currency, created_at, fx_rate FROM orders WHERE currency <> ?', [base_currency()]) as $o) {
        $r = fx_rate($o['currency'], $o['created_at']);
        if (abs($r - (float)$o['fx_rate']) > 1e-9) { update('orders', ['fx_rate' => $r], 'id = ?', [$o['id']]); $n++; }
    }
    q('UPDATE orders SET fx_rate = 1 WHERE currency = ?', [base_currency()]);
    foreach (all('SELECT id, currency, expense_date, fx_rate FROM expenses WHERE currency <> ?', [base_currency()]) as $x) {
        $r = fx_rate($x['currency'], $x['expense_date']);
        if (abs($r - (float)$x['fx_rate']) > 1e-9) { update('expenses', ['fx_rate' => $r], 'id = ?', [$x['id']]); $n++; }
    }
    q('UPDATE expenses SET fx_rate = 1 WHERE currency = ?', [base_currency()]);
    return $n;
}

/** Tax rate (percent) that applies to a country/region, 0 if tax disabled. */
function tax_rate_for(?int $countryId, ?int $regionId = null): float
{
    $c = country($countryId);
    if (!$c || empty($c['tax_enabled'])) return 0.0;
    if ($regionId) {
        $r = region($regionId);
        if ($r && $r['tax_rate'] !== null && $r['tax_rate'] !== '') return (float)$r['tax_rate'];
    }
    return (float)$c['tax_rate'];
}

/* ---------- Phones ---------- */

/**
 * Normalise a phone number to E.164 using the country's rules (default country = UAE).
 * UAE examples: 050 123 4567, 501234567, 971501234567, 00971501234567, +971 (0)50-1234567  ->  +971501234567
 * US examples: (212) 555-0123, 1 212 555 0123 -> +12125550123
 */
function normalize_phone(?string $raw, ?int $countryId = null): string
{
    $raw = trim((string)$raw);
    if ($raw === '') return '';
    $c = country($countryId) ?? ['phone_code' => '971', 'trunk_prefix' => '0', 'nsn_lengths' => '8,9'];
    $cc = (string)$c['phone_code'];
    $trunk = (string)($c['trunk_prefix'] ?? '');
    $lens = array_map('intval', explode(',', (string)$c['nsn_lengths']));
    $hasPlus = str_starts_with($raw, '+');
    $d = preg_replace('/\D+/', '', $raw);
    if ($d === '') return '';
    if (str_starts_with($d, '00')) { $d = substr($d, 2); $hasPlus = true; }
    // Already international with this country's code
    if (str_starts_with($d, $cc)) {
        $rest = substr($d, strlen($cc));
        if ($trunk !== '' && str_starts_with($rest, $trunk) && in_array(strlen($rest) - strlen($trunk), $lens, true)) $rest = substr($rest, strlen($trunk));
        if ($hasPlus || in_array(strlen($rest), $lens, true)) return '+' . $cc . $rest;
    }
    if ($hasPlus) return '+' . $d;
    if ($trunk !== '' && str_starts_with($d, $trunk) && in_array(strlen($d) - strlen($trunk), $lens, true)) return '+' . $cc . substr($d, strlen($trunk));
    if (in_array(strlen($d), $lens, true)) return '+' . $cc . $d;
    return $d;
}

function is_valid_phone(string $e164, ?int $countryId = null): bool
{
    $c = country($countryId);
    if (!$c || !str_starts_with($e164, '+' . $c['phone_code'])) return (bool)preg_match('/^\+\d{8,15}$/', $e164);
    $nsn = substr($e164, strlen($c['phone_code']) + 1);
    if (!empty($c['phone_pattern'])) return (bool)@preg_match('/' . str_replace('/', '\/', $c['phone_pattern']) . '/', $nsn);
    return in_array(strlen($nsn), array_map('intval', explode(',', $c['nsn_lengths'])), true);
}

/** Duplicate / blacklist check for a phone number. */
function phone_check(string $phone, ?int $excludeOrderId = null, ?int $countryId = null): array
{
    $p = normalize_phone($phone, $countryId);
    if ($p === '') return ['phone' => '', 'valid' => false, 'orders' => [], 'count' => 0, 'returns' => 0, 'delivered' => 0, 'cancelled' => 0, 'blacklisted' => false, 'reason' => null];
    $params = [$p, $p];
    $ex = '';
    if ($excludeOrderId) { $ex = ' AND o.id <> ?'; $params[] = $excludeOrderId; }
    $orders = all("SELECT o.id, o.order_no, o.customer_name, o.total, o.currency, o.created_at, s.name AS status, s.stage, s.color
        FROM orders o JOIN statuses s ON s.id = o.status_id WHERE (o.phone = ? OR o.alt_phone = ?)$ex ORDER BY o.created_at DESC LIMIT 20", $params);
    $bl = one('SELECT reason FROM blacklist WHERE phone = ?', [$p]);
    return [
        'phone' => $p,
        'valid' => is_valid_phone($p, $countryId),
        'orders' => $orders,
        'count' => count($orders),
        'returns' => count(array_filter($orders, fn($o) => in_array($o['stage'], ['rto', 'returned'], true))),
        'delivered' => count(array_filter($orders, fn($o) => $o['stage'] === 'delivered')),
        'cancelled' => count(array_filter($orders, fn($o) => in_array($o['stage'], ['cancelled', 'discarded'], true))),
        'blacklisted' => (bool)$bl,
        'reason' => $bl['reason'] ?? null,
    ];
}
