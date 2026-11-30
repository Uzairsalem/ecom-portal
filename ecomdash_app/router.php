<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

// Security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'self'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

set_exception_handler(function (Throwable $e) {
    error_log('[ecomdash] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) http_response_code(500);
    $msg = cfg('debug') ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')' : 'Something went wrong. The error was logged.';
    if (is_ajax()) { echo json_encode(['error' => $msg]); exit; }
    try { render_error(500, $msg); } catch (Throwable $x) { echo '<h1>Server error</h1><p>' . e($msg) . '</p>'; }
});

// Resolve route
$route = '';
if (isset($_GET['r'])) {
    $route = trim((string)$_GET['r'], '/');
} else {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $basePath = rtrim(parse_url(base_url(), PHP_URL_PATH) ?: '', '/');
    if ($basePath !== '' && str_starts_with($path, $basePath)) $path = substr($path, strlen($basePath));
    $path = preg_replace('#^/index\.php#', '', $path);
    $route = trim(rawurldecode($path), '/');
}
if (!preg_match('#^[a-z0-9/_-]*$#', $route)) render_error(404, 'Page not found.');

$routes = [
    '' => 'dashboard', 'login' => 'login', 'logout' => 'logout', 'install' => 'install',
    'orders' => 'orders', 'orders/new' => 'order_form', 'orders/edit' => 'order_form', 'orders/view' => 'order_view',
    'orders/bulk' => 'orders_bulk', 'orders/import' => 'orders_import', 'orders/export' => 'orders_export', 'orders/print' => 'orders_print',
    'api/phone-check' => 'api', 'api/products' => 'api', 'api/regions' => 'api',
    'products' => 'products', 'products/edit' => 'product_form', 'products/stock' => 'product_stock',
    'settlements' => 'settlements', 'settlements/courier' => 'settlement_courier', 'settlements/batch' => 'settlement_batch',
    'expenses' => 'expenses', 'expenses/edit' => 'expense_form', 'expenses/file' => 'expense_file',
    'accounts' => 'accounts', 'accounts/ledger' => 'account_ledger', 'receivables' => 'receivables', 'couriers' => 'couriers',
    'reports' => 'reports', 'activity' => 'activity', 'users' => 'users', 'users/edit' => 'user_form',
    'blacklist' => 'blacklist', 'settings' => 'settings', 'media' => 'media', 'profile' => 'profile', 'overview' => 'overview',
];
if (!isset($routes[$route])) { start_session(); render_error(404, 'Page not found.'); }
$GLOBALS['__route'] = $route;

if ($route !== 'install') {
    if (!tables_exist() || !is_installed()) {
        if (cfg('installer_enabled', true)) redirect('install');
        http_response_code(503); echo 'Not installed.'; exit;
    }
    // New version uploaded over an existing install: add missing columns/tables once (idempotent).
    if (setting('schema_version') !== SCHEMA_VERSION) {
        try { install_schema(); set_setting('schema_version', SCHEMA_VERSION); }
        catch (Throwable $e) { error_log('[ecomdash] schema upgrade failed: ' . $e->getMessage()); }
        current_user(null, true);   // the migration ran before the session started; resolve the user fresh
    }
}
start_session();
if (is_post()) csrf_check();
if (current_user() && !in_array($route, ['install', 'login', 'logout'], true)) {
    $wsBefore = $_SESSION['ws'] ?? null;
    current_country_id();                         // resolves & validates the country workspace (?ws= switches)
    if (isset($_GET['ws']) && $wsBefore !== ($_SESSION['ws'] ?? null)) save_user_prefs();
    if (isset($_GET['ws']) && !is_post() && !is_ajax()) {   // clean URL after switching
        $qs = $_GET; unset($qs['ws'], $qs['r']);
        $target = in_array($route, ['orders/view', 'orders/edit', 'products/edit', 'products/stock', 'settlements/courier', 'settlements/batch', 'accounts/ledger', 'expenses/edit'], true) ? '' : $route;
        redirect($target, $target === $route ? $qs : []);
    }
}
require __DIR__ . '/pages/' . $routes[$route] . '.php';
