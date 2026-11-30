<?php
// Usage: php cli/install.php --email=admin@example.com --password=change-me-please [--name="Admin"]
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require dirname(__DIR__) . '/bootstrap.php';
$o = getopt('', ['email:', 'password:', 'name::']);
install_schema();
echo "Schema OK (" . db_driver() . ")\n";
if (is_installed()) { echo "An admin already exists – nothing else to do.\n"; exit(0); }
if (empty($o['email']) || empty($o['password'])) { fwrite(STDERR, "Provide --email and --password to create the first admin.\n"); exit(1); }
$id = user_create(['name' => $o['name'] ?? 'Admin', 'email' => $o['email'], 'password' => $o['password'], 'role' => 'admin']);
@file_put_contents(storage_path('installed.lock'), date('c'));
echo "Admin created (id $id).\n";
