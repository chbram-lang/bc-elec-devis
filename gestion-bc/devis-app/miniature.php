<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
// Miniature d'un produit déjà vérifié, servie depuis le dossier de données (hors du dossier public). Réservé à l'artisan connecté.
$h = (string)($_GET['h'] ?? '');
$f = dv_base() . '/img/' . $h . '.img';
if (!preg_match('/^[a-f0-9]{40}$/', $h) || !is_file($f)) { http_response_code(404); exit; }
$b = (string)file_get_contents($f); $i = @getimagesizefromstring($b);
if (!$i || !in_array($i[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) { http_response_code(404); exit; }
header('Content-Type: ' . $i['mime']); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=86400'); header('Content-Length: ' . strlen($b));
echo $b;
