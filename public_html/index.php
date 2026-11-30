<?php
/**
 * ECOM PORTAL – public front controller.
 * Only this file, .htaccess and /assets live in the web root. The application code
 * lives in a private folder next to (outside) the web root.
 */
define('PUBLIC_DIR', __DIR__);

// Built-in PHP dev server: serve static files directly.
if (PHP_SAPI === 'cli-server') {
    $f = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($f !== __DIR__ . '/' && is_file($f) && !str_ends_with($f, '.php')) return false;
}

$candidates = [];
if (is_file(__DIR__ . '/app-path.php')) $candidates[] = require __DIR__ . '/app-path.php'; // optional: <?php return '/home/site/ecomdash_app';
if (getenv('ECOMDASH_APP')) $candidates[] = getenv('ECOMDASH_APP');
$candidates[] = dirname(__DIR__) . '/ecomdash_app';
$candidates[] = dirname(__DIR__) . '/app';
$candidates[] = __DIR__ . '/_app'; // fallback inside web root (protected by .htaccess)

foreach ($candidates as $dir) {
    if ($dir && is_file(rtrim($dir, '/') . '/router.php')) {
        require rtrim($dir, '/') . '/router.php';
        exit;
    }
}
http_response_code(500);
echo '<h1>Application folder not found</h1><p>Upload the <code>ecomdash_app</code> folder next to the web root, or create <code>app-path.php</code> returning its absolute path. See DEPLOY.md.</p>';
