<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
// Assistant guidé (pensé pour le téléphone) : 1 prestation par écran -> photos/vidéos -> questions de l'IA -> réserves -> chiffrage détaillé ou devis.
// Rien de personnel n'est envoyé à l'IA : ni le client ni le titre ; seulement la prestation et le contexte technique.
$aid = dv_artisan_id();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$A = '/gestion-bc/devis-app/assistant.php';
$err = '';
$cfgFile = dv_base() . '/config-ia.php'; $cfg = is_file($cfgFile) ? include $cfgFile : [];
try {
    $r = $id ? dv_devis_load($id, $aid) : null;
    if ($id && !$r) { http_response_code(404); dv_head('Devis introuvable'); echo '<div class="card"><p class="err">Devis introuvable.</p></div>'; adm_foot(); exit; }
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    $act = (string)($_POST['action'] ?? '');
    if ($post && !csrf_ok()) { $err = 'Session expirée, rechargez la page.'; $post = false; }
    if ($post && $act === 'start') {
        $client = mb_substr(trim((string)($_POST['client'] ?? '')), 0, 120);
        $titre = mb_substr(trim((string)($_POST['titre'] ?? '')), 0, 120);
        $ctx = trim((string)($_POST['ctx'] ?? ''));
        if (mb_strlen($ctx) > 600) { $err = 'Contexte trop long (600 caractères max).'; }
        elseif (preg_match(DV_PII, $ctx)) { $err = 'Donnée personnelle détectée dans le contexte : envoi à l’IA bloqué.'; }
        else {
            $d = ['marge' => 0, 'acompte_pct' => 50, 'version' => 1, 'prestations' => [], 'reserves' => array_map(static fn($t) => ['txt' => $t, 'on' => true], DV_RESERVES_GEN), 'ctx' => $ctx];
            $nid = dv_devis_insert($aid, $titre !== '' ? $titre : ($client !== '' ? 'Devis ' . $client : 'Nouveau devis'), $client, $d);
            header('Location: ' . $A . '?id=' . $nid, true, 303); exit;
        }
    } elseif ($post && $r) {
        $d = $r['d']; $np = count($d['prestations'] ?? []);
        if ($act === 'analyse') {
            $txt = trim((string)($_POST['txt'] ?? '')); $opt = !empty($_POST['opt']);
            if ($txt === '') { $err = 'Écris la prestation.'; }
            elseif (mb_strlen($txt) > 400) { $err = 'Prestation trop longue (400 caractères max).'; }
            elseif (preg_match(DV_PII, $txt)) { $err = 'Donnée personnelle détectée : envoi à l’IA bloqué.'; }
            else {
                $ia = null; $note = '';
                if (!empty($cfg['api_key']) && extension_loaded('curl')) {
                    @set_time_limit(200);
                    $ia = dv_ia_run($cfg, [0 => dv_consigne($txt, (float)dv_profil($aid)['taux_jour'], (string)($d['ctx'] ?? ''))])['items'][0]['data'] ?? null;
                    if ($ia === null) { $note = 'L’IA n’a pas répondu : prestation à compléter au chiffrage détaillé.'; }
                } else { $note = 'L’IA n’est pas disponible : prestation à compléter au chiffrage détaillé.'; }
                $d = dv_wiz_add($d, $txt, $opt, $ia);
                dv_devis_update($id, $aid, (string)$r['titre'], (string)$r['client_nom'], $d);
                $fl = $_FILES['ph'] ?? null; $perr = '';
                if ($fl && is_array($fl['name'])) {
                    foreach ($fl['name'] as $k => $_) {
                        if ((int)$fl['error'][$k] === UPLOAD_ERR_NO_FILE) { continue; }
                        if ((int)$fl['error'][$k] !== UPLOAD_ERR_OK) { $perr = 'Une photo n’a pas pu être reçue (trop lourde ?).'; continue; }
                        $e2 = dv_wiz_photo($id, $aid, (string)$fl['tmp_name'][$k], (int)$fl['size'][$k], 'Prestation ' . ($np + 1) . ' : ' . mb_substr($txt, 0, 80));
                        if ($e2 !== '') { $perr = $e2; }
                    }
                }
                dv_flash(trim($note . ' ' . $perr));
                header('Location: ' . $A . '?id=' . $id . '&v=q&n=' . ($np + 1), true, 303); exit;
            }
        } elseif ($act === 'rep') {
            $n = (int)($_POST['n'] ?? 0);
            $d = dv_wiz_reponses($d, $n - 1, (array)($_POST['qr'] ?? []), (array)($_POST['qa'] ?? []));
            dv_devis_update($id, $aid, (string)$r['titre'], (string)$r['client_nom'], $d);
            header('Location: ' . $A . '?id=' . $id . (($_POST['suite'] ?? '') === 'fin' ? '&v=r' : '&v=p'), true, 303); exit;
        } elseif ($act === 'reserves') {
            $d = dv_wiz_reserves($d, (array)($_POST['on'] ?? []), (string)($_POST['extra'] ?? ''));
            dv_devis_update($id, $aid, (string)$r['titre'], (string)$r['client_nom'], $d);
            header('Location: ' . $A . '?id=' . $id . '&v=m', true, 303); exit;
        } elseif ($act === 'materiel') {
            foreach ((array)($_POST['px'] ?? []) as $i => $lignes) { foreach ((array)$lignes as $j => $px) {
                $px = (float)str_replace(',', '.', (string)$px);
                if ($px > 0 && $px < 100000 && isset($d['prestations'][(int)$i]['materiel'][(int)$j]) && empty($_POST['ch'][$i][$j])) { $d['prestations'][(int)$i]['materiel'][(int)$j]['pu'] = round($px, 2); }
            } }
            foreach ((array)($_POST['ch'] ?? []) as $i => $lignes) { foreach ((array)$lignes as $j => $k) { $d = dv_offres_appliquer($d, (int)$i, (int)$j, (int)$k); } }
            dv_devis_update($id, $aid, (string)$r['titre'], (string)$r['client_nom'], $d);
            header('Location: ' . $A . '?id=' . $id . '&v=c', true, 303); exit;
        }
    }
    if ($id && !empty($r)) { $r = dv_devis_load($id, $aid); }
} catch (Throwable $t) { dv_fail($t); }
dv_head('Nouveau devis'); ?>
<style>.big{width:100%;font-size:1.1rem;padding:.8rem}textarea.big{min-height:6rem}.btn.big,button.big{display:block;text-align:center;margin:.5rem 0}.step{font-size:.9rem;color:var(--mu);margin:0 0 .5rem}.up{display:block;padding:.8rem;border:2px dashed var(--ln);border-radius:.5rem;text-align:center;margin:.4rem 0}</style>
<?php if ($err) { echo '<p class="err">' . e($err) . '</p>'; }
if (!$id): ?>
<h1>Nouveau devis</h1>
<form method="post" class="card"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="action" value="start">
<label class="f">Nom du client</label><input class="big" name="client" maxlength="120" autocomplete="off">
<label class="f">Titre du devis (facultatif)</label><input class="big" name="titre" maxlength="120" placeholder="Maison à Gémenos">
<label class="f">Contexte du chantier (facultatif)</label><textarea class="big" name="ctx" maxlength="600" rows="3" placeholder="Maison de 1975, tableau d’origine…"></textarea>
<button class="big" type="submit">Commencer</button><p class="mu">Le nom du client et le titre ne sont jamais envoyés à l’IA.</p></form>
<?php else:
    $d = $r['d']; $ps = $d['prestations'] ?? []; $np = count($ps); $v = (string)($_GET['v'] ?? 'p'); $n = (int)($_GET['n'] ?? 0);
    if (!in_array($v, ['p', 'q', 'r', 'm', 'c'], true)) { $v = 'p'; }
    if ($v === 'q' && !isset($ps[$n - 1])) { $v = 'p'; }
    $client = (string)$r['client_nom'];
    if ($v === 'p'): $k = $np + 1; ?>
<p class="step">Devis <?= e(dv_devis_numero($r)) ?><?= $client !== '' ? ' · ' . e($client) : '' ?> · <?= $np ?> prestation(s) enregistrée(s)</p>
<h1>Prestation <?= $k ?></h1>
<form method="post" enctype="multipart/form-data" class="card" id="wf" data-id="<?= $id ?>" data-ch="<?= 3 * 1024 * 1024 ?>" data-n="<?= $k ?>"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="analyse">
<label class="f">Que dois-tu faire ?</label><textarea class="big" name="txt" maxlength="400" required placeholder="Remplacer 3 prises dans le salon"></textarea>
<label class="up">📷 Prendre / ajouter des photos<input type="file" name="ph[]" accept="image/*" multiple style="display:none" id="wph"></label>
<label class="up">🎥 Ajouter une vidéo<input type="file" accept="video/mp4,video/quicktime,video/*" style="display:none" id="wvid"></label>
<div id="wlist"></div>
<p class="mu" id="wst">Photos réduites automatiquement ; vidéos jusqu’à 150 Mo.</p>
<label class="mu"><input type="checkbox" name="opt" value="1" style="width:auto"> Option facultative (hors du total)</label>
<button class="big" type="submit" id="wgo">Analyser avec l’IA</button></form>
<?php if ($np): ?><p><a class="btn g big" href="<?= e($A) ?>?id=<?= $id ?>&v=r">J’ai fini mes prestations</a></p><?php endif; ?>
<script src="wiz.js"></script>
<?php elseif ($v === 'q'): $p = $ps[$n - 1]; $qs = dv_questions_norm($p['questions'] ?? []); ?>
<p class="step">Prestation <?= $n ?></p>
<h1><?= e((string)$p['titre']) ?></h1>
<div class="card"><p class="mu"><?= e(dv_fmt_n((float)($p['heures'] ?? 0))) ?> h estimées par l’IA · matériel proposé : <?= count($p['materiel'] ?? []) ?> ligne(s). Les prix se règlent à la fin.</p></div>
<?php $mats = array_values(array_filter($p['materiel'] ?? [], static fn($m) => empty($m['client']))); ?>
<div class="card"><b>Matériel proposé</b><?php if (!$mats) { echo '<p class="mu">Aucun matériel proposé pour cette prestation (l’IA n’a rien renvoyé). Tu pourras ajouter des lignes au chiffrage détaillé.</p>'; } else { echo '<ul>'; foreach ($mats as $m) { echo '<li>' . e((string)$m['designation']) . ' × ' . e(dv_fmt_n((float)$m['qte'])) . ' ' . e((string)($m['unite'] ?? '')) . '</li>'; } echo '</ul><p class="mu">Les offres d’achat (1 livraison, 2 retraits) sont proposées après les réserves.</p>'; } ?></div>
<form method="post" class="card" id="wq"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="rep"><input type="hidden" name="n" value="<?= $n ?>">
<?php if (!$qs) { echo '<p>Aucune question : tout est clair pour cette prestation.</p>'; } else { echo '<p><b>Questions pour le client</b></p>'; }
foreach ($qs as $kq => $q) {
    echo '<label class="f">' . e($q['q']) . '</label>';
    if ($q['choix']) {
        echo '<select class="big qsel" name="qr[' . $kq . ']"><option value="">— Choisir —</option>';
        foreach ($q['choix'] as $ch) { echo '<option value="' . e($ch) . '">' . e($ch) . '</option>'; }
        echo '<option value="__autre__">Autre…</option></select>';
    }
    echo '<input class="big qaut" name="qa[' . $kq . ']" maxlength="300" placeholder="' . ($q['choix'] ? 'Autre : écris la réponse ici' : 'Réponse') . '"' . ($q['choix'] ? ' style="display:none"' : '') . '>';
} ?>
<button class="big" type="submit" name="suite" value="suite">+ Prestation suivante</button>
<button class="big g" type="submit" name="suite" value="fin">J’ai fini mes prestations</button></form>
<script src="wiz.js"></script>
<?php elseif ($v === 'r'): $rs = $d['reserves'] ?? []; ?>
<p class="step">Dernière étape avant le chiffrage</p>
<h1>Réserves</h1>
<form method="post" class="card"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="reserves">
<p class="mu">Garde seulement celles qui concernent ce chantier.</p>
<?php foreach ($rs as $kr => $x) { echo '<label style="display:flex;gap:.6rem;margin:.6rem 0"><input type="checkbox" name="on[]" value="' . $kr . '" style="width:auto"' . (!empty($x['on']) ? ' checked' : '') . '><span>' . e((string)($x['txt'] ?? '')) . '</span></label>'; } ?>
<label class="f">Ajouter une réserve (facultatif)</label><textarea class="big" name="extra" maxlength="400" rows="2"></textarea>
<button class="big" type="submit">Valider les réserves</button></form>
<?php elseif ($v === 'm'): ?>
<p class="step">Matériel</p>
<h1>Où l’acheter ?</h1>
<form method="post" class="card" id="wm" data-id="<?= $id ?>"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="materiel">
<p class="mu">Pour chaque article : 1 offre en livraison et 2 en retrait magasin ou fournisseur. Prix TTC lus sur la page du marchand, produit en stock ; rien n’est inventé.</p>
<?php $nl = 0; foreach ($ps as $i => $p) { foreach (($p['materiel'] ?? []) as $j => $m) {
    if (!empty($m['client'])) { continue; } $nl++;
    echo '<div class="card" data-i="' . $i . '" data-j="' . $j . '"' . (empty($m['offres_faites']) ? ' data-todo="1"' : '') . '><b>' . e((string)$m['designation']) . '</b> <span class="mu">× ' . e(dv_fmt_n((float)$m['qte'])) . ' ' . e((string)($m['unite'] ?? '')) . '</span>';
    if (empty($m['offres_faites'])) { echo '<p class="mu offst">Recherche des offres en attente…</p>'; }
    elseif (empty($m['offres'])) { echo '<p class="err">Aucune offre vérifiée automatiquement. Compare chez un marchand, puis saisis le prix TTC (rien n’est inventé).</p><p>'; foreach (dv_offres_liens((string)$m['designation']) as $nomL => $urlL) { echo '<a class="g" style="display:inline-block;margin:.2rem" href="' . e($urlL) . '" target="_blank" rel="noopener noreferrer">' . e($nomL) . '</a> '; } echo '</p><label>Prix unitaire TTC (€)<input type="text" inputmode="decimal" name="px[' . $i . '][' . $j . ']" value="' . (isset($m['pu']) ? e(dv_fmt_n((float)$m['pu'])) : '') . '" placeholder="ex. 12,50"></label>'; }
    else {
        $best = 0; foreach ($m['offres'] as $k => $o) { if ($o['prix'] < $m['offres'][$best]['prix']) { $best = $k; } }
        foreach ($m['offres'] as $k => $o) {
            echo '<label style="display:flex;gap:.6rem;margin:.5rem 0;align-items:center"><input type="radio" name="ch[' . $i . '][' . $j . ']" value="' . $k . '" style="width:auto"' . ($k === $best ? ' checked' : '') . '><span><b>' . ($o['type'] === 'livraison' ? 'Livraison' : 'Retrait') . '</b> · ' . e((string)$o['enseigne']) . ' · <b>' . e(dv_fmt_eur((float)$o['prix'])) . '</b> TTC<br><a href="' . e((string)$o['url']) . '" target="_blank" rel="noopener noreferrer">' . e(mb_substr((string)$o['nom'], 0, 70)) . '</a></span></label>';
        }
    }
    echo '</div>';
} }
if (!$nl) { echo '<p class="mu">Aucune ligne de matériel à acheter : passe au chiffrage.</p>'; } ?>
<p class="mu" id="wmst"></p>
<button class="big" type="submit" id="wmgo">Valider le matériel</button></form>
<script src="wiz.js"></script>
<?php else: $c = dv_calc_devis($d, dv_profil($aid)); ?>
<p class="step">Presque fini</p>
<h1>Chiffrage</h1>
<div class="card"><p>Total estimé : <b><?= e(dv_fmt_eur($c['total'])) ?></b> · acompte <?= e(dv_fmt_eur($c['acompte'])) ?></p>
<?php if ($c['sans_prix']) { echo '<p class="err">' . (int)$c['sans_prix'] . ' ligne(s) de matériel sans prix : le total est incomplet.</p>'; } ?>
<p class="mu">Le chiffrage détaillé te laisse régler heures, prix d’achat du matériel (avec lien vérifié), marge et acompte avant de générer le devis.</p></div>
<a class="btn big" href="editeur.php?id=<?= $id ?>&mode=expert">Faire le chiffrage détaillé</a>
<a class="btn g big" href="apercu.php?id=<?= $id ?>">Générer le devis maintenant</a>
<a class="btn g big" href="medias.php?id=<?= $id ?>">Photos et vidéos du devis</a>
<?php endif; endif; adm_foot();
