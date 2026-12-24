<?php
declare(strict_types=1);
// Liaison avec l'appli Android : code à usage unique, jeton par téléphone, liste de matériel par l'IA.
// La clé DeepSeek reste sur le serveur. Seules les empreintes des codes et des jetons sont gardées (bc-data/devis/appli.json).
const DV_APPLI_CODE_MIN = 10;      // durée de vie du code, en minutes
const DV_APPLI_ESSAIS = 5;         // codes faux avant annulation
const DV_APPLI_PAR_JOUR = 100;     // demandes à l'IA par jour, tous téléphones confondus

function dv_appli_base(): string { $b = getenv('DV_BASE'); return ($b !== false && $b !== '') ? $b : __DIR__ . '/../../../bc-data/devis'; }
// Lit et modifie l'état sous verrou. $f reçoit l'état par référence ; sa valeur de retour est rendue.
function dv_appli_etat(callable $f) {
    $dir = dv_appli_base(); if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    $h = @fopen($dir . '/appli.json', 'c+'); if (!$h) { throw new RuntimeException('Dossier de données inaccessible.'); }
    @chmod($dir . '/appli.json', 0600); flock($h, LOCK_EX);
    $e = json_decode((string)stream_get_contents($h), true); $e = is_array($e) ? $e : []; $e += ['tel' => [], 'code' => null, 'jour' => null];
    $avant = $e; $r = $f($e);
    if ($e !== $avant) { rewind($h); ftruncate($h, 0); fwrite($h, (string)json_encode($e)); fflush($h); }
    flock($h, LOCK_UN); fclose($h);
    return $r;
}
function dv_appli_code(): string {
    $c = str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    dv_appli_etat(static function (array &$e) use ($c) { $e['code'] = ['h' => hash('sha256', $c), 'fin' => time() + DV_APPLI_CODE_MIN * 60, 'essais' => 0]; });
    return $c;
}
// Échange le code contre un jeton. null : code faux, expiré ou déjà utilisé.
function dv_appli_relier(string $code): ?string {
    $code = (string)preg_replace('/\D/', '', $code);
    return dv_appli_etat(static function (array &$e) use ($code): ?string {
        $c = $e['code']; if (!$c) { return null; }
        if ($c['fin'] < time()) { $e['code'] = null; return null; }
        if (!hash_equals($c['h'], hash('sha256', $code))) { if (++$e['code']['essais'] >= DV_APPLI_ESSAIS) { $e['code'] = null; } return null; }
        $j = bin2hex(random_bytes(32)); $e['code'] = null;
        $e['tel'][] = ['id' => bin2hex(random_bytes(6)), 'h' => hash('sha256', $j), 'le' => date('Y-m-d H:i')];
        return $j;
    });
}
function dv_appli_connu(string $jeton): bool {
    if (!preg_match('/^[0-9a-f]{64}$/', $jeton)) { return false; }
    $h = hash('sha256', $jeton);
    return dv_appli_etat(static function (array &$e) use ($h): bool { foreach ($e['tel'] as $t) { if (hash_equals($t['h'], $h)) { return true; } } return false; });
}
function dv_appli_quota(): bool {
    return dv_appli_etat(static function (array &$e): bool {
        $j = date('Y-m-d'); if (($e['jour']['d'] ?? '') !== $j) { $e['jour'] = ['d' => $j, 'n' => 0]; }
        if ($e['jour']['n'] >= DV_APPLI_PAR_JOUR) { return false; }
        $e['jour']['n']++; return true;
    });
}

function dv_appli_consigne(string $metier, string $presta, string $precisions): string {
    return "Tu aides un artisan du bâtiment en France à préparer ses achats pour un chantier.\n"
      . 'Métier : ' . ($metier !== '' ? $metier : 'à déduire de la prestation') . ".\nPrestation : « $presta ».\n" . ($precisions !== '' ? "Précisions données par l'artisan : $precisions\n" : '')
      . "Réponds UNIQUEMENT par un objet JSON : {\"materiel\": [{\"designation\": texte, \"qte\": nombre, \"unite\": texte}], \"fournitures\": [{\"designation\": texte, \"qte\": nombre, \"unite\": texte}], \"hypotheses\": [texte]}.\n"
      . "Règles. 1) materiel : ce qui reste posé chez le client. fournitures : petits consommables (vis, colle, joints, protections). Jamais le même article dans les deux listes. "
      . "2) Aucun prix, aucune estimation de coût, aucun lien, aucun nom de magasin, aucune marque, aucune référence commerciale. "
      . "3) Seulement ce qui est nécessaire à cette prestation et à ce métier. N'ajoute pas les travaux d'un autre métier. Ne liste pas l'outillage de l'artisan. "
      . "4) Désignations précises et courtes : type, dimension, section ou calibre si la prestation permet de le savoir. "
      . "5) Quantités réalistes avec environ 10 % de marge pour ce qui se coupe, nombres entiers pour les pièces. Unités courtes : pièce, m, m², kg, L, sac, lot. "
      . "6) hypotheses : 4 au maximum, courtes, pour chaque dimension ou quantité que tu as supposée et que l'artisan doit vérifier. "
      . '7) 25 articles au maximum. Français correct.';
}
// Garde uniquement désignation, quantité et unité. Un lien ou un prix glissé dans le texte est retiré.
function dv_appli_net(string $s, int $max): string {
    $s = (string)preg_replace('#\(?\b(?:https?://|www\.)\S+#iu', '', $s);
    $s = (string)preg_replace('/[(:,\-–]?\s*(?:environ\s*)?\d[\d\s.,]*(?:€|euros?\b|EUR\b)(?:\s*(?:HT|TTC))?(?:\s*(?:\/|par|le|la|l’|l\')\s*\p{L}+)?\)?/iu', '', $s);
    return mb_substr(trim((string)preg_replace('/\s+/u', ' ', $s), " \t\n:,;-–"), 0, $max);
}
function dv_appli_liste(array $d): array {
    $out = ['materiel' => [], 'hypotheses' => []]; $vus = [];
    foreach (['materiel' => false, 'fournitures' => true] as $k => $petit) {
        foreach ((is_array($d[$k] ?? null) ? $d[$k] : []) as $x) {
            if (!is_array($x) || !is_scalar($x['designation'] ?? null)) { continue; }
            $des = dv_appli_net((string)$x['designation'], 120); $cle = mb_strtolower($des);
            if ($des === '' || isset($vus[$cle]) || count($out['materiel']) >= 40) { continue; }
            $vus[$cle] = true; $q = is_numeric($x['qte'] ?? null) ? (float)$x['qte'] : 1.0;
            $out['materiel'][] = ['designation' => $des, 'qte' => $q > 0 && $q < 100000 ? round($q, 2) : 1, 'unite' => dv_appli_net(is_scalar($x['unite'] ?? null) ? (string)$x['unite'] : '', 12), 'petit' => $petit];
        }
    }
    foreach ((is_array($d['hypotheses'] ?? null) ? $d['hypotheses'] : []) as $x) { if (is_string($x) && count($out['hypotheses']) < 4) { $x = dv_appli_net($x, 200); if ($x !== '') { $out['hypotheses'][] = $x; } } }
    return $out;
}
