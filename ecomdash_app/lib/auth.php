<?php
declare(strict_types=1);

function roles(): array { return ['admin' => 'Admin', 'manager' => 'Manager', 'agent' => 'Agent / Staff']; }

function role_perms(): array
{
    $agent = ['orders.view', 'orders.create', 'orders.edit', 'orders.status', 'orders.calls', 'orders.bulk_status', 'orders.print', 'products.view'];
    $manager = array_merge($agent, ['orders.assign', 'orders.delete', 'orders.bulk_courier', 'orders.import', 'orders.export', 'products.manage', 'stock.adjust',
        'expenses.view', 'expenses.create', 'expenses.edit', 'expenses.delete', 'reports.view', 'finance.totals', 'settlements.view', 'blacklist.manage']);
    return [
        'admin' => ['*'],
        'manager' => $manager,
        'agent' => $agent,
    ];
}

function can(string $perm, ?array $u = null): bool
{
    $u = $u ?? current_user();
    if (!$u || empty($u['active'])) return false;
    $perms = role_perms()[$u['role']] ?? [];
    if (in_array('*', $perms, true)) return true;
    if (in_array($perm, $perms, true)) return true;
    if ($u['role'] === 'agent' && !empty($u['can_add_expenses']) && in_array($perm, ['expenses.create', 'expenses.view_own'], true)) return true;
    return false;
}

function require_perm(string $perm): void
{
    require_login();
    if (!can($perm)) render_error(403, 'You do not have permission to access this page.');
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || str_starts_with(base_url(), 'https://');
    $path = parse_url(base_url(), PHP_URL_PATH) ?: '/';
    session_name((string)cfg('session_name', 'ecomdash_sid'));
    // Users stay signed in until they click Logout: long session cookie + GC lifetime, sessions kept in app storage (not the
    // system /tmp that distro cron jobs clean), and a DB-backed rotating remember-me token as the backstop.
    $life = remember_lifetime();
    session_set_cookie_params(['lifetime' => $life, 'path' => rtrim($path, '/') . '/', 'secure' => $https && PHP_SAPI !== 'cli-server', 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)$life);
    ini_set('session.cookie_lifetime', (string)$life);
    $sp = storage_path('sessions');
    if (!is_dir($sp)) @mkdir($sp, 0770, true);
    if (is_dir($sp) && is_writable($sp)) session_save_path($sp);
    session_start();
    // optional idle sign-out only if explicitly configured (default: never)
    $idle = (int)cfg('idle_logout_minutes', 0) * 60;   // legacy 'session_idle_minutes' is deliberately ignored
    if ($idle > 0 && !empty($_SESSION['uid']) && isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > $idle) {
        remember_forget();
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['_flash'][] = ['info', 'You were signed out after a period of inactivity.'];
    }
    if (empty($_SESSION['uid'])) remember_login();
    elseif (time() - (int)($_SESSION['cookie_refreshed'] ?? 0) > 86400) {
        // rolling: push both cookies' expiry forward once a day while the user is active
        $_SESSION['cookie_refreshed'] = time();
        if (!headers_sent()) setcookie(session_name(), session_id(), auth_cookie_opts(time() + $life));
        remember_touch();
    }
    $_SESSION['last_seen'] = time();
}

function remember_lifetime(): int { return max(86400, (int)cfg('remember_days', 365) * 86400); }
function remember_cookie_name(): string { return (string)cfg('session_name', 'ecomdash_sid') . '_rm'; }
function auth_cookie_opts(int $expires): array
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || str_starts_with(base_url(), 'https://');
    $path = parse_url(base_url(), PHP_URL_PATH) ?: '/';
    return ['expires' => $expires, 'path' => rtrim($path, '/') . '/', 'secure' => $https && PHP_SAPI !== 'cli-server', 'httponly' => true, 'samesite' => 'Lax'];
}
function remember_set_cookie(string $value, int $expires): void
{
    $_COOKIE[remember_cookie_name()] = $value;
    if (!headers_sent()) setcookie(remember_cookie_name(), $value, auth_cookie_opts($expires));
}
function remember_parse(): ?array
{
    $v = (string)($_COOKIE[remember_cookie_name()] ?? '');
    if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $v, $m)) return null;
    return [$m[1], $m[2]];
}

/** Issue a new remember-me token for the user (on login). */
function remember_issue(array $u): void
{
    try {
        $sel = bin2hex(random_bytes(12)); $val = bin2hex(random_bytes(32)); $exp = time() + remember_lifetime();
        insert('remember_tokens', ['user_id' => (int)$u['id'], 'selector' => $sel, 'validator_hash' => hash('sha256', $val), 'session_version' => (int)$u['session_version'],
            'user_agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), 'created_at' => now(), 'last_used_at' => now(), 'expires_at' => date('Y-m-d H:i:s', $exp)]);
        remember_set_cookie("$sel:$val", $exp);
        $_SESSION['cookie_refreshed'] = time();
        q('DELETE FROM remember_tokens WHERE expires_at < ?', [now()]);
    } catch (Throwable $e) { error_log('[ecomdash] remember_issue: ' . $e->getMessage()); }
}

/** Restore a signed-out session from a valid remember-me cookie; rotates the validator every time it is used. */
function remember_login(): bool
{
    $p = remember_parse();
    if (!$p) return false;
    try {
        [$sel, $val] = $p;
        $t = one('SELECT * FROM remember_tokens WHERE selector = ?', [$sel]);
        $h = hash('sha256', $val);
        $graceOk = $t && $t['prev_hash'] && hash_equals((string)$t['prev_hash'], $h) && $t['rotated_at'] && time() - strtotime($t['rotated_at']) < 120; // parallel requests during rotation
        if (!$t || strtotime($t['expires_at']) < time() || (!hash_equals((string)$t['validator_hash'], $h) && !$graceOk)) { remember_set_cookie('', time() - 3600); return false; }
        $u = one('SELECT * FROM users WHERE id = ? AND active = 1', [(int)$t['user_id']]);
        if (!$u || (int)$u['session_version'] !== (int)$t['session_version']) {   // password changed / user disabled => token invalid
            q('DELETE FROM remember_tokens WHERE id = ?', [$t['id']]); remember_set_cookie('', time() - 3600); return false;
        }
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['sv'] = (int)$u['session_version'];
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        $_SESSION['cookie_refreshed'] = time();
        if (!$graceOk) {
            $nv = bin2hex(random_bytes(32)); $exp = time() + remember_lifetime();
            update('remember_tokens', ['prev_hash' => $t['validator_hash'], 'validator_hash' => hash('sha256', $nv), 'rotated_at' => now(), 'last_used_at' => now(), 'expires_at' => date('Y-m-d H:i:s', $exp)], 'id = ?', [$t['id']]);
            remember_set_cookie("$sel:$nv", $exp);
        }
        current_user(null, true);
        return true;
    } catch (Throwable $e) { error_log('[ecomdash] remember_login: ' . $e->getMessage()); return false; }
}

/** Rolling expiry for an active user: extend the token + cookie (same validator). */
function remember_touch(): void
{
    $p = remember_parse();
    try {
        if (!$p) { if ($u = current_user()) remember_issue($u); return; }
        $exp = time() + remember_lifetime();
        $t = one('SELECT id, user_id FROM remember_tokens WHERE selector = ?', [$p[0]]);
        if (!$t || (int)$t['user_id'] !== (int)($_SESSION['uid'] ?? 0)) { if ($u = current_user()) remember_issue($u); return; }
        update('remember_tokens', ['last_used_at' => now(), 'expires_at' => date('Y-m-d H:i:s', $exp)], 'id = ?', [$t['id']]);
        remember_set_cookie($p[0] . ':' . $p[1], $exp);
    } catch (Throwable $e) { error_log('[ecomdash] remember_touch: ' . $e->getMessage()); }
}

/** Invalidate this browser's token (logout). */
function remember_forget(): void
{
    $p = remember_parse();
    try { if ($p) q('DELETE FROM remember_tokens WHERE selector = ?', [$p[0]]); } catch (Throwable $e) { }
    if (isset($_COOKIE[remember_cookie_name()])) remember_set_cookie('', time() - 3600);
}

function current_user(?array $set = null, bool $clear = false): ?array
{
    static $u = false;
    if ($clear) { $u = false; return null; }
    if ($set !== null) { $u = $set; return $u; }
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $row = one('SELECT * FROM users WHERE id = ? AND active = 1', [(int)$_SESSION['uid']]);
        if ($row && (int)($row['session_version'] ?? 0) === (int)($_SESSION['sv'] ?? -1)) $u = $row;
        else unset($_SESSION['uid']);
    }
    return $u;
}

function require_login(): void
{
    if (!current_user()) {
        if (is_ajax()) json_out(['error' => 'Not signed in'], 401);
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('login');
    }
}

/** Returns [ok(bool), message]. */
function attempt_login(string $email, string $password): array
{
    $email = mb_strtolower(trim($email));
    $ip = client_ip();
    $since = date('Y-m-d H:i:s', time() - (int)cfg('login_window_minutes', 15) * 60);
    $fails = (int)val('SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND attempted_at >= ? AND (ip = ? OR email = ?)', [$since, $ip, $email]);
    if ($fails >= (int)cfg('login_max_attempts', 5)) {
        return [false, 'Too many failed attempts. Try again in ' . (int)cfg('login_window_minutes', 15) . ' minutes.'];
    }
    $u = one('SELECT * FROM users WHERE email = ?', [$email]);
    $ok = $u && $u['active'] && password_verify($password, $u['password_hash']);
    if (!$u) password_verify($password, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG'); // timing equaliser
    insert('login_attempts', ['ip' => $ip, 'email' => $email, 'success' => $ok ? 1 : 0, 'attempted_at' => now()]);
    if (!$ok) return [false, 'Invalid email or password.'];
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
    }
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['sv'] = (int)$u['session_version'];
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    update('users', ['last_login_at' => now()], 'id = ?', [$u['id']]);
    remember_forget();
    remember_issue($u);
    current_user(null, true);
    current_user($u);
    load_user_prefs($u);
    log_activity('login', 'user', (int)$u['id']);
    // prune old attempts
    q('DELETE FROM login_attempts WHERE attempted_at < ?', [date('Y-m-d H:i:s', time() - 86400 * 7)]);
    return [true, ''];
}

function logout(): void
{
    if (current_user()) log_activity('logout', 'user', (int)current_user()['id']);
    remember_forget();
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) session_regenerate_id(true);
    current_user(null, true);
}

function user_create(array $d): int
{
    $email = mb_strtolower(trim($d['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid email address.');
    if (strlen($d['password'] ?? '') < 8) throw new InvalidArgumentException('Password must be at least 8 characters.');
    if (!isset(roles()[$d['role'] ?? ''])) throw new InvalidArgumentException('Invalid role.');
    if (one('SELECT id FROM users WHERE email = ?', [$email])) throw new InvalidArgumentException('A user with this email already exists.');
    return insert('users', [
        'name' => trim($d['name'] ?? '') ?: $email,
        'email' => $email,
        'password_hash' => password_hash($d['password'], PASSWORD_DEFAULT),
        'role' => $d['role'],
        'can_add_expenses' => !empty($d['can_add_expenses']) ? 1 : 0,
        'active' => 1,
        'session_version' => 1,
        'created_at' => now(),
    ]);
}

function user_set_password(int $id, string $password): void
{
    if (strlen($password) < 8) throw new InvalidArgumentException('Password must be at least 8 characters.');
    // bump session_version so existing sessions of that user are logged out
    q('UPDATE users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
    // every "stay signed in" token of that user becomes invalid
    try { q('DELETE FROM remember_tokens WHERE user_id = ?', [$id]); } catch (Throwable $e) { }
}

function users_list(bool $activeOnly = true): array
{
    return all('SELECT id, name, role FROM users' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY name');
}
