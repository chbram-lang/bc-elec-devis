<?php
declare(strict_types=1);
// Point d'entrée de l'appli Android (JSON, POST). Pas de session : un jeton par téléphone, envoyé dans X-Appli-Jeton.
require __DIR__ . '/_dv_ia.php';
require __DIR__ . '/_dv_prod.php';
require __DIR__ . '/_dv_appli.php';
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
function rep(int $code, array $r): void { http_response_code($code); echo json_encode($r, JSON_UNESCAPED_UNICODE); exit; }
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { rep(405, ['err' => 'methode']); }
    $q = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true);
    if (!is_array($q)) { rep(400, ['err' => 'format']); }
    $txt = static fn(string $k, int $max): string => mb_substr(trim(is_string($q[$k] ?? null) ? $q[$k] : ''), 0, $max);
    if (($q['action'] ?? '') === 'relier') {
        $j = dv_appli_relier($txt('code', 20));
        if ($j === null) { usleep(500000); rep(403, ['err' => 'code']); }
        rep(200, ['jeton' => $j]);
    }
    if (!dv_appli_connu((string)($_SERVER['HTTP_X_APPLI_JETON'] ?? ''))) { rep(401, ['err' => 'jeton']); }
    $act = $q['action'] ?? '';
    if (!in_array($act, ['materiel', 'tarifs', 'photo', 'logo'], true)) { rep(400, ['err' => 'action']); }
    if ($act === 'logo') { $s = dv_appli_logo(); rep($s !== '' ? 200 : 404, $s !== '' ? ['svg' => $s] : ['err' => 'logo']); }
    if ($act === 'photo') {
        if (!preg_match('#^https?://#i', $txt('url', 1000))) { rep(400, ['err' => 'vide']); }
        if (!dv_appli_quota_photo()) { rep(429, ['err' => 'quota']); }
        $b = dv_appli_photo($txt('url', 1000), $txt('article', 200));
        rep($b !== '' ? 200 : 404, $b !== '' ? ['image' => base64_encode($b)] : ['err' => 'photo']);
    }
    $articles = [];
    if ($act === 'tarifs') {
        foreach (array_slice(is_array($q['articles'] ?? null) ? $q['articles'] : [], 0, DV_APPLI_TARIFS_MAX) as $a) {
            $d = mb_substr(trim(is_string($a['d'] ?? null) ? $a['d'] : ''), 0, 200); $u = mb_substr(trim(is_string($a['u'] ?? null) ? $a['u'] : ''), 0, 20);
            if ($d === '') { rep(400, ['err' => 'vide']); } $articles[] = ['d' => $d, 'u' => $u];
        }
        if (!$articles) { rep(400, ['err' => 'vide']); }
    }
    $presta = $txt('prestation', 300); $prec = $txt('precisions', 1500); $metier = $txt('metier', 60);
    if ($act === 'materiel' && $presta === '') { rep(400, ['err' => 'vide']); }
    if (preg_match(DV_PII, $metier . ' ' . $presta . ' ' . $prec . ' ' . implode(' ; ', array_column($articles, 'd')))) { rep(422, ['err' => 'personnel']); }
    $f = dv_appli_base() . '/config-ia.php'; $cfg = is_file($f) ? include $f : [];
    if (empty($cfg['api_key']) || !extension_loaded('curl')) { rep(503, ['err' => 'cle']); }
    if (!dv_appli_quota(count($articles))) { rep(429, ['err' => 'quota']); }
    @set_time_limit(200);
    if ($act === 'tarifs') { $r = dv_appli_tarifs($cfg, $metier, $articles); rep($r['err'] ? 502 : 200, $r['err'] ? ['err' => $r['err']] : ['tarifs' => $r['tarifs']]); }
    $x = dv_ia_run($cfg, [dv_appli_consigne($metier, $presta, $prec)])['items'][0];
    if ($x['data'] === null) { rep(502, ['err' => $x['code'] === 401 ? 'cle' : ($x['code'] === 402 ? 'solde' : 'ia')]); }
    $l = dv_appli_liste($x['data']);
    rep($l['materiel'] ? 200 : 502, $l['materiel'] ? $l : ['err' => 'ia']);
} catch (Throwable $t) { rep(500, ['err' => 'serveur']); }
