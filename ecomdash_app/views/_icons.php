<?php
function icon(string $n): string
{
    $p = [
        'chevron' => '<path d="M6 9l6 6 6-6"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
        'trash' => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13M9 7V4h6v3"/>',
        'alert' => '<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/>',
        'home' => '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'orders' => '<path d="M6 3h12l2 4v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7z"/><path d="M4 7h16M9 11h6"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'box' => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8M12 13v8"/>',
        'truck' => '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'wallet' => '<path d="M3 7a2 2 0 0 1 2-2h13v4"/><path d="M3 7v11a2 2 0 0 0 2 2h15V9H5a2 2 0 0 1-2-2z"/><circle cx="16" cy="14.5" r="1.2"/>',
        'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6 6 0 0 1 3.5 6"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'ban' => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon' => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'sidebar' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'download' => '<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>',
        'upload' => '<path d="M12 21V9M7 14l5-5 5 5M5 3h14"/>',
        'print' => '<path d="M6 9V3h12v6M6 18H4v-7h16v7h-2"/><rect x="6" y="14" width="12" height="7"/>',
        'filter' => '<path d="M3 5h18l-7 8v6l-4 2v-8z"/>',
        'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
        'edit' => '<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'store' => '<path d="M3 9l1.5-5h15L21 9M3 9v11h18V9M3 9h18M9 20v-6h6v6"/>',
        'x' => '<path d="M18 6L6 18M6 6l12 12"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
}
function theme(): string { return ($_COOKIE['theme'] ?? 'light') === 'dark' ? 'dark' : 'light'; } // light is the default; a saved 'dark' cookie is kept
function logo_img(string $class = '', bool $iconOnly = false): string
{
    $custom = setting('logo_path');
    if ($custom && !$iconOnly) return '<img class="brand-logo-custom ' . e($class) . '" src="' . e(url('media', ['f' => 'logo', 'v' => substr(md5($custom), 0, 6)])) . '" alt="' . e(business_name()) . '">';
    return '<img class="' . e($class) . '" src="' . e(site_icon_url()) . '" alt="" width="34" height="34">';
}
function wordmark(): string
{
    $n = app_name();
    if (strtoupper($n) === 'ECOM PORTAL') return '<span class="wordmark">ECOM<b>PORTAL</b></span>';
    return '<span class="wordmark">' . e($n) . '</span>';
}
function head_tags(string $title): string
{
    $t = e($title !== '' ? $title . ' · ' . app_name() : app_name()); // redesign: no site-label prefix in the tab title
    $acc = site_accent(); $preset = accent_presets()[$acc];
    // mobile browser bar: neutral for the default install, accent-coloured when this install has its own identity
    $th = !in_array($acc, ['teal', 'lime'], true) ? $preset[theme()] : (theme() === 'light' ? '#efefed' : '#0a0a0c'); // browser bar = page colour for the default schemes
    $sfx = $acc === 'teal' ? '' : '-' . $acc;
    $svgIcon = $acc === 'teal' ? base_url() . '/favicon.svg' : asset('img/icon' . $sfx . '.svg');
    return '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>' . $t . '</title>'
        . '<meta name="theme-color" content="' . e($th) . '"><meta name="robots" content="noindex, nofollow">'
        . '<link rel="icon" href="' . e($svgIcon) . '" type="image/svg+xml">'
        . '<link rel="icon" href="' . e(asset('img/favicon-32' . $sfx . '.png')) . '" sizes="32x32" type="image/png">'
        . '<link rel="apple-touch-icon" href="' . e(asset('img/apple-touch-icon' . $sfx . '.png')) . '">'
        . '<link rel="manifest" href="' . e(base_url() . '/manifest.webmanifest') . '">'
        . '<link rel="stylesheet" href="' . e(asset('app.css')) . '">'
        . '<script src="' . e(asset('app.js')) . '" defer></script>';
}
