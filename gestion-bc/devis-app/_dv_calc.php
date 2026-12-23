<?php
declare(strict_types=1);
// Calculs du devis. Fonctions pures, sans base ni session : le prix n'est JAMAIS calculé par l'IA, toujours ici.
const DV_HEURES_JOUR = 7.0;

function dv_num(?string $s): ?float {
    $s = str_replace([' ', ' ', ','], ['', '', '.'], trim((string)$s));
    if ($s === '' || !is_numeric($s)) { return null; }
    $v = (float)$s;
    return ($v >= 0 && $v < 1000000) ? $v : null;
}
// Pas d'arrondi au quart de jour : le coût suit exactement les heures (heures / 7 × taux journalier).
function dv_jours_depuis_heures(float $h): float { return $h > 0 ? $h / DV_HEURES_JOUR : 0.0; }
function dv_fmt_eur(float $v): string { return number_format($v, 2, ',', ' ') . ' €'; }
function dv_fmt_n(float $v): string { $s = rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ','); return $s === '' ? '0' : $s; }

// Section minimale d'un câble neuf (230 V monophasé, cuivre, chute 3 %). À valider par l'artisan.
function dv_section(float $p, float $l): string {
    $i = $p / 230; $s = 2 * 0.0225 * $l * $i / (0.03 * 230);
    foreach ([1.5, 2.5, 4, 6, 10, 16, 25, 35, 50] as $c) { if ($s <= $c) { return str_replace('.', ',', (string)$c) . ' mm²'; } }
    return 'plus de 50 mm² : à étudier';
}

// Matériel à acheter pour une prestation (achat TTC : l'artisan ne récupère pas la TVA). Fourni par le client = 0.
function dv_materiel_ttc(array $p): float {
    $t = 0.0;
    foreach ((is_array($p['materiel'] ?? null) ? $p['materiel'] : []) as $l) {
        if (!is_array($l) || !empty($l['client'])) { continue; }
        $t += max(0.0, (float)($l['qte'] ?? 0)) * max(0.0, (float)($l['pu'] ?? 0));
    }
    return $t + max(0.0, (float)($p['forfait'] ?? 0));
}
function dv_lignes_sans_prix(array $p): int {
    $n = 0;
    foreach ((is_array($p['materiel'] ?? null) ? $p['materiel'] : []) as $l) {
        if (is_array($l) && empty($l['client']) && !isset($l['pu'])) { $n++; }
    }
    return $n;
}
// Prix d'une prestation : ROUND(matériel × (1 + marge) + jours × taux, 2). Une prestation offerte vaut 0.
function dv_calc_presta(array $p, float $taux, float $marge_pct = 0.0): array {
    $jours = max(0.0, (float)($p['jours'] ?? 0));
    $mat = dv_materiel_ttc($p);
    $mo = $jours * $taux;
    $offert = !empty($p['offert']);
    $prix = $offert ? 0.0 : round($mat * (1 + max(0.0, $marge_pct) / 100) + $mo, 2);
    return ['jours' => $jours, 'materiel' => $mat, 'mo' => $mo, 'prix' => $prix, 'offert' => $offert, 'sans_prix' => dv_lignes_sans_prix($p)];
}
// Devis complet. $profil : taux_jour, deplacement_mode ('offert'|'facture'), deplacement_tarif.
function dv_calc_devis(array $d, array $profil): array {
    $taux = (float)($profil['taux_jour'] ?? 450) ?: 450.0;
    $marge = (float)($d['marge'] ?? 0);
    $pct = (float)($d['acompte_pct'] ?? 50); if ($pct < 0 || $pct > 100) { $pct = 50.0; }
    $lignes = []; $opts = []; $total = 0.0; $mat = 0.0; $jours = 0.0; $sp = 0;
    foreach ((is_array($d['prestations'] ?? null) ? $d['prestations'] : []) as $i => $p) {
        if (!is_array($p)) { continue; }
        $c = dv_calc_presta($p, $taux, $marge); $c['i'] = $i;
        if (!empty($p['option'])) { $c['statut'] = $c['prix'] > 0 ? 'Prix estimatif' : 'À chiffrer'; $opts[] = $c; continue; }
        $lignes[] = $c; $total += $c['prix']; $jours += $c['jours']; $sp += $c['sans_prix'];
        if (!$c['offert']) { $mat += $c['materiel'] * (1 + max(0.0, $marge) / 100); }
    }
    $dep_mode = (($profil['deplacement_mode'] ?? 'offert') === 'facture') ? 'facture' : 'offert';
    $dep_tarif = max(0.0, (float)($profil['deplacement_tarif'] ?? 0));
    $dep = ['mode' => $dep_mode, 'valeur' => round($dep_tarif * ceil($jours - 1e-9), 2), 'prix' => 0.0];
    if ($dep_mode === 'facture' && $dep['valeur'] > 0) { $dep['prix'] = $dep['valeur']; $total += $dep['prix']; }
    $total = round($total, 2);
    // L'acompte couvre au moins tout le matériel à acquérir : l'artisan n'avance pas d'argent.
    $acompte = $total > 0 ? min($total, max(round($total * $pct / 100, 2), round($mat, 2))) : 0.0;
    return ['lignes' => $lignes, 'options' => $opts, 'deplacement' => $dep, 'total' => $total, 'jours' => $jours, 'materiel' => round($mat, 2),
            'acompte' => round($acompte, 2), 'solde' => round($total - $acompte, 2), 'sans_prix' => $sp, 'acompte_releve' => $total > 0 && $acompte > round($total * $pct / 100, 2)];
}

// Transforme la réponse de l'IA pour une prestation en prestation de brouillon. Aucun prix n'en vient.
function dv_ia_to_presta(string $titre, ?array $d, bool $option = false): array {
    $p = ['titre' => $titre, 'jours' => 0.0, 'heures' => 0.0, 'forfait' => 0.0, 'offert' => false, 'option' => $option, 'materiel' => [], 'taches' => [], 'etapes' => [], 'hypotheses' => [], 'questions' => [], 'reserves_ia' => [], 'ia' => $d !== null, 'elec' => dv_est_elec(['titre' => $titre])];
    if (!$d) { return $p; }
    $h = 0.0;
    foreach ((is_array($d['etapes'] ?? null) ? $d['etapes'] : []) as $x) { if (is_array($x)) { $hx = max(0.0, (float)($x['heures'] ?? 0)); $h += $hx; $t = trim((string)($x['tache'] ?? '')); if ($t !== '') { $p['taches'][] = mb_substr($t, 0, 200); $p['etapes'][] = ['tache' => mb_substr($t, 0, 200), 'heures' => $hx]; } } }
    $p['heures'] = $h > 0 ? round($h, 2) : round(max(0.0, (float)($d['duree_jours'] ?? 0)) * DV_HEURES_JOUR, 2);
    $p['jours'] = dv_jours_depuis_heures($p['heures']);
    if (is_bool($d['electrique'] ?? null)) { $p['elec'] = $d['electrique']; }
    foreach (['materiel' => false, 'consommables' => true] as $k => $conso) {
        foreach ((is_array($d[$k] ?? null) ? $d[$k] : []) as $x) {
            if (!is_array($x)) { continue; }
            $des = trim((string)($x['designation'] ?? '')); if ($des === '') { continue; }
            $q = (float)($x['qte'] ?? 1); if ($q <= 0) { $q = 1.0; }
            $p['materiel'][] = ['designation' => mb_substr($des, 0, 200), 'qte' => $q, 'unite' => mb_substr(trim((string)($x['unite'] ?? '')), 0, 20), 'pu' => null, 'client' => false, 'conso' => $conso];
        }
    }
    foreach ((is_array($d['hypotheses'] ?? null) ? $d['hypotheses'] : []) as $x) { if (is_string($x) && trim($x) !== '') { $p['hypotheses'][] = mb_substr(trim($x), 0, 300); } }
    foreach ((is_array($d['cables'] ?? null) ? $d['cables'] : []) as $x) {
        if (!is_array($x)) { continue; }
        $L = (float)($x['longueur_m'] ?? 0); $P = (float)($x['puissance_w'] ?? 0);
        if ($L > 0 && $P > 0) { $p['hypotheses'][] = 'Câble « ' . mb_substr(trim((string)($x['usage'] ?? '')), 0, 80) . ' » : ' . dv_fmt_n($L) . ' m, ' . dv_fmt_n($P) . ' W, section minimale calculée ' . dv_section($P, $L) . ' (à valider).'; }
    }
    $p['questions'] = dv_questions_norm($d['questions'] ?? []);
    foreach ((is_array($d['reserves'] ?? null) ? $d['reserves'] : []) as $x) { if (is_string($x) && trim($x) !== '') { $p['reserves_ia'][] = mb_substr(trim($x), 0, 400); } }
    return $p;
}
// Réserves communes à tous les devis, quel que soit le métier.
const DV_RESERVES_GEN = [
    'Toutes prestations : prix du matériel susceptibles de varier jusqu’à la commande, stocks non garantis. Validité du devis : 30 jours.',
];
// Réserves propres à l'électricité : ajoutées seulement si une prestation touche à l'installation électrique.
const DV_RESERVES_ELEC = [
    'Installation électrique : tableaux électriques exclus ; aucune attestation de conformité délivrée.',
    'Installation électrique : aucune intervention sur le tableau électrique sans validation explicite du client.',
];
// Vrai si la prestation relève de l'électricité. L'IA le dit ($p['elec']) ; sinon on le devine d'après le titre et le matériel.
function dv_est_elec(array $p): bool {
    if (is_bool($p['elec'] ?? null)) { return $p['elec']; }
    $t = (string)($p['titre'] ?? '');
    foreach ((is_array($p['materiel'] ?? null) ? $p['materiel'] : []) as $m) { if (is_array($m)) { $t .= ' ' . (string)($m['designation'] ?? ''); } }
    return (bool)preg_match('/[ée]lectri|prise|interrupteur|disjoncteur|diff[ée]rentiel|tableau|c[âa]ble|luminaire|[ée]clairage|spot|plafonnier|applique|ampoule|\bled\b|borne|irve|recharge|domotique|volet roulant|vmc|chauffe-eau|radiateur|compteur|linky|terre|photovolta|onduleur|alarme|interphone|visiophone|sonnette|rj45|r[ée]seau|wifi|g[ée]n[ée]rateur|consuel|fusible|gaine|moteur|portail|ventilat/iu', $t);
}
function dv_reserve_est_elec(string $txt): bool { return (bool)preg_match('/^(Toutes prestations|Installation électrique) : .*(tableau|attestation de conformité)/u', $txt); }
function dv_devis_a_elec(array $d): bool {
    foreach ((is_array($d['prestations'] ?? null) ? $d['prestations'] : []) as $p) { if (is_array($p) && dv_est_elec($p)) { return true; } }
    return false;
}
// Retire les réserves « électricité » d'un devis qui n'en contient pas.
function dv_reserves_nettoyer(array $d): array {
    if (empty($d['prestations']) || dv_devis_a_elec($d)) { return $d; }
    $d['reserves'] = array_values(array_filter(is_array($d['reserves'] ?? null) ? $d['reserves'] : [], static fn($r) => !is_array($r) || !dv_reserve_est_elec((string)($r['txt'] ?? ''))));
    return $d;
}
// Questions au client : liste de ['q' => texte, 'choix' => [réponses proposées], 'rep' => réponse, 'autre' => bool]. Accepte l'ancien format (simple texte).
function dv_questions_norm($raw): array {
    $out = [];
    foreach ((is_array($raw) ? $raw : []) as $x) {
        $choix = []; $rep = ''; $autre = false;
        if (is_string($x)) { $q = $x; }
        elseif (is_array($x)) {
            $q = (string)($x['q'] ?? $x['question'] ?? ''); $c = $x['choix'] ?? []; $rep = mb_substr(trim((string)($x['rep'] ?? '')), 0, 300); $autre = !empty($x['autre']);
            foreach ((is_array($c) ? $c : []) as $y) { $y = mb_substr(trim((string)(is_scalar($y) ? $y : '')), 0, 80); if ($y !== '' && !in_array($y, $choix, true) && mb_strtolower($y) !== 'autre') { $choix[] = $y; } }
        } else { continue; }
        $q = mb_substr(trim($q), 0, 300); if ($q === '') { continue; }
        $out[] = ['q' => $q, 'choix' => array_slice($choix, 0, 5), 'rep' => $rep, 'autre' => $autre];
        if (count($out) >= 4) { break; }
    }
    return $out;
}
// Brouillon complet à partir des résultats IA : [['titre'=>, 'option'=>bool, 'data'=>?array], ...]
function dv_brouillon(array $items): array {
    $prest = []; $res = []; $n = 0;
    foreach (DV_RESERVES_GEN as $r) { $res[] = ['txt' => $r, 'on' => true]; }
    foreach ($items as $it) {
        $opt = !empty($it['option']);
        $p = dv_ia_to_presta((string)$it['titre'], $it['data'] ?? null, $opt);
        if (!$opt) { $n++; }
        $pref = $opt ? 'Option « ' . mb_substr($p['titre'], 0, 40) . ' » : ' : 'Prestation ' . $n . ' : ';
        foreach ($p['reserves_ia'] as $r) { $res[] = ['txt' => $pref . $r, 'on' => true]; }
        unset($p['reserves_ia']);
        $prest[] = $p;
    }
    $d = ['marge' => 0, 'acompte_pct' => 50, 'version' => 1, 'prestations' => $prest, 'reserves' => $res];
    if (dv_devis_a_elec($d)) { array_splice($d['reserves'], count(DV_RESERVES_GEN), 0, array_map(static fn($r) => ['txt' => $r, 'on' => true], DV_RESERVES_ELEC)); }
    return $d;
}

// Formulaire de l'éditeur -> données du devis. Les champs que le formulaire ne porte pas (questions, hypothèses, tâches) viennent de l'ancienne version.
function dv_form_to_data(array $post, array $old): array {
    $marge = dv_num((string)($post['marge'] ?? '0')) ?? 0.0; $marge = min(200.0, $marge);
    $pct = dv_num((string)($post['acompte_pct'] ?? '50')) ?? 50.0; if ($pct > 100) { $pct = 50.0; }
    $d = ['marge' => $marge, 'acompte_pct' => $pct, 'version' => (int)($old['version'] ?? 1), 'ctx' => (string)($old['ctx'] ?? ''), 'produits' => is_array($old['produits'] ?? null) ? $old['produits'] : [], 'prestations' => [], 'reserves' => []];
    foreach ((is_array($post['p'] ?? null) ? $post['p'] : []) as $f) {
        if (!is_array($f) || !empty($f['suppr'])) { continue; }
        $titre = mb_substr(trim((string)($f['titre'] ?? '')), 0, 200); if ($titre === '') { continue; }
        $o = $old['prestations'][(int)($f['src'] ?? -1)] ?? [];
        $h = array_key_exists('heures', $f) ? (dv_num((string)$f['heures']) ?? 0.0) : (dv_num((string)($f['jours'] ?? '0')) ?? 0.0) * DV_HEURES_JOUR;
        $h = min(1400.0, round($h, 2));
        $qs = dv_questions_norm($o['questions'] ?? []);
        foreach ($qs as $qk => $qq) {
            $sel = (string)($f['qr'][$qk] ?? ''); $au = mb_substr(trim((string)($f['qa'][$qk] ?? '')), 0, 300);
            if ($sel !== '' && $sel !== '__autre__' && in_array($sel, $qq['choix'], true)) { $qs[$qk]['rep'] = $sel; $qs[$qk]['autre'] = false; }
            elseif ($au !== '') { $qs[$qk]['rep'] = $au; $qs[$qk]['autre'] = true; }
            else { $qs[$qk]['rep'] = ''; $qs[$qk]['autre'] = false; }
        }
        $p = ['titre' => $titre, 'heures' => $h, 'jours' => dv_jours_depuis_heures($h), 'forfait' => dv_num((string)($f['forfait'] ?? '0')) ?? 0.0,
              'offert' => !empty($f['offert']), 'option' => !empty($f['option']), 'materiel' => [], 'taches' => $o['taches'] ?? [], 'etapes' => $o['etapes'] ?? [], 'hypotheses' => $o['hypotheses'] ?? [], 'questions' => $qs, 'ia' => $o['ia'] ?? false];
        if (is_bool($o['elec'] ?? null)) { $p['elec'] = $o['elec']; }
        if ($p['offert']) { $p['valeur_offerte'] = dv_num((string)($f['valeur_offerte'] ?? '0')) ?? 0.0; }
        foreach ((is_array($f['m'] ?? null) ? $f['m'] : []) as $mj => $m) {
            if (!is_array($m) || !empty($m['suppr'])) { continue; }
            $des = mb_substr(trim((string)($m['designation'] ?? '')), 0, 200); if ($des === '') { continue; }
            $q = dv_num((string)($m['qte'] ?? '1')) ?? 1.0; if ($q <= 0) { $q = 1.0; }
            $pu = trim((string)($m['pu'] ?? '')) === '' ? null : dv_num((string)$m['pu']);
            // Adresse produit : celle du formulaire (mode expert) ou, si le formulaire ne la porte pas (mode simple), celle de la ligne d'origine.
            $url = array_key_exists('url', $m) ? trim((string)$m['url']) : trim((string)($o['materiel'][$mj]['url'] ?? ''));
            if ($url !== '' && (mb_strlen($url) > 500 || !preg_match('#^https?://#i', $url))) { $url = ''; }
            $p['materiel'][] = ['designation' => $des, 'qte' => $q, 'unite' => mb_substr(trim((string)($m['unite'] ?? '')), 0, 20), 'pu' => $pu, 'client' => !empty($m['client']), 'conso' => !empty($m['conso']), 'url' => $url];
        }
        $d['prestations'][] = $p;
    }
    foreach ((is_array($post['r'] ?? null) ? $post['r'] : []) as $k => $txt) {
        $txt = mb_substr(trim((string)$txt), 0, 600);
        if ($txt !== '') { $d['reserves'][] = ['txt' => $txt, 'on' => !empty($post['ron'][$k])]; }
    }
    foreach (preg_split('/\R/u', (string)($post['new_reserves'] ?? '')) ?: [] as $l) {
        $l = mb_substr(trim($l), 0, 600); if ($l !== '') { $d['reserves'][] = ['txt' => $l, 'on' => true]; }
    }
    return $d;
}
