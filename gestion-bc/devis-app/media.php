<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
$aid = dv_artisan_id(); $id = (int)($_GET['id'] ?? 0);
try { $st = dv_db()->prepare('SELECT stored_name, mime, devis_id FROM medias WHERE id = ? AND artisan_id = ?'); $st->execute([$id, $aid]); $m = $st->fetch(); }
catch (Throwable $t) { $m = false; }
$path = $m ? dv_base() . '/medias-' . $aid . '/' . $m['stored_name'] : '';
if (!$m || !is_file($path)) { http_response_code(404); exit('Introuvable.'); }
header('Content-Type: ' . $m['mime']); header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: sandbox; default-src 'none'; media-src 'self'; img-src 'self'"); header('Cache-Control: private, no-store');
header('Content-Length: ' . (string)filesize($path));
readfile($path);
