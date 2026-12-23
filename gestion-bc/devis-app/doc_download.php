<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
$aid = dv_artisan_id(); $id = (int)($_GET['id'] ?? 0);
try { $st = dv_db()->prepare('SELECT stored_name, mime FROM documents WHERE id = ? AND artisan_id = ?'); $st->execute([$id, $aid]); $d = $st->fetch(); }
catch (Throwable $t) { $d = false; }
$path = $d ? dv_base() . '/docs-' . $aid . '/' . $d['stored_name'] : '';
if (!$d || !is_file($path)) { http_response_code(404); exit('Introuvable.'); }
header('Content-Type: ' . $d['mime']); header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: sandbox; default-src 'none'"); header('Cache-Control: private, no-store');
header('Content-Length: ' . (string)filesize($path));
header('Content-Disposition: inline; filename="document-' . $id . '"');
readfile($path);
