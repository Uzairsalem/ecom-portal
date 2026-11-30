<?php
require_login();
$x = one('SELECT * FROM expenses WHERE id = ?', [int_in('id')]);
if (!$x || !$x['attachment_path']) render_error(404, 'File not found.');
if (!can('expenses.view') && (int)$x['user_id'] !== (int)current_user()['id']) render_error(403, 'No access.');
$root = realpath(storage_path('uploads'));
$abs = realpath(storage_path('uploads/' . $x['attachment_path']));
if (!$abs || !$root || !str_starts_with($abs, $root) || !is_file($abs)) render_error(404, 'File missing.');
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($abs);
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$x['attachment_name']) . '"');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
header('Cache-Control: private, max-age=300');
readfile($abs);
exit;
