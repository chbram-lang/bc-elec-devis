<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
$f = (string)($_GET['f'] ?? '');
$p = preg_match('/^[0-9a-f]{32}\.jpg$/', $f) ? dv_base() . '/essais/' . $f : '';
if ($p === '' || !is_file($p)) { http_response_code(404); exit('Introuvable.'); }
header('Content-Type: image/jpeg'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); header('Content-Length: ' . (string)filesize($p));
readfile($p);
