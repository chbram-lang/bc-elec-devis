<?php
declare(strict_types=1);
// Cache partagé des offres vérifiées. Il ne contient QUE des données publiques de produits (désignation, lien, prix TTC, date), jamais de donnée client.
// Une offre reste valable DV_CACHE_JOURS jours ; au-delà, elle est revérifiée par une nouvelle recherche.
const DV_CACHE_JOURS = 7;

function dv_cache_cle(string $designation): string {
    $s = mb_strtolower(trim($designation));
    $s = strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ç' => 'c']);
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s) ?? '';
    return trim(mb_substr($s, 0, 120));
}
function dv_cache_pdo(): ?PDO {
    static $pdo = null;
    if ($pdo) { return $pdo; }
    if (!extension_loaded('pdo_sqlite') || !dv_ensure_dir(dv_base())) { return null; }
    try {
        $pdo = new PDO('sqlite:' . dv_base() . '/cache-offres.sqlite');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE IF NOT EXISTS offres_cache (cle TEXT PRIMARY KEY, offres TEXT NOT NULL, maj INTEGER NOT NULL)');
    } catch (Throwable $e) { return null; }
    return $pdo;
}
function dv_cache_get(string $designation, ?int $now = null): ?array {
    $cle = dv_cache_cle($designation); $pdo = dv_cache_pdo();
    if ($cle === '' || !$pdo) { return null; }
    $st = $pdo->prepare('SELECT offres, maj FROM offres_cache WHERE cle = ?'); $st->execute([$cle]); $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r || ($now ?? time()) - (int)$r['maj'] > DV_CACHE_JOURS * 86400) { return null; }
    $o = json_decode((string)$r['offres'], true);
    return is_array($o) && $o ? $o : null;
}
function dv_cache_put(string $designation, array $offres): void {
    $cle = dv_cache_cle($designation); $pdo = dv_cache_pdo();
    if ($cle === '' || !$pdo || !$offres) { return; }
    $pdo->prepare('INSERT OR REPLACE INTO offres_cache (cle, offres, maj) VALUES (?, ?, ?)')->execute([$cle, json_encode($offres, JSON_UNESCAPED_UNICODE), time()]);
}
// Liens de recherche (aucun prix) vers les marchands, pour saisir un prix quand rien n'est vérifié automatiquement.
function dv_offres_liens(string $designation): array {
    $q = rawurlencode(mb_substr(trim($designation), 0, 100));
    $liens = ['Comparer les prix' => 'https://www.google.com/search?tbm=shop&q=' . $q];
    foreach (['Leroy Merlin' => 'leroymerlin.fr', 'Castorama' => 'castorama.fr', 'Rexel' => 'rexel.fr', 'Domomat' => 'domomat.com'] as $nom => $host) {
        $liens[$nom] = 'https://www.google.com/search?q=' . rawurlencode('site:' . $host . ' ') . $q;
    }
    return $liens;
}
