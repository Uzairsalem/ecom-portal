<?php
/**
 * EcomDash configuration. Copy to config.php and edit.
 * This is the ONLY file you need to edit for a deployment.
 *
 * Example values are for a fictional shop ("Northwind Goods" at dashboard.example.com).
 */
return [
    'app_name'   => 'ECOM PORTAL',
    // Full public URL of the dashboard, no trailing slash.
    'base_url'   => 'https://dashboard.example.com',
    // true = /orders style URLs (needs .htaccess rewrite). false = index.php?r=orders
    'pretty_urls'=> true,
    'timezone'   => 'Asia/Dubai',
    'currency'   => 'AED',

    'db' => [
        'driver'  => 'mysql',          // mysql (MySQL/MariaDB) or sqlite (local testing)
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'CHANGE_ME_DB_NAME',
        'user'    => 'CHANGE_ME_DB_USER',
        'pass'    => 'CHANGE_ME_DB_PASS',
        'charset' => 'utf8mb4',
        'sqlite_path' => __DIR__ . '/storage/ecomdash.sqlite',
    ],

    // Private storage (uploads, logs, lock file). Must be writable by PHP and NOT inside the web root.
    'storage_path' => __DIR__ . '/storage',

    'session_name'         => 'ecomdash_sid',
    'remember_days' => 365,          // users stay signed in (rolling) until they click Logout
    'idle_logout_minutes' => 0,      // 0 = never sign idle users out
    // Login rate limit: max failed attempts per IP+email within the window.
    'login_max_attempts'   => 5,
    'login_window_minutes' => 15,

    // Web installer (/install). It locks itself after the first admin is created.
    'installer_enabled' => true,

    'debug' => false,
];
