<?php
// Serves private media (store/business logos) from storage – no direct web access to storage.
$f = str_in('f');
$path = null;
if ($f === 'logo') $path = setting('logo_path');
elseif ($f === 'store') { $s = one('SELECT logo_path FROM stores WHERE id = ?', [int_in('id')]); $path = $s['logo_path'] ?? null; }
if (!$path) render_error(404, 'Not found.');
$abs = realpath(storage_path('uploads/' . $path));
$root = realpath(storage_path('uploads'));
if (!$abs || !$root || !str_starts_with($abs, $root) || !is_file($abs)) render_error(404, 'Not found.');
$ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
$types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];
header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Cache-Control: public, max-age=86400');
if ($ext === 'svg') header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
readfile($abs);
exit;
