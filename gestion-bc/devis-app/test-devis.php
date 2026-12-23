<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
// Essai de bout en bout : prestations saisies (+ photos) -> un appel DeepSeek par prestation en parallèle -> chiffrage par le code.
// Les photos sont rangées et affichées, mais NON analysées : l'API texte de DeepSeek ne lit pas les images.
$cfgFile = dv_base() . '/config-ia.php';
$cfg = is_file($cfgFile) ? include $cfgFile : [];
$aid = dv_artisan_id();
$taux = 450.0;
try { $st = dv_db()->prepare('SELECT taux_jour FROM profils WHERE artisan_id = ?'); $st->execute([$aid]); $v = $st->fetchColumn(); if ($v) { $taux = (float)$v; } } catch (Throwable $t) {}
$exemple = ['30 boîtes de dérivation existantes à isoler au gel bicomposant fourni par le client', '3 projecteurs LED 500 W sur mâts existants, sur départs séparés',
    'Remplacement de 2 boîtes 18 x 18 cm du portail par des boîtiers étanches résistants aux UV (environ 5 lignes chacune)', 'Câble enterré d’environ 70 m pour alimenter les poteaux d’éclairage'];
$rows = array_fill(0, 6, ''); $err = ''; $out = null; $ctx = '';
if (($_GET['ex'] ?? '') === '1') { foreach ($exemple as $i => $x) { $rows[$i] = $x; } $ctx = 'Maison avec jardin. Tranchée et rebouchage faits par le client. Gel fourni par le client. Électricien seul sur le chantier.'; }
function dv_photo_save(array $f): ?string {
    if ((int)($f['error'] ?? 4) !== UPLOAD_ERR_OK || (int)$f['size'] > 10 * 1048576) { return null; }
    if (!extension_loaded('gd') || !extension_loaded('fileinfo')) { return null; }
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file((string)$f['tmp_name']);
    $im = $mime === 'image/jpeg' ? @imagecreatefromjpeg((string)$f['tmp_name']) : ($mime === 'image/png' ? @imagecreatefrompng((string)$f['tmp_name']) : false);
    if (!$im) { return null; }
    $w = imagesx($im); $h = imagesy($im); $m = max($w, $h);
    if ($m > 1000) { $s = 1000 / $m; $n = imagescale($im, (int)round($w * $s), (int)round($h * $s)); if ($n) { $im = $n; } }
    $dir = dv_base() . '/essais'; if (!dv_ensure_dir($dir)) { return null; }
    $name = bin2hex(random_bytes(16)) . '.jpg';
    return imagejpeg($im, $dir . '/' . $name, 80) ? $name : null;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok()) { $err = 'Session expirée, rechargez la page.'; }
    elseif (empty($cfg['api_key'])) { $err = 'Aucune clé enregistrée : va d’abord sur la page Clé IA.'; }
    elseif (!extension_loaded('curl')) { $err = 'curl absent sur le serveur.'; }
    else {
        $items = []; $ctx = trim((string)($_POST['ctx'] ?? ''));
        if (mb_strlen($ctx) > 600) { $err = 'Contexte trop long (600 caractères max).'; } elseif (preg_match(DV_PII, $ctx)) { $err = 'Donnée personnelle détectée dans le contexte : envoi bloqué.'; }
        for ($i = 0; $i < 6; $i++) {
            $txt = trim((string)($_POST['p'][$i] ?? '')); $rows[$i] = $txt;
            if ($txt === '') { continue; }
            if (mb_strlen($txt) > 400) { $err = 'Prestation ' . ($i + 1) . ' trop longue (400 caractères max).'; break; }
            if (preg_match(DV_PII, $txt)) { $err = 'Donnée personnelle détectée dans la prestation ' . ($i + 1) . ' : envoi bloqué.'; break; }
            $items[] = ['txt' => $txt, 'photo' => isset($_FILES['ph']['tmp_name'][$i]) ? dv_photo_save(['tmp_name' => $_FILES['ph']['tmp_name'][$i], 'size' => $_FILES['ph']['size'][$i], 'error' => $_FILES['ph']['error'][$i]]) : null];
        }
        if (!$err && !$items) { $err = 'Saisis au moins une prestation.'; }
        if (!$err) {
            @set_time_limit(200);
            $think = ($_POST['think'] ?? '') === '1';
            $t0 = microtime(true); $prompts = [];
            foreach ($items as $k => $it) { $prompts[$k] = dv_consigne($it['txt'], $taux, $ctx); }
            $run = dv_ia_run($cfg, $prompts, $think);
            $out = ['sec' => round(microtime(true) - $t0, 1), 'think' => $think, 'cards' => [], 'tin' => $run['tin'], 'tout' => $run['tout']];
            foreach ($items as $k => $it) {
                $x = $run['items'][$k];
                $out['cards'][] = ['txt' => $it['txt'], 'photo' => $it['photo'], 'code' => $x['code'], 'err' => $x['curl'] ?: ($x['data'] === null ? $x['err'] : ''), 'data' => $x['data'], 'raw' => $x['raw'], 'retry' => $x['retry']];
            }
            $d = dv_base() . '/resultats'; if (dv_ensure_dir($d)) { @file_put_contents($d . '/devis-' . date('Ymd-His') . '.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); }
        }
    }
}
dv_head('Test devis'); ?>
<h1>Essai de devis avec DeepSeek</h1>
<div class="card"><p class="mu">Une prestation par ligne (6 maximum), photo facultative. Un appel DeepSeek par prestation, lancés en même temps. Les photos sont enregistrées et affichées mais pas analysées : DeepSeek ne lit que du texte. Pas de nom, adresse, e-mail ni téléphone.</p>
<?php if ($err) { echo '<p class="err">' . e($err) . '</p>'; } ?>
<p><a class="btn g" href="/gestion-bc/devis-app/test-devis.php?ex=1">Charger l'exemple Redha</a></p>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
<label class="f">Contexte du chantier (facultatif, valable pour toutes les prestations)</label>
<textarea name="ctx" rows="3" maxlength="600" style="width:100%"><?= e($ctx) ?></textarea>
<?php for ($i = 0; $i < 6; $i++): ?><label class="f">Prestation <?= $i + 1 ?></label>
<input name="p[<?= $i ?>]" value="<?= e($rows[$i]) ?>" maxlength="400"><input type="file" name="ph[<?= $i ?>]" accept="image/jpeg,image/png"><?php endfor; ?>
<label class="f"><input type="checkbox" name="think" value="1" style="width:auto"> Raisonnement approfondi (plus lent)</label>
<p><button type="submit">Lancer l'essai</button></p></form></div>
<?php if ($out):
    $tot = 0.0; ?>
<div class="card"><p><b><?= count($out['cards']) ?> prestation(s) en <?= e((string)$out['sec']) ?> s</b> · tokens entrée <?= (int)$out['tin'] ?> / sortie <?= (int)$out['tout'] ?><?= $out['think'] ? ' · raisonnement activé' : '' ?></p>
<p><button type="button" id="copier">Copier la réponse</button></p></div>
<div id="res">
<?php foreach ($out['cards'] as $n => $c): $d = $c['data']; ?>
<div class="card"><h2>Prestation <?= $n + 1 ?> : <?= e($c['txt']) ?></h2>
<?php if ($c['photo']) { echo '<p><img src="/gestion-bc/devis-app/essai_img.php?f=' . e($c['photo']) . '" alt="Photo" style="max-width:100%;max-height:220px"></p>'; }
if (!$d) { echo '<p class="err">Réponse inutilisable (HTTP ' . (int)$c['code'] . ') ' . e($c['err']) . '</p><pre style="white-space:pre-wrap">' . e($c['raw']) . '</pre></div>'; continue; }
$hh = 0.0; $et = is_array($d['etapes'] ?? null) ? $d['etapes'] : [];
foreach ($et as $x) { if (is_array($x)) { $hh += max(0.0, (float)($x['heures'] ?? 0)); } }
$j = $hh > 0 ? $hh / 7 : max(0.0, (float)($d['duree_jours'] ?? 0)); $mo = round($j * $taux, 2); $tot += $mo; ?>
<p><b>Durée : <?= e(rtrim(rtrim(number_format($j, 2, ',', ''), '0'), ',')) ?> j</b> · main-d'œuvre <b><?= e(number_format($mo, 2, ',', ' ')) ?> €</b> (<?= e(number_format($taux, 0, ',', ' ')) ?> € par jour)</p>
<?php if ($et) { $pp = []; foreach ($et as $x) { if (is_array($x)) { $pp[] = e((string)($x['tache'] ?? '')) . ' ' . e(rtrim(rtrim(number_format((float)($x['heures'] ?? 0), 2, ',', ''), '0'), ',')) . ' h'; } }
    echo '<p><b>Étapes (durée moyenne)</b> : ' . implode(' · ', $pp) . ' = ' . e(rtrim(rtrim(number_format($hh, 2, ',', ''), '0'), ',')) . ' h</p>'; }
foreach ((is_array($d['cables'] ?? null) ? $d['cables'] : []) as $x) { if (!is_array($x)) { continue; } $L = (float)($x['longueur_m'] ?? 0); $P = (float)($x['puissance_w'] ?? 0);
    if ($L > 0 && $P > 0) { echo '<p><b>Câble « ' . e((string)($x['usage'] ?? '')) . ' »</b> : ' . e(number_format($L, 0, ',', ' ')) . ' m, ' . e(number_format($P, 0, ',', ' ')) . ' W, section minimale calculée <b>' . e(dv_section($P, $L)) . '</b> (230 V monophasé, cuivre, chute 3 %, à valider)</p>'; } } ?>
<?php foreach (['hypotheses' => 'Hypothèses retenues', 'materiel' => 'Matériel (prix à renseigner avec lien vérifié)', 'consommables' => 'Consommables', 'outillage_specifique' => 'Outillage spécifique à prévoir', 'questions' => 'Questions au client', 'reserves' => 'Réserves proposées'] as $k => $lab):
    $l = is_array($d[$k] ?? null) ? $d[$k] : []; if (!$l) { continue; } echo '<p><b>' . e($lab) . '</b></p><ul>';
    foreach ($l as $x) { echo '<li>' . e(is_array($x) ? trim(((string)($x['qte'] ?? '')) . ' ' . ((string)($x['unite'] ?? '')) . ' ' . ((string)($x['designation'] ?? ''))) : (string)$x) . '</li>'; }
    echo '</ul>'; endforeach; ?></div>
<?php endforeach; ?>
<div class="card"><p><b>Total main-d'œuvre : <?= e(number_format($tot, 2, ',', ' ')) ?> €</b> · le matériel reste à chiffrer avec des liens vérifiés.</p></div>
</div><script src="/gestion-bc/devis-app/copier.js"></script>
<?php endif; adm_foot();
