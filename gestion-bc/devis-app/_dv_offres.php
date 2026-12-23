<?php
declare(strict_types=1);
// Propositions d'achat : pour chaque ligne de matériel, 3 offres vérifiées (1 en livraison, 2 en retrait magasin ou fournisseur).
// Le serveur cherche les pages produit chez des enseignes connues, lit chaque page (prix TTC et stock) et n'en retient que les pages vérifiées.
// Jamais de prix inventé : une offre sans prix TTC ou sans stock confirmé par la page est écartée.
const DV_ENSEIGNES_RETRAIT = ['Leroy Merlin' => 'leroymerlin.fr', 'Castorama' => 'castorama.fr', 'Brico Dépôt' => 'bricodepot.fr', 'Rexel' => 'rexel.fr'];
const DV_ENSEIGNES_LIVRAISON = ['Domomat' => 'domomat.com', '123elec' => '123elec.com', 'ManoMano' => 'manomano.fr', 'Amazon' => 'amazon.fr'];

// Adresses de pages produit trouvées pour « site:$host $designation » (moteur de recherche web, lu côté serveur).
function dv_offres_recherche(string $designation, string $host, int $max = 2): array {
    $local = getenv('DV_ALLOW_LOCAL') !== false && getenv('DV_ALLOW_LOCAL') !== '';
    $base = getenv('DV_SEARCH_URL');
    $moteurs = ($base !== false && $base !== '') ? [$base] : ['https://html.duckduckgo.com/html/?q=%s', 'https://www.bing.com/search?setlang=fr&q=%s'];
    $q = rawurlencode('site:' . $host . ' ' . mb_substr($designation, 0, 120));
    $ua = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';
    foreach ($moteurs as $m) {
        $g = dv_http_get(sprintf($m, $q), 800000, 2, $ua, 6);
        if (!$g['ok']) { $GLOBALS['dv_moteur_ko'] = ($GLOBALS['dv_moteur_ko'] ?? 0) + 1; continue; }
        $GLOBALS['dv_moteur_ko'] = 0;
        $b = (string)$g['body']; $urls = [];
        if (preg_match_all('#uddg=([^"&\']+)#', $b, $mm)) { foreach ($mm[1] as $x) { $urls[] = urldecode($x); } }
        if (preg_match_all('#<h2[^>]*>\s*<a[^>]+href="(https?://[^"]+)"#i', $b, $mm)) { foreach ($mm[1] as $x) { $urls[] = html_entity_decode($x); } }
        $out = [];
        foreach ($urls as $u) {
            $h = strtolower((string)parse_url($u, PHP_URL_HOST));
            if (!$local && !($h === $host || str_ends_with($h, '.' . $host))) { continue; }
            if (preg_match('#/(search|recherche|catalogue)\b|[?&](q|query|search)=#i', $u) || in_array($u, $out, true)) { continue; }
            $out[] = $u; if (count($out) >= $max) { break; }
        }
        if ($out) { return $out; }
    }
    return [];
}
// Choisit 1 livraison + 2 retraits (les moins chers parmi les offres vérifiées) ; complète avec ce qui reste si une catégorie manque.
function dv_offres_choisir(array $verifiees): array {
    $tri = static function (array $a): array { usort($a, static fn($x, $y) => $x['prix'] <=> $y['prix']); return $a; };
    $L = $tri(array_values(array_filter($verifiees, static fn($o) => $o['type'] === 'livraison')));
    $R = $tri(array_values(array_filter($verifiees, static fn($o) => $o['type'] === 'retrait')));
    $sel = array_merge(array_slice($L, 0, 1), array_slice($R, 0, 2));
    $reste = $tri(array_merge(array_slice($L, 1), array_slice($R, 2)));
    while (count($sel) < 3 && $reste) { $sel[] = array_shift($reste); }
    usort($sel, static fn($x, $y) => [$x['type'] === 'livraison' ? 0 : 1, $x['prix']] <=> [$y['type'] === 'livraison' ? 0 : 1, $y['prix']]);
    return $sel;
}
// Cherche et vérifie les offres d'une désignation. Renvoie ['offres' => [...], 'diag' => [raisons des écarts]]. Durée limitée.
function dv_offres_chercher(string $designation, int $budgetS = 25): array {
    $t0 = microtime(true); $ok = []; $diag = []; $vus = []; $GLOBALS['dv_moteur_ko'] = 0; $ko = false;
    foreach (['retrait' => DV_ENSEIGNES_RETRAIT, 'livraison' => DV_ENSEIGNES_LIVRAISON] as $type => $liste) {
        foreach ($liste as $nom => $host) {
            if (microtime(true) - $t0 > $budgetS) { $diag[] = 'Temps de recherche dépassé.'; break 2; }
            if (($GLOBALS['dv_moteur_ko'] ?? 0) >= 4) { $diag[] = 'Moteur de recherche inaccessible depuis le serveur.'; $ko = true; break 2; }
            $urls = dv_offres_recherche($designation, $host);
            if (!$urls) { $diag[] = $nom . ' : aucune page trouvée.'; continue; }
            foreach ($urls as $u) {
                if (isset($vus[$u])) { continue; } $vus[$u] = true;
                $v = dv_prod_verifier($u);
                if ($v['ok']) { $ok[] = ['type' => $type, 'enseigne' => $nom, 'url' => $u, 'nom' => $v['nom'], 'prix' => $v['prix'], 'date' => $v['date'], 'host' => $v['host'], 'img' => $v['img']]; break; }
                $diag[] = $nom . ' : ' . $v['err'];
            }
        }
    }
    return ['offres' => dv_offres_choisir($ok), 'diag' => $diag, 'ko' => $ko];
}
// Applique le choix d'une offre à une ligne de matériel (url + prix unitaire TTC), en mémorisant la vérification.
function dv_offres_appliquer(array $d, int $i, int $j, int $k): array {
    $o = $d['prestations'][$i]['materiel'][$j]['offres'][$k] ?? null;
    if (!is_array($o)) { return $d; }
    $d['prestations'][$i]['materiel'][$j]['url'] = $o['url'];
    $d['prestations'][$i]['materiel'][$j]['pu'] = (float)$o['prix'];
    $d['produits'][dv_prod_cle((string)$o['url'])] = ['ok' => true, 'err' => '', 'nom' => $o['nom'], 'prix' => (float)$o['prix'], 'date' => $o['date'], 'host' => $o['host'], 'img' => $o['img']];
    return $d;
}
