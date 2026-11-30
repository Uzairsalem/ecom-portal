<?php
declare(strict_types=1);
/**
 * Site identity (v1.2.1): per-install label badge + accent colour, stored in the DB `settings` table
 * (keys site_label, site_accent) so every install can look different and it survives deploys.
 */
function accent_presets(): array
{
    // css = theme colours (also defined in app.css as [data-accent=…]); icon = gradient light/dark + inner bars for the logo mark
    return [
        'lime'   => ['label' => 'Lime (default)',  'swatch' => '#c5f04a', 'dark' => '#c5f04a', 'light' => '#c5f04a', 'icon' => ['#d9f99d', '#a3e635', '#3f6212']],
        'teal'   => ['label' => 'Teal',              'swatch' => '#14b8a6', 'dark' => '#14b8a6', 'light' => '#0f766e', 'icon' => ['#2dd4bf', '#0d9488', '#0d9488']],
        'indigo' => ['label' => 'Indigo / Purple', 'swatch' => '#7c3aed', 'dark' => '#7c3aed', 'light' => '#6d28d9', 'icon' => ['#a78bfa', '#6d28d9', '#6d28d9']],
        'amber'  => ['label' => 'Amber',           'swatch' => '#f59e0b', 'dark' => '#f59e0b', 'light' => '#b45309', 'icon' => ['#fbbf24', '#d97706', '#b45309']],
        'rose'   => ['label' => 'Rose',            'swatch' => '#f43f5e', 'dark' => '#fb7185', 'light' => '#be123c', 'icon' => ['#fb7185', '#e11d48', '#be123c']],
    ];
}
function site_accent(): string
{
    $a = strtolower(trim((string)setting('site_accent', 'lime'))); // redesign: lime is the default when nothing is saved
    return isset(accent_presets()[$a]) ? $a : 'lime';
}
/** Full badge text, e.g. "PARTNER PORTAL". Empty = no badge. */
function site_label(): string { return trim((string)setting('site_label', '')); }
/** Short form for tight spots (tab title, mobile header): first word, e.g. "PARTNER". */
function site_label_short(): string
{
    $l = site_label();
    if ($l === '') return '';
    $w = preg_split('/\s+/u', $l)[0] ?? $l;
    return mb_substr($w, 0, 14);
}
function site_identity_save(string $label, string $accent): void
{
    $label = mb_substr(trim(preg_replace('/\s+/u', ' ', $label) ?? ''), 0, 30);
    set_setting('site_label', $label);
    set_setting('site_accent', isset(accent_presets()[$accent]) ? $accent : 'lime');
}
/** Attributes for <html>: accent + has-label flag (used by CSS). */
function site_html_attrs(): string
{
    return ' data-accent="' . e(site_accent()) . '"' . (site_label() !== '' ? ' data-site-label="1"' : '');
}
/** Logo mark tinted to the accent (static SVG per preset). */
function site_icon_url(): string
{
    $a = site_accent();
    return asset($a === 'teal' ? 'img/icon.svg' : 'img/icon-' . $a . '.svg');
}
/** Pill next to the app name (sidebar / login). */
function site_pill(string $extra = ''): string
{
    $l = site_label();
    if ($l === '') return '';
    return '<span class="site-pill ' . e($extra) . '" data-site-pill title="You are in: ' . e($l) . '"><span class="lbl-full">' . e($l) . '</span><span class="lbl-short">' . e(site_label_short()) . '</span></span>';
}
/** Thin full-width strip at the very top of every page. */
function site_strip(): string
{
    $l = site_label();
    if ($l === '') return '';
    return '<div class="site-strip" data-site-strip role="note" aria-label="' . e($l) . '"><span>' . e($l) . '</span></div>';
}
/** "Adding to: PARTNER PORTAL" hint on create forms. */
function site_adding_to(): string
{
    return ''; // redesign: the site label is no longer shown anywhere (setting kept for later use)
    $l = site_label();
    if ($l === '') return '';
    return '<p class="site-adding" data-site-adding>Adding to: <span class="site-pill">' . e($l) . '</span></p>';
}
/** Browser tab title with the label prefix, e.g. "[PARTNER] Orders · ECOM PORTAL". */
function site_title(string $title): string
{
    $t = $title !== '' ? $title . ' · ' . app_name() : app_name();
    $s = site_label_short();
    return $s !== '' ? '[' . $s . '] ' . $t : $t;
}
