<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
// Recherche des 3 offres (1 livraison, 2 retrait) pour une ligne de matériel. Réponse JSON ; appelée ligne par ligne par l'assistant.
$aid = dv_artisan_id();
function dv_o_json(array $a): never { header('Content-Type: application/json'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !csrf_ok()) { dv_o_json(['ok' => false, 'err' => 'Session expirée, rechargez la page.']); }
$id = (int)($_POST['id'] ?? 0); $i = (int)($_POST['i'] ?? -1); $j = (int)($_POST['j'] ?? -1);
$r = dv_devis_load($id, $aid);
$m = $r['d']['prestations'][$i]['materiel'][$j] ?? null;
if (!$r || !is_array($m)) { dv_o_json(['ok' => false, 'err' => 'Ligne introuvable.']); }
@set_time_limit(60);
$cache = empty($_POST['skip']) ? dv_cache_get((string)$m['designation']) : null;
$res = $cache !== null ? ['offres' => $cache, 'diag' => ['Offres vérifiées récemment (cache partagé).'], 'ko' => false] : (!empty($_POST['skip']) ? ['offres' => [], 'diag' => ['Recherche automatique indisponible : prix à saisir au chiffrage détaillé.'], 'ko' => true] : dv_offres_chercher((string)$m['designation']));
if ($cache === null && !empty($res['offres'])) { dv_cache_put((string)$m['designation'], $res['offres']); }
$d = $r['d'];
$d['prestations'][$i]['materiel'][$j]['offres'] = $res['offres'];
$d['prestations'][$i]['materiel'][$j]['offres_diag'] = array_slice($res['diag'], 0, 8);
$d['prestations'][$i]['materiel'][$j]['offres_faites'] = true;
dv_devis_update($id, $aid, (string)$r['titre'], (string)$r['client_nom'], $d);
dv_o_json(['ok' => true, 'n' => count($res['offres']), 'ko' => !empty($res['ko']), 'cache' => $cache !== null]);
