<?php
declare(strict_types=1);
// Point d'entrée de l'appli Android (JSON, POST). Pas de session : un jeton par téléphone, envoyé dans X-Appli-Jeton.
require __DIR__ . '/_dv_ia.php';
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
    if (($q['action'] ?? '') !== 'materiel') { rep(400, ['err' => 'action']); }
    $presta = $txt('prestation', 300); $prec = $txt('precisions', 1500); $metier = $txt('metier', 60);
    if ($presta === '') { rep(400, ['err' => 'vide']); }
    if (preg_match(DV_PII, $metier . ' ' . $presta . ' ' . $prec)) { rep(422, ['err' => 'personnel']); }
    $f = dv_appli_base() . '/config-ia.php'; $cfg = is_file($f) ? include $f : [];
    if (empty($cfg['api_key']) || !extension_loaded('curl')) { rep(503, ['err' => 'cle']); }
    if (!dv_appli_quota()) { rep(429, ['err' => 'quota']); }
    @set_time_limit(200);
    $x = dv_ia_run($cfg, [dv_appli_consigne($metier, $presta, $prec)])['items'][0];
    if ($x['data'] === null) { rep(502, ['err' => $x['code'] === 401 ? 'cle' : ($x['code'] === 402 ? 'solde' : 'ia')]); }
    $l = dv_appli_liste($x['data']);
    rep($l['materiel'] ? 200 : 502, $l['materiel'] ? $l : ['err' => 'ia']);
} catch (Throwable $t) { rep(500, ['err' => 'serveur']); }
