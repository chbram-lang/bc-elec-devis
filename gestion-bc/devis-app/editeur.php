<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
// Éditeur du brouillon : mode simple (jours + forfait matériel) ou expert (lignes de matériel). Les prix sont toujours calculés par le code.
$aid = dv_artisan_id();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$r = dv_devis_load($id, $aid);
if (!$r) { http_response_code(404); dv_head('Devis introuvable'); echo '<div class="card"><p class="err">Devis introuvable.</p></div>'; adm_foot(); exit; }
$mode = (($_GET['mode'] ?? $_POST['mode'] ?? 'simple') === 'expert') ? 'expert' : 'simple';
$prof = dv_profil($aid);
$d = $r['d']; $err = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok()) { $err = 'Session expirée, rechargez la page.'; }
    else {
        $titre = mb_substr(trim((string)($_POST['titre'] ?? '')), 0, 120);
        $client = mb_substr(trim((string)($_POST['client'] ?? '')), 0, 120);
        $new = dv_form_to_data($_POST, $d);
        if (!empty($_POST['verif']) && preg_match('/^(\d+):(\d+)$/', (string)$_POST['verif'], $mm)) {
            $vu = trim((string)($_POST['p'][(int)$mm[1]]['m'][(int)$mm[2]]['url'] ?? ''));
            dv_flash($vu === '' ? 'Colle d’abord l’adresse de la page produit.' : dv_prod_appliquer($new, $vu));
        }
        dv_devis_update($id, $aid, $titre !== '' ? $titre : (string)$r['titre'], $client, $new);
        if (empty($_POST['verif'])) { dv_flash('Devis enregistré.'); }
        $to = !empty($_POST['apercu']) ? 'apercu.php?id=' . $id : 'editeur.php?id=' . $id . '&mode=' . $mode;
        header('Location: /gestion-bc/devis-app/' . $to, true, 303); exit;
    }
}
$c = dv_calc_devis($d, $prof);
dv_head('Devis ' . dv_devis_numero($r)); ?>
<h1>Devis <?= e(dv_devis_numero($r)) ?></h1>
<p class="bar"><a class="btn<?= $mode === 'simple' ? '' : ' g' ?>" href="?id=<?= $id ?>&mode=simple">Simple</a><a class="btn<?= $mode === 'expert' ? '' : ' g' ?>" href="?id=<?= $id ?>&mode=expert">Expert</a><a class="btn g" href="medias.php?id=<?= $id ?>">Photos / vidéos</a><a class="btn g" href="apercu.php?id=<?= $id ?>">Aperçu</a></p>
<?php if ($err) { echo '<p class="err">' . e($err) . '</p>'; } ?>
<div class="card"><b id="t-tot">Total : <?= e(dv_fmt_eur($c['total'])) ?></b> · <span id="t-acp">acompte <?= e(dv_fmt_eur($c['acompte'])) ?><?= $c['acompte_releve'] ? ' (relevé pour couvrir le matériel)' : '' ?></span> · <span id="t-sld">solde <?= e(dv_fmt_eur($c['solde'])) ?></span><br>
<span class="mu" id="t-det"><?= e(dv_fmt_n(round($c['jours'] * DV_HEURES_JOUR, 2))) ?> h (<?= e(dv_fmt_n($c['jours'])) ?> j) × <?= e(dv_fmt_n((float)$prof['taux_jour'])) ?> € par jour · matériel acheté <?= e(dv_fmt_eur($c['materiel'])) ?></span><span class="mu"> · le total se met à jour dès que tu modifies un montant</span>
<?php if ($c['sans_prix']) { echo '<p class="err">' . (int)$c['sans_prix'] . ' ligne(s) de matériel sans prix : le total est incomplet.</p>'; } ?></div>
<form method="post" id="ed" data-taux="<?= e((string)(float)$prof['taux_jour']) ?>" data-dep-mode="<?= e((string)($prof['deplacement_mode'] ?? 'offert')) ?>" data-dep-tarif="<?= e((string)(float)($prof['deplacement_tarif'] ?? 0)) ?>"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="mode" value="<?= e($mode) ?>">
<div class="card"><label class="f">Titre</label><input name="titre" value="<?= e((string)$r['titre']) ?>" maxlength="120">
<label class="f">Client</label><input name="client" value="<?= e((string)$r['client_nom']) ?>" maxlength="120" autocomplete="off">
<label class="f">Marge sur le matériel (%)</label><input name="marge" inputmode="decimal" value="<?= e(dv_fmt_n((float)($d['marge'] ?? 0))) ?>">
<label class="f">Acompte (%)</label><input name="acompte_pct" inputmode="decimal" value="<?= e(dv_fmt_n((float)($d['acompte_pct'] ?? 50))) ?>"></div>
<?php foreach ($d['prestations'] as $i => $p): $k = $c['lignes']; $cp = dv_calc_presta($p, (float)$prof['taux_jour'], (float)($d['marge'] ?? 0)); ?>
<div class="card" data-p="<?= $i ?>"><input type="hidden" name="p[<?= $i ?>][src]" value="<?= $i ?>">
<label class="f">Prestation <?= $i + 1 ?></label><input name="p[<?= $i ?>][titre]" value="<?= e((string)$p['titre']) ?>" maxlength="200">
<?php $hh = isset($p['heures']) ? (float)$p['heures'] : round((float)$p['jours'] * DV_HEURES_JOUR, 2); ?>
<label class="f">Heures de travail (7 h = 1 jour)</label><input name="p[<?= $i ?>][heures]" inputmode="decimal" value="<?= e(dv_fmt_n($hh)) ?>">
<?php if (!empty($p['etapes'])) { $ee = []; foreach ($p['etapes'] as $x) { $ee[] = e((string)$x['tache']) . ' ' . e(dv_fmt_n((float)$x['heures'])) . ' h'; } echo '<p class="mu">Étapes estimées par l’IA : ' . implode(' · ', $ee) . '. Corrige le total d’heures ci-dessus si besoin.</p>'; } ?>
<?php if ($mode === 'simple'): ?>
<label class="f">Matériel acheté TTC (forfait)<?= !empty($p['materiel']) ? ' — ' . count($p['materiel']) . ' ligne(s) détaillée(s) en mode expert' : '' ?></label><input name="p[<?= $i ?>][forfait]" inputmode="decimal" value="<?= e(dv_fmt_n((float)($p['forfait'] ?? 0))) ?>">
<?php foreach ($p['materiel'] ?? [] as $j => $m): ?><input type="hidden" name="p[<?= $i ?>][m][<?= $j ?>][designation]" value="<?= e((string)$m['designation']) ?>"><input type="hidden" name="p[<?= $i ?>][m][<?= $j ?>][qte]" value="<?= e(dv_fmt_n((float)$m['qte'])) ?>"><input type="hidden" name="p[<?= $i ?>][m][<?= $j ?>][unite]" value="<?= e((string)($m['unite'] ?? '')) ?>"><input type="hidden" name="p[<?= $i ?>][m][<?= $j ?>][pu]" value="<?= isset($m['pu']) ? e(dv_fmt_n((float)$m['pu'])) : '' ?>"><?php if (!empty($m['client'])) { echo '<input type="hidden" name="p[' . $i . '][m][' . $j . '][client]" value="1">'; } ?><?php endforeach; ?>
<?php else: ?>
<label class="f">Matériel (prix unitaire d’achat TTC)</label>
<?php foreach ($p['materiel'] ?? [] as $j => $m): ?><div class="mu"><input name="p[<?= $i ?>][m][<?= $j ?>][designation]" value="<?= e((string)$m['designation']) ?>"><input name="p[<?= $i ?>][m][<?= $j ?>][qte]" inputmode="decimal" value="<?= e(dv_fmt_n((float)$m['qte'])) ?>" placeholder="Qté"><input name="p[<?= $i ?>][m][<?= $j ?>][unite]" value="<?= e((string)($m['unite'] ?? '')) ?>" placeholder="Unité"><input name="p[<?= $i ?>][m][<?= $j ?>][pu]" inputmode="decimal" value="<?= isset($m['pu']) ? e(dv_fmt_n((float)$m['pu'])) : '' ?>" placeholder="PU TTC">
<label><input type="checkbox" name="p[<?= $i ?>][m][<?= $j ?>][client]" value="1" style="width:auto"<?= !empty($m['client']) ? ' checked' : '' ?>> Fourni par le client</label> <label><input type="checkbox" name="p[<?= $i ?>][m][<?= $j ?>][suppr]" value="1" style="width:auto"> Supprimer</label>
<?php $pu = (string)($m['url'] ?? ''); $pv = $pu !== '' ? ($d['produits'][dv_prod_cle($pu)] ?? null) : null; ?>
<div><input name="p[<?= $i ?>][m][<?= $j ?>][url]" value="<?= e($pu) ?>" placeholder="Adresse de la page produit (https://…)" inputmode="url" maxlength="500"> <button type="submit" name="verif" value="<?= $i ?>:<?= $j ?>" class="g">Vérifier le lien</button>
<?php if ($pv && !empty($pv['ok'])): ?><span class="ok">✓ Vérifié le <?= e(date('d/m/Y H:i', (int)strtotime((string)$pv['date']))) ?> : <?= e(dv_fmt_eur((float)$pv['prix'])) ?> TTC, en stock (<?= e((string)$pv['host']) ?>)</span><?php if (!empty($pv['img'])): ?> <img src="miniature.php?h=<?= e((string)$pv['img']) ?>" alt="" style="height:3rem;vertical-align:middle"><?php endif; ?>
<?php elseif ($pv): ?><span class="err"><?= e((string)$pv['err']) ?></span><?php endif; ?>
<br><span class="mu">Chercher : <?php foreach (dv_prod_recherches((string)$m['designation']) as $fn => $fu) { echo '<a href="' . e($fu) . '" target="_blank" rel="noopener noreferrer">' . e($fn) . '</a> '; } ?></span></div></div><?php endforeach; ?>
<?php $n = count($p['materiel'] ?? []); ?><div class="mu"><input name="p[<?= $i ?>][m][<?= $n ?>][designation]" placeholder="Nouvelle ligne : désignation"><input name="p[<?= $i ?>][m][<?= $n ?>][qte]" inputmode="decimal" placeholder="Qté"><input name="p[<?= $i ?>][m][<?= $n ?>][unite]" placeholder="Unité"><input name="p[<?= $i ?>][m][<?= $n ?>][pu]" inputmode="decimal" placeholder="PU TTC"></div>
<label class="f">Forfait matériel supplémentaire TTC</label><input name="p[<?= $i ?>][forfait]" inputmode="decimal" value="<?= e(dv_fmt_n((float)($p['forfait'] ?? 0))) ?>">
<?php endif; ?>
<label><input type="checkbox" name="p[<?= $i ?>][option]" value="1" style="width:auto"<?= !empty($p['option']) ? ' checked' : '' ?>> Option facultative (prix estimatif, hors total)</label><br>
<label><input type="checkbox" name="p[<?= $i ?>][offert]" value="1" style="width:auto"<?= !empty($p['offert']) ? ' checked' : '' ?>> Offerte (prix barré, « Offert »)</label>
<label class="f">Valeur de la prestation offerte (€)</label><input name="p[<?= $i ?>][valeur_offerte]" inputmode="decimal" value="<?= e(dv_fmt_n((float)($p['valeur_offerte'] ?? 0))) ?>">
<p class="mu">Prix : <b class="px"><?= e(dv_fmt_eur($cp['prix'])) ?></b> (main d’œuvre <span class="mo"><?= e(dv_fmt_eur($cp['mo'])) ?></span> + matériel <span class="mt"><?= e(dv_fmt_eur($cp['materiel'])) ?></span>)</p>
<?php if (!empty($p['hypotheses'])) { echo '<p class="mu"><b>Hypothèses :</b> ' . e(implode(' · ', $p['hypotheses'])) . '</p>'; }
      $qs = dv_questions_norm($p['questions'] ?? []);
      if ($qs) { echo '<div class="qcl"><b>Questions pour le client</b> <span class="mu">(choisis la réponse, ou « Autre » pour l’écrire)</span>';
        foreach ($qs as $k => $q) {
            echo '<label class="f">' . e($q['q']) . '</label>';
            $horsliste = $q['rep'] !== '' && !in_array($q['rep'], $q['choix'], true);
            if ($q['choix']) {
                echo '<select name="p[' . $i . '][qr][' . $k . ']" class="qsel"><option value="">— Choisir —</option>';
                foreach ($q['choix'] as $ch) { echo '<option value="' . e($ch) . '"' . ($q['rep'] === $ch ? ' selected' : '') . '>' . e($ch) . '</option>'; }
                echo '<option value="__autre__"' . ($horsliste ? ' selected' : '') . '>Autre…</option></select> ';
            }
            echo '<input name="p[' . $i . '][qa][' . $k . ']" class="qaut" value="' . e($horsliste ? $q['rep'] : '') . '" maxlength="300" placeholder="' . ($q['choix'] ? 'Autre : écris la réponse ici' : 'Réponse') . '">';
        }
        echo '</div>'; } ?>
<label class="mu"><input type="checkbox" name="p[<?= $i ?>][suppr]" value="1" style="width:auto"> Supprimer cette prestation</label></div>
<?php endforeach; ?>
<div class="card"><b>Réserves</b>
<?php foreach ($d['reserves'] ?? [] as $k => $rv): ?><div><label><input type="checkbox" name="ron[<?= $k ?>]" value="1" style="width:auto"<?= !empty($rv['on']) ? ' checked' : '' ?>> <input name="r[<?= $k ?>]" value="<?= e((string)$rv['txt']) ?>"></label></div><?php endforeach; ?>
<label class="f">Ajouter des réserves (une par ligne)</label><textarea name="new_reserves" rows="2"></textarea></div>
<p><button type="submit">Enregistrer</button> <button type="submit" name="apercu" value="1">Enregistrer et voir l’aperçu</button></p></form>
<script src="editeur.js"></script>
<?php adm_foot();
