<?php
declare(strict_types=1);
// Amorce du module devis : réutilise la connexion de l'espace de gestion (mot de passe + double authentification).
require_once __DIR__ . '/../auth.php';
require_admin();
require_once __DIR__ . '/_dv_lib.php';
require_once __DIR__ . '/_dv_calc.php';
require_once __DIR__ . '/_dv_ia.php';
require_once __DIR__ . '/_dv_prod.php';
require_once __DIR__ . '/_dv_wiz.php';
require_once __DIR__ . '/_dv_url.php';
require_once __DIR__ . '/_dv_cache.php';
require_once __DIR__ . '/_dv_offres.php';
dv_url_activer((string)($_SERVER['REQUEST_URI'] ?? ''));

// POINT D'ADAPTATION : un seul artisan pour l'instant (toi). Les comptes multiples viendront avec le partage.
function dv_artisan_id(): int { return 1; }
function dv_base(): string {
    $b = getenv('DV_BASE');
    return ($b !== false && $b !== '') ? $b : __DIR__ . '/../../../bc-data/devis';   // hors du dossier public
}
function dv_ensure_dir(string $dir): bool { return is_dir($dir) || @mkdir($dir, 0700, true); }
function dv_db(): PDO {
    static $pdo = null;
    if ($pdo) { return $pdo; }
    if (!extension_loaded('pdo_sqlite')) { throw new RuntimeException('PDO SQLite indisponible sur cet hébergement : voir la page Santé.'); }
    $dir = dv_base();
    if (!dv_ensure_dir($dir)) { throw new RuntimeException('Dossier de données impossible à créer : voir la page Santé.'); }
    $pdo = new PDO('sqlite:' . $dir . '/devis.db', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec("CREATE TABLE IF NOT EXISTS profils (artisan_id INTEGER NOT NULL PRIMARY KEY, raison TEXT, siren_siret TEXT,
        taux_jour REAL, deplacement_mode TEXT, deplacement_tarif REAL, assurance_nom TEXT, assurance_expire TEXT, logo_choix INTEGER, updated_at TEXT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS documents (id INTEGER PRIMARY KEY AUTOINCREMENT, artisan_id INTEGER NOT NULL, type TEXT NOT NULL, label TEXT,
        stored_name TEXT NOT NULL, mime TEXT NOT NULL, size INTEGER NOT NULL, expire_le TEXT, created_at TEXT NOT NULL)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_documents_artisan ON documents (artisan_id)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS devis (id INTEGER PRIMARY KEY AUTOINCREMENT, artisan_id INTEGER NOT NULL, titre TEXT, client_nom TEXT,
        statut TEXT NOT NULL DEFAULT 'brouillon', data TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_devis_artisan ON devis (artisan_id)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS medias (id INTEGER PRIMARY KEY AUTOINCREMENT, devis_id INTEGER NOT NULL, artisan_id INTEGER NOT NULL, stored_name TEXT NOT NULL,
        mime TEXT NOT NULL, size INTEGER NOT NULL, legende TEXT, created_at TEXT NOT NULL)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_medias_devis ON medias (devis_id)");
    return $pdo;
}
// Profil de l'artisan connecté (valeurs par défaut sûres si non rempli).
function dv_profil(int $aid): array {
    $st = dv_db()->prepare('SELECT * FROM profils WHERE artisan_id = ?'); $st->execute([$aid]);
    $p = $st->fetch() ?: [];
    if (empty($p['taux_jour'])) { $p['taux_jour'] = 450; }
    return $p;
}
// Chaque requête est filtrée par artisan : un devis d'un autre compte reste invisible, même par adresse directe.
function dv_devis_load(int $id, int $aid): ?array {
    $st = dv_db()->prepare('SELECT * FROM devis WHERE id = ? AND artisan_id = ?'); $st->execute([$id, $aid]);
    $r = $st->fetch(); if (!$r) { return null; }
    $d = json_decode((string)$r['data'], true); $r['d'] = is_array($d) ? dv_reserves_nettoyer($d) : ['prestations' => [], 'reserves' => []];
    return $r;
}
function dv_devis_insert(int $aid, string $titre, string $client, array $d): int {
    $now = date('c');
    dv_db()->prepare('INSERT INTO devis (artisan_id, titre, client_nom, statut, data, created_at, updated_at) VALUES (?,?,?,?,?,?,?)')
        ->execute([$aid, $titre, $client, 'brouillon', json_encode($d, JSON_UNESCAPED_UNICODE), $now, $now]);
    return (int)dv_db()->lastInsertId();
}
function dv_devis_update(int $id, int $aid, string $titre, string $client, array $d): void {
    dv_db()->prepare('UPDATE devis SET titre = ?, client_nom = ?, data = ?, updated_at = ? WHERE id = ? AND artisan_id = ?')
        ->execute([$titre, $client, json_encode($d, JSON_UNESCAPED_UNICODE), date('c'), $id, $aid]);
}
function dv_devis_numero(array $r): string { return substr((string)$r['created_at'], 0, 4) . '-' . str_pad((string)$r['id'], 3, '0', STR_PAD_LEFT); }
function dv_flash(?string $m = null): ?string {
    if ($m !== null) { $_SESSION['dv_flash'] = $m; return null; }
    $f = $_SESSION['dv_flash'] ?? null; unset($_SESSION['dv_flash']); return is_string($f) ? $f : null;
}
function dv_head(string $title): void {
    adm_head($title); adm_nav('devisia');
    echo '<p class="bar"><a class="btn" href="/gestion-bc/devis-app/assistant.php">Nouveau devis</a><a class="btn g" href="/gestion-bc/devis-app/">Mes devis</a><a class="btn g" href="/gestion-bc/devis-app/profil.php">Profil</a><a class="btn g" href="/gestion-bc/devis-app/logos.php">Logo</a>'
       . '<a class="btn g" href="/gestion-bc/devis-app/documents.php">Documents</a><a class="btn g" href="/gestion-bc/devis-app/relier.php">Téléphone</a><a class="btn g" href="/gestion-bc/devis-app/cle-ia.php">Clé IA</a><a class="btn g" href="/gestion-bc/devis-app/test-ia.php">Test IA</a><a class="btn g" href="/gestion-bc/devis-app/test-devis.php">Test devis</a><a class="btn g" href="/gestion-bc/devis-app/sante.php">Santé</a></p>';
    $f = dv_flash();
    if ($f) { echo '<p class="ok">' . e($f) . '</p>'; }
}
function dv_fail(Throwable $t): void {
    adm_head('Devis IA'); adm_nav('devisia');
    echo '<div class="card"><p class="err">' . e($t->getMessage()) . '</p><p><a class="btn" href="/gestion-bc/devis-app/sante.php">Ouvrir la page Santé</a></p></div>';
    adm_foot(); exit;
}

// Médias d'un devis (photos/vidéos stockées hors du site public). $imagesSeules : pour l'aperçu imprimable.
function dv_medias_liste(int $devisId, int $aid, bool $imagesSeules = false): array {
    $st = dv_db()->prepare('SELECT id, mime, size, legende, created_at FROM medias WHERE devis_id = ? AND artisan_id = ? ORDER BY id'); $st->execute([$devisId, $aid]);
    $out = [];
    foreach ($st->fetchAll() as $m) { if (!$imagesSeules || str_starts_with((string)$m['mime'], 'image/')) { $out[] = $m; } }
    return $out;
}
