<?php
declare(strict_types=1);
require __DIR__ . '/../../bc-data/lib.php';
require __DIR__ . '/../../bc-data/dossiers.php';
require __DIR__ . '/_ui.php';
secure_session('bc_adm');
function is_admin(): bool {
    if (empty($_SESSION['adm'])) { return false; }
    $now = time();
    if ($now - (int)($_SESSION['last'] ?? 0) > 7200 || $now - (int)($_SESSION['start'] ?? 0) > 43200) { $_SESSION = []; return false; }
    $_SESSION['last'] = $now;
    return true;
}
function require_admin(): void {
    if (!is_admin()) { header('Location: /gestion-bc/', true, 303); exit; }
}
