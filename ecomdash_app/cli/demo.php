<?php
// Usage: php cli/demo.php seed   |   php cli/demo.php remove
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require dirname(__DIR__) . '/bootstrap.php';
$cmd = $argv[1] ?? '';
if ($cmd === 'seed') {
    $t = microtime(true);
    $s = demo_seed(isset($argv[2]) ? (int)$argv[2] : null, (int)($argv[3] ?? 60));
    echo 'Demo data loaded: ' . json_encode($s) . ' in ' . round(microtime(true) - $t, 1) . "s\n";
} elseif ($cmd === 'remove') {
    $c = demo_remove();
    echo 'Demo data removed: ' . json_encode(array_filter($c)) . "\n";
} else {
    fwrite(STDERR, "Usage: php cli/demo.php seed|remove\n");
    exit(1);
}
