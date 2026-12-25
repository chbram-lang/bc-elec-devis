<?php
declare(strict_types=1);
// Liaison avec l'appli Android. Inclus par run.php.
$api = static function (array $q, string $jeton = '', string $url = 'gestion-bc/devis-app/api.php') use ($P): array {
    $ch = curl_init("http://127.0.0.1:$P/$url");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_POST => 1, CURLOPT_POSTFIELDS => json_encode($q), CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $jeton !== '' ? ["X-Appli-Jeton: $jeton"] : [])]);
    $b = (string)curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$c, json_decode($b, true) ?? $b];
};
$RL = $D . 'relier.php';
$code = static function () use ($adm, $RL): string { preg_match('/id="code">(\d{4}) (\d{4})</', $adm->req($RL, ['csrf' => $adm->csrf($RL), 'act' => 'code'])['body'], $m); return ($m[1] ?? '') . ($m[2] ?? ''); };
t('appli : page de liaison fermée sans connexion', $anon->req($RL)['code'] === 303);
t('appli : matériel refusé sans téléphone relié', $api(['action' => 'materiel', 'prestation' => 'x'])[0] === 401 && $api(['action' => 'materiel', 'prestation' => 'x'], str_repeat('a', 64))[0] === 401);
t('appli : liaison refusée tant qu’aucun code n’existe', $api(['action' => 'relier', 'code' => ''])[0] === 403 && $api(['action' => 'relier', 'code' => '12345678'])[0] === 403);
$k = $code(); $faux = $k === '00000000' ? '11111111' : '00000000';
for ($i = 0; $i < 5; $i++) { $api(['action' => 'relier', 'code' => $faux]); }
t('appli : code annulé après 5 essais faux', strlen($k) === 8 && $api(['action' => 'relier', 'code' => $k])[0] === 403);
$k = $code(); [$c1, $r1] = $api(['action' => 'relier', 'code' => substr($k, 0, 4) . ' ' . substr($k, 4)]); $jt = (string)($r1['jeton'] ?? '');
t('appli : bon code = un jeton, une seule fois', $c1 === 200 && strlen($jt) === 64 && $api(['action' => 'relier', 'code' => $k])[0] === 403);
t('appli : ni code ni jeton en clair sur le serveur', !str_contains((string)file_get_contents("$T/bc-data/devis/appli.json"), $jt) && !str_contains((string)file_get_contents("$T/bc-data/devis/appli.json"), $k));
$f = "$T/bc-data/devis/appli.json"; $k = $code(); $e = json_decode((string)file_get_contents($f), true); $e['code']['fin'] = time() - 1; file_put_contents($f, json_encode($e));
t('appli : code expiré refusé', $api(['action' => 'relier', 'code' => $k])[0] === 403);
[$c2, $r2] = $api(['action' => 'materiel', 'metier' => 'Peinture', 'prestation' => 'Peinture murs et plafonds', 'precisions' => 'Surface : 40 m²'], $jt);
t('appli : liste de matériel reçue, quantités et unités', $c2 === 200 && count($r2['materiel']) === 3 && $r2['materiel'][0] == ['designation' => 'Peinture mate blanche', 'qte' => 12, 'unite' => 'L', 'petit' => false] && $r2['materiel'][2]['petit'] === true && $r2['materiel'][2]['qte'] == 1, json_encode($r2, JSON_UNESCAPED_UNICODE));
t('appli : aucun prix, lien ni doublon transmis', !preg_match('/€|http|prix|45/u', (string)json_encode($r2, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
$log = (string)file_get_contents("$T/last.txt");
t('appli : consigne envoyée à l’IA (métier, prestation, sans prix ni lien)', str_contains($log, 'Métier : Peinture') && str_contains($log, 'Surface : 40 m²') && str_contains($log, 'Aucun prix') && str_contains($log, 'aucun lien'));
t('appli : donnée personnelle bloquée avant l’IA', $api(['action' => 'materiel', 'prestation' => 'Prises chez a@b.fr'], $jt)[0] === 422 && $api(['action' => 'materiel', 'prestation' => 'x', 'precisions' => 'tel 06 12 34 56 78'], $jt)[0] === 422);
t('appli : panne de l’IA signalée', $api(['action' => 'materiel', 'prestation' => '[[ECHEC]]'], $jt) === [502, ['err' => 'ia']]);
t('appli : demandes mal formées refusées', $api(['action' => 'autre'], $jt)[0] === 400 && $api(['action' => 'materiel', 'prestation' => ['x']], $jt)[0] === 400 && $anon->req($D . 'api.php')['code'] === 405);
[$c3, $r3] = $api(['action' => 'tarifs', 'metier' => 'Chauffage', 'articles' => [['d' => 'Pompe à chaleur ESSAI-HW140X', 'u' => 'pièce'], ['d' => 'Article introuvable', 'u' => 'm']]], $jt); $o3 = $r3['tarifs'][0] ?? [];
t('appli : tarif public relevé avec sa source, article sans résultat laissé vide', $c3 === 200 && count($r3['tarifs']) === 2 && $r3['tarifs'][1] === [] && ($o3[0]['prix'] ?? 0) === 12639.3 && $o3[0]['site'] === 'exemple-a.fr' && $o3[0]['exact'] === true, json_encode($r3));
t('appli : prix HT au lot ramené au TTC par unité, article sans la bonne référence dit proche', count($o3) === 2 && $o3[1]['prix'] == 48 && $o3[1]['exact'] === false && $o3[1]['taxe'] === 'HT', json_encode($r3));
t('appli : tarif inventé refusé (montant absent de la page)', !str_contains((string)json_encode($r3), '99.9'));
require_once "$repo/gestion-bc/devis-app/_dv_appli.php";
t('appli : montant reconnu dans ses différentes écritures', dv_appli_ecrit(12639.3, 'x 12 639,30 € y') && dv_appli_ecrit(12639.3, '12.639,30€') && dv_appli_ecrit(12639.3, '12639.3 EUR') && dv_appli_ecrit(1234, '1 234 €') && dv_appli_ecrit(45, '45,00 €') && dv_appli_ecrit(7.9, '7€90')
    && !dv_appli_ecrit(639.3, '12 639,30 €') && !dv_appli_ecrit(12639, '12 639,30 €') && !dv_appli_ecrit(45, '145 €') && !dv_appli_ecrit(4.5, '4,55 €'));
t('appli : panne de recherche et demandes vides signalées', $api(['action' => 'tarifs', 'articles' => [['d' => 'PANNE']]], $jt) === [502, ['err' => 'solde']] && $api(['action' => 'tarifs'], $jt)[0] === 400 && $api(['action' => 'tarifs', 'articles' => [['d' => 'x a@b.fr']]], $jt)[0] === 422);
t('appli : phrase « comprend » transmise', ($r2['comprend'] ?? '') === 'Cette prestation comprend la peinture des murs.', json_encode($r2));
$ph = static fn(string $c, string $a = '') => $api(['action' => 'photo', 'url' => str_starts_with($c, '/') ? "http://127.0.0.1:$SP$c" : $c, 'article' => $a], $jt);
$q1 = $ph('/pac', 'Pompe à chaleur ESSAI-HW140X'); $im = @getimagesizefromstring((string)base64_decode((string)($q1[1]['image'] ?? '')));
t('appli : photo prise sur la page du tarif, réduite', $q1[0] === 200 && $im && max($im[0], $im[1]) === (function_exists('imagejpeg') ? 400 : 800), json_encode([$q1[0], $im]));
t('appli : pas de photo d’un autre modèle, ni logo, ni image minuscule', $ph('/pac', 'PAC AUTRE-HW200')[0] === 404 && $ph('/pac-logo')[0] === 404 && $ph('/produit-ok')[0] === 404 && $ph('/absente')[0] === 404);
t('appli : photo : adresse refusée hors web, téléphone relié exigé', $ph('file:///etc/passwd')[0] === 400 && $api(['action' => 'photo', 'url' => 'https://exemple.fr'])[0] === 401);
t('appli : logo absent signalé', $api(['action' => 'logo'], $jt)[0] === 404);
@mkdir("$T/www/assets"); file_put_contents("$T/www/assets/logo.svg", '<svg xmlns="http://www.w3.org/2000/svg"/>');
t('appli : logo du site transmis au téléphone relié seulement', $api(['action' => 'logo'], $jt) === [200, ['svg' => '<svg xmlns="http://www.w3.org/2000/svg"/>']] && $api(['action' => 'logo'])[0] === 401);
$neuf = array_fill(0, 20, ['d' => 'Article introuvable']); $n0 = json_decode((string)file_get_contents($f), true)['jour'];
$r4 = $api(['action' => 'tarifs', 'articles' => $neuf], $jt); $n1 = json_decode((string)file_get_contents($f), true)['jour'];
t('appli : 8 articles au plus par demande, comptés dans la journée', $r4[0] === 200 && count($r4[1]['tarifs']) === 8 && $n1['a'] === $n0['a'] + 8 && $n1['n'] === $n0['n'] + 1, json_encode([$n0, $n1]));
$e = json_decode((string)file_get_contents($f), true); $e['jour']['a'] = 199; file_put_contents($f, json_encode($e));
t('appli : plafond de tarifs par jour', $api(['action' => 'tarifs', 'articles' => [['d' => 'introuvable a'], ['d' => 'introuvable b']]], $jt) === [429, ['err' => 'quota']] && $api(['action' => 'tarifs', 'articles' => [['d' => 'introuvable a']]], $jt)[0] === 200 && $api(['action' => 'tarifs', 'articles' => [['d' => 'introuvable a']]], $jt)[0] === 429 && $api(['action' => 'materiel', 'prestation' => 'x'], $jt)[0] === 200);
$e = json_decode((string)file_get_contents($f), true); $e['jour']['p'] = 200; file_put_contents($f, json_encode($e)); t('appli : plafond de photos par jour', $ph('/pac')[0] === 429);
$e = json_decode((string)file_get_contents($f), true); $e['jour']['n'] = 100; file_put_contents($f, json_encode($e));
t('appli : limite de demandes par jour', $api(['action' => 'materiel', 'prestation' => 'x'], $jt)[0] === 429);
preg_match('/name="id" value="([0-9a-f]+)"/', $adm->req($RL)['body'], $m);
$adm->req($RL, ['csrf' => 'faux', 'act' => 'retirer', 'id' => $m[1] ?? '']); t('appli : retrait refusé sans jeton de formulaire', $api(['action' => 'materiel', 'prestation' => 'x'], $jt)[0] === 429);
$adm->req($RL, ['csrf' => $adm->csrf($RL), 'act' => 'retirer', 'id' => $m[1] ?? '']); t('appli : téléphone retiré = accès coupé', $api(['action' => 'materiel', 'prestation' => 'x'], $jt)[0] === 401);
