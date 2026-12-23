<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
try { $st = dv_db()->prepare('SELECT raison FROM profils WHERE artisan_id = ?'); $st->execute([dv_artisan_id()]); $nom = (string)($st->fetchColumn() ?: ''); }
catch (Throwable $t) { $nom = ''; }
header('Content-Type: image/svg+xml'); header('X-Content-Type-Options: nosniff');
echo dv_logo_svg((int)($_GET['n'] ?? 1), $nom);
