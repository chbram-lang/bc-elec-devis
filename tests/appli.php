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
$e = json_decode((string)file_get_contents($f), true); $e['jour']['n'] = 100; file_put_contents($f, json_encode($e));
t('appli : limite de demandes par jour', $api(['action' => 'materiel', 'prestation' => 'x'], $jt)[0] === 429);
preg_match('/name="id" value="([0-9a-f]+)"/', $adm->req($RL)['body'], $m);
$adm->req($RL, ['csrf' => 'faux', 'act' => 'retirer', 'id' => $m[1] ?? '']); t('appli : retrait refusé sans jeton de formulaire', $api(['action' => 'materiel', 'prestation' => 'x'], $jt)[0] === 429);
$adm->req($RL, ['csrf' => $adm->csrf($RL), 'act' => 'retirer', 'id' => $m[1] ?? '']); t('appli : téléphone retiré = accès coupé', $api(['action' => 'materiel', 'prestation' => 'x'], $jt)[0] === 401);
