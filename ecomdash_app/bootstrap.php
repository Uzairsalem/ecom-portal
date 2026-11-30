<?php
declare(strict_types=1);

define('APP_DIR', __DIR__);
define('APP_VERSION', '1.2.1');

$__cfgFile = getenv('ECOMDASH_CONFIG') ?: (APP_DIR . '/config.php');
if (!is_file($__cfgFile)) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(500);
        echo '<h1>EcomDash is not configured</h1><p>Copy <code>config.sample.php</code> to <code>config.php</code> in the app folder and fill in your database details.</p>';
        exit;
    }
    fwrite(STDERR, "Missing config: $__cfgFile\n");
    exit(1);
}
$GLOBALS['__config'] = require $__cfgFile;
date_default_timezone_set($GLOBALS['__config']['timezone'] ?? 'Asia/Dubai');
mb_internal_encoding('UTF-8');

if (!empty($GLOBALS['__config']['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}
$__st = $GLOBALS['__config']['storage_path'] ?? (APP_DIR . '/storage');
foreach (['', '/uploads', '/logs', '/cache'] as $d) {
    if (!is_dir($__st . $d)) @mkdir($__st . $d, 0775, true);
}
ini_set('log_errors', '1');
ini_set('error_log', $__st . '/logs/php-error.log');

require APP_DIR . '/lib/core.php';
require APP_DIR . '/lib/auth.php';
require APP_DIR . '/lib/context.php';
require APP_DIR . '/lib/delete.php';
require APP_DIR . '/lib/schema.php';
require APP_DIR . '/lib/phone.php';
require APP_DIR . '/lib/orders.php';
require APP_DIR . '/lib/stock.php';
require APP_DIR . '/lib/finance.php';
require APP_DIR . '/lib/reports.php';
require APP_DIR . '/lib/xlsx.php';
require APP_DIR . '/lib/csv.php';
require APP_DIR . '/lib/charts.php';
require APP_DIR . '/lib/demo.php';
require APP_DIR . '/lib/settings_spec.php';
require APP_DIR . '/lib/identity.php';
require APP_DIR . '/views/_icons.php';
