<?php
declare(strict_types=1);
// Tests unitaires du calcul et de l'extraction IA. Inclus par run.php (fonction t() déjà définie).
require_once dirname(__DIR__) . '/gestion-bc/devis-app/_dv_calc.php';
require_once dirname(__DIR__) . '/gestion-bc/devis-app/_dv_ia.php';
require_once dirname(__DIR__) . '/gestion-bc/devis-app/_dv_wiz.php';
require_once dirname(__DIR__) . '/gestion-bc/devis-app/_dv_prod.php';
require_once dirname(__DIR__) . '/gestion-bc/devis-app/_dv_url.php';
require_once dirname(__DIR__) . '/gestion-bc/devis-app/_dv_cache.php';
require_once dirname(__DIR__) . '/gestion-bc/devis-app/_dv_offres.php';
$redha = [['Mise en sécurité', 1.5, 50.8848], ['Alimentation', 1.5, 656.2608], ['Prises', 0.5, 2.5944], ['Éclairage', 1.0, 215.8632], ['Contrôle', 2 / 7, 0.0], ['Extérieur', 0.5, 421.3008], ['Cuisine', 1.0, 572.9608]];
$d = ['marge' => 0, 'acompte_pct' => 50, 'prestations' => []];
foreach ($redha as [$ti, $j, $m]) { $d['prestations'][] = ['titre' => $ti, 'jours' => $j, 'forfait' => $m, 'materiel' => []]; }
$d['prestations'][] = ['titre' => 'Mesure de terre', 'jours' => 0.5, 'forfait' => 0, 'offert' => true, 'valeur_offerte' => 150, 'materiel' => []];
$pr = ['taux_jour' => 320, 'deplacement_mode' => 'offert', 'deplacement_tarif' => 50];
$c = dv_calc_devis($d, $pr);
t('calcul : devis Redha = 3 931,28 €', abs($c['total'] - 3931.28) < 0.001, (string)$c['total']);
t('calcul : acompte 50 % = 1 965,64 €', abs($c['acompte'] - 1965.64) < 0.001 && abs($c['solde'] - 1965.64) < 0.001);
t('calcul : prestation offerte à 0 €', $c['lignes'][7]['prix'] === 0.0);
t('calcul : déplacement offert non facturé', $c['deplacement']['prix'] === 0.0);
t('calcul : prestation 1 = 530,88 €', abs($c['lignes'][0]['prix'] - 530.88) < 0.001);
$d2 = $d; $d2['prestations'][] = ['titre' => 'Borne', 'jours' => 1, 'forfait' => 900, 'option' => true, 'materiel' => []];
$c2 = dv_calc_devis($d2, $pr);
t('calcul : option hors du total, « Prix estimatif »', abs($c2['total'] - 3931.28) < 0.001 && $c2['options'][0]['statut'] === 'Prix estimatif');
$d3 = ['prestations' => [['titre' => 'X', 'jours' => 1, 'option' => true, 'materiel' => [['designation' => 'a', 'qte' => 1, 'pu' => null]]]]];
t('calcul : option sans prix = « À chiffrer » (le jour de main-d’œuvre compte)', dv_calc_devis($d3, $pr)['options'][0]['prix'] === 320.0);
$d4 = ['prestations' => [['titre' => 'X', 'jours' => 0.25, 'materiel' => [['designation' => 'câble', 'qte' => 10, 'pu' => 100.0], ['designation' => 'fourni', 'qte' => 5, 'pu' => 50.0, 'client' => true]]]], 'acompte_pct' => 10];
$c4 = dv_calc_devis($d4, $pr);
t('calcul : matériel fourni par le client exclu', abs($c4['total'] - 1080.0) < 0.001);
t('calcul : l’acompte couvre au moins tout le matériel', abs($c4['acompte'] - 1000.0) < 0.001 && $c4['acompte_releve']);
$c5 = dv_calc_devis(['prestations' => [['titre' => 'X', 'jours' => 2, 'materiel' => [['designation' => 'a', 'qte' => 1, 'pu' => null]]]]], $pr);
t('calcul : ligne sans prix signalée', $c5['sans_prix'] === 1);
$c6 = dv_calc_devis(['prestations' => [['titre' => 'X', 'jours' => 2, 'forfait' => 0, 'materiel' => []]]], ['taux_jour' => 300, 'deplacement_mode' => 'facture', 'deplacement_tarif' => 50]);
t('calcul : déplacement facturé 50 € par jour entamé, taux du profil', abs($c6['total'] - 700.0) < 0.001);
t('calcul : marge sur le matériel', abs(dv_calc_presta(['jours' => 0, 'forfait' => 100], 320, 10)['prix'] - 110.0) < 0.001);
t('calcul : 3,5 h = 0,5 j ; 0 h = 0 j', dv_jours_depuis_heures(3.5) === 0.5 && dv_jours_depuis_heures(0) === 0.0);
t('calcul : section 70 m, 1500 W = 4 mm²', dv_section(1500, 70) === '4 mm²');
t('nombres : « 1 234,5 » lu', dv_num('1 234,5') === 1234.5 && dv_num('abc') === null && dv_num('-3') === null);
// Extraction de la réponse IA
$okj = json_encode(['etapes' => [['tache' => 'a', 'heures' => 1]]]);
$mk = static fn(array $m, string $fin = 'stop') => json_encode(['choices' => [['message' => $m, 'finish_reason' => $fin]], 'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 7]]);
t('IA : JSON normal', dv_ia_extract($mk(['content' => $okj]))['data']['etapes'][0]['tache'] === 'a');
t('IA : JSON entouré de ```json', dv_ia_extract($mk(['content' => "```json\n$okj\n```"]))['data'] !== null);
t('IA : texte autour du JSON', dv_ia_extract($mk(['content' => "Voici : $okj merci"]))['data'] !== null);
t('IA : contenu vide + JSON dans la réflexion', dv_ia_extract($mk(['content' => '', 'reasoning_content' => "ok\n$okj"]))['data'] !== null);
$x = dv_ia_extract($mk(['content' => '', 'reasoning_content' => 'je réfléchis'], 'length'));
t('IA : réponse vide détectée, coupée signalée', $x['data'] === null && $x['vide'] && $x['tronque']);
t('IA : réponse illisible et erreur API', dv_ia_extract('<html>')['data'] === null && dv_ia_extract('{"error":{"message":"clé"}}')['err'] === 'clé');
t('IA : jetons comptés', dv_ia_extract($mk(['content' => $okj]))['tout'] === 7);
// Brouillon
$bd = dv_brouillon([['titre' => 'Prise cuisine', 'option' => false, 'data' => ['etapes' => [['tache' => 'Poser', 'heures' => 3.5]], 'materiel' => [['designation' => 'Prise', 'qte' => 2, 'unite' => 'pièce']], 'consommables' => [['designation' => 'Gaine', 'qte' => 1]], 'cables' => [['usage' => 'prise', 'longueur_m' => 70, 'puissance_w' => 1500]], 'questions' => ['Q ?'], 'reserves' => ['Tranchée exclue.']]], ['titre' => 'Sans IA', 'option' => true, 'data' => null]]);
t('brouillon : jours issus des heures, aucun prix venant de l’IA', $bd['prestations'][0]['jours'] === 0.5 && $bd['prestations'][0]['materiel'][0]['pu'] === null && count($bd['prestations'][0]['materiel']) === 2);
t('brouillon : câble et réserve repris', str_contains(implode(' ', $bd['prestations'][0]['hypotheses']), '4 mm²') && str_contains(json_encode($bd['reserves'], JSON_UNESCAPED_UNICODE), 'Prestation 1 : Tranchée exclue.'));
t('brouillon : IA indisponible = prestation à 0 jour, modifiable', $bd['prestations'][1]['jours'] === 0.0 && $bd['prestations'][1]['option'] === true && $bd['prestations'][1]['ia'] === false);
// Formulaire
$f = dv_form_to_data(['marge' => '5', 'acompte_pct' => '50', 'p' => [['src' => 0, 'titre' => 'Prise <b>', 'jours' => '1,5', 'forfait' => '10', 'm' => [['designation' => 'Prise', 'qte' => '2', 'pu' => '3,5'], ['designation' => 'Sup', 'qte' => '1', 'suppr' => '1']]], ['titre' => 'Vide', 'suppr' => '1']], 'r' => ['R1', ''], 'ron' => [0 => '1'], 'new_reserves' => "N1\n\nN2"], $bd);
t('formulaire : lignes, suppressions et conservation des questions', count($f['prestations']) === 1 && $f['prestations'][0]['jours'] === 1.5 && count($f['prestations'][0]['materiel']) === 1 && ($f['prestations'][0]['questions'][0]['q'] ?? '') === 'Q ?');
t('formulaire : réserves cochées / ajoutées', count($f['reserves']) === 3 && $f['reserves'][0]['on'] === true && $f['reserves'][2]['txt'] === 'N2');
// Assistant guidé
$w = ['marge' => 0, 'acompte_pct' => 50, 'version' => 1, 'prestations' => [], 'reserves' => array_map(static fn($x) => ['txt' => $x, 'on' => true], DV_RESERVES_GEN)];
$w = dv_wiz_add($w, 'Reprise infiltration', false, ['electrique' => false, 'etapes' => [['tache' => 'Reprise', 'heures' => 7]], 'questions' => [['question' => 'Support ?', 'choix' => ['Béton', 'Tuile']]], 'reserves' => ['Cause non traitée']]);
t('assistant : prestation non électrique, aucune réserve électrique', count($w['prestations']) === 1 && $w['prestations'][0]['jours'] === 1.0 && !str_contains(json_encode($w['reserves'], JSON_UNESCAPED_UNICODE), 'tableaux électriques') && str_contains(json_encode($w['reserves'], JSON_UNESCAPED_UNICODE), 'Prestation 1 : Cause non traitée'));
$w = dv_wiz_add($w, 'Remplacer 3 prises', false, ['electrique' => true, 'etapes' => [['tache' => 'Poser', 'heures' => 2]]]);
$w = dv_wiz_add($w, 'Remplacer 3 prises bis', false, ['electrique' => true]);
$nbElec = 0; foreach ($w['reserves'] as $x) { if (str_contains($x['txt'], 'tableaux électriques')) { $nbElec++; } }
t('assistant : réserves électriques ajoutées une seule fois dès qu’une prestation est électrique', $nbElec === 1 && count($w['prestations']) === 3);
$w = dv_wiz_reponses($w, 0, [0 => 'Béton'], []);
t('assistant : réponse choisie dans la liste', $w['prestations'][0]['questions'][0]['rep'] === 'Béton' && $w['prestations'][0]['questions'][0]['autre'] === false);
$w = dv_wiz_reponses($w, 0, [0 => '__autre__'], [0 => 'Zinc']);
t('assistant : réponse « Autre » en texte libre', $w['prestations'][0]['questions'][0]['rep'] === 'Zinc' && $w['prestations'][0]['questions'][0]['autre'] === true);
$w = dv_wiz_reponses($w, 0, [0 => 'Inconnu'], []);
t('assistant : choix hors liste refusé', $w['prestations'][0]['questions'][0]['rep'] === '');
$w = dv_wiz_reserves($w, [0, 1], 'Accès au toit à fournir par le client');
$on = array_values(array_filter($w['reserves'], static fn($x) => $x['on']));
t('assistant : seules les réserves cochées restent, plus la réserve libre', count($on) === 3 && $on[2]['txt'] === 'Accès au toit à fournir par le client');
// Offres d'achat : 1 livraison + 2 retraits
$of = fn($ty, $en, $px) => ['type' => $ty, 'enseigne' => $en, 'prix' => $px];
$ch = dv_offres_choisir([$of('livraison', 'A', 30.0), $of('livraison', 'B', 20.0), $of('retrait', 'C', 25.0), $of('retrait', 'D', 10.0), $of('retrait', 'E', 40.0)]);
t('offres : 1 livraison (la moins chère) puis 2 retraits (les moins chers)', count($ch) === 3 && $ch[0]['enseigne'] === 'B' && $ch[1]['enseigne'] === 'D' && $ch[2]['enseigne'] === 'C');
$ch = dv_offres_choisir([$of('retrait', 'C', 25.0), $of('retrait', 'D', 10.0), $of('retrait', 'E', 40.0)]);
t('offres : sans livraison, complété par un 3e retrait', count($ch) === 3 && $ch[2]['enseigne'] === 'E');
t('offres : aucune offre vérifiée = aucune proposition', dv_offres_choisir([]) === []);
$dd = ['prestations' => [['materiel' => [['designation' => 'Prise', 'qte' => 2, 'pu' => null, 'offres' => [['type' => 'retrait', 'enseigne' => 'X', 'url' => 'https://x.fr/p', 'nom' => 'Prise', 'prix' => 4.5, 'date' => '2026-12-22T10:00:00+01:00', 'host' => 'x.fr', 'img' => '']]]]]]];
$dd = dv_offres_appliquer($dd, 0, 0, 0);
t('offres : choix appliqué (url, prix unitaire, vérification mémorisée)', $dd['prestations'][0]['materiel'][0]['pu'] === 4.5 && $dd['prestations'][0]['materiel'][0]['url'] === 'https://x.fr/p' && !empty($dd['produits'][dv_prod_cle('https://x.fr/p')]['ok']));
// Moteur de recherche inaccessible : abandon rapide, sans offre
putenv('DV_ALLOW_LOCAL=1'); putenv('DV_SEARCH_URL=http://127.0.0.1:9/x?q=%s');
$t0 = microtime(true); $rr = dv_offres_chercher('prise 16A');
t('offres : moteur inaccessible = abandon rapide, aucune offre, drapeau ko', $rr['offres'] === [] && $rr['ko'] === true && microtime(true) - $t0 < 10);
putenv('DV_ALLOW_LOCAL'); putenv('DV_SEARCH_URL');
// Cache partagé (dv_base et dv_ensure_dir viennent de _dv.php, non chargé ici)
if (!function_exists('dv_base')) { function dv_base(): string { return (string)getenv('DV_BASE'); } function dv_ensure_dir(string $d): bool { return is_dir($d) || @mkdir($d, 0700, true); } }
t('cache : clé normalisée (accents, casse, ponctuation)', dv_cache_cle('  Disjoncteur 20 A – Schneider Électric ') === 'disjoncteur 20 a schneider electric');
t('cache : liens de recherche sans prix', count(dv_offres_liens('prise 16A')) === 5 && str_contains(dv_offres_liens('prise 16A')['Comparer les prix'], 'tbm=shop'));
putenv('DV_BASE=' . sys_get_temp_dir() . '/dvc' . getmypid());
dv_cache_put('Prise 16A', [['type' => 'retrait', 'enseigne' => 'X', 'prix' => 4.5]]);
t('cache : offre mémorisée relue (même clé normalisée)', (dv_cache_get('prise  16a')[0]['prix'] ?? 0) === 4.5);
t('cache : offre périmée ignorée après 7 jours', dv_cache_get('prise 16a', time() + 8 * 86400) === null);
t('cache : désignation inconnue = absent', dv_cache_get('article jamais vu') === null);
putenv('DV_BASE');
// Adresse dédiée /pro-devis/
t('url : /pro-devis/ reconnue, l\'admin non', dv_url_dediee('/pro-devis/assistant.php?id=3') && dv_url_dediee('/pro-devis') && !dv_url_dediee('/devis/') && !dv_url_dediee('/gestion-bc/devis-app/index.php') && !dv_url_dediee('/devisx/'));
t('url : liens réécrits sous /pro-devis/', dv_url_reecrire('<a href="/gestion-bc/devis-app/profil.php">x</a>') === '<a href="/pro-devis/profil.php">x</a>');
t('url : lien vers un autre espace de l\'admin inchangé', dv_url_reecrire('<a href="/gestion-bc/index.php">x</a>') === '<a href="/gestion-bc/index.php">x</a>');
