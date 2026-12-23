<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
// Aperçu imprimable A4. Le PDF se fait avec « Imprimer / Enregistrer en PDF » du navigateur : pas de génération côté serveur.
$aid = dv_artisan_id();
$r = dv_devis_load((int)($_GET['id'] ?? 0), $aid);
if (!$r) { http_response_code(404); echo 'Devis introuvable.'; exit; }
$prof = dv_profil($aid); $d = $r['d']; $c = dv_calc_devis($d, $prof);
$num = dv_devis_numero($r); $date = date('d/m/Y', (int)strtotime((string)$r['created_at']));
$raison = (string)($prof['raison'] ?? ''); $siret = (string)($prof['siren_siret'] ?? '');
$logo = !empty($prof['logo_choix']) ? '/gestion-bc/devis-app/logo.php?n=' . (int)$prof['logo_choix'] : '';
$titreDoc = 'Devis ' . ($r['client_nom'] !== '' ? $r['client_nom'] . ' ' : '') . date('Y-m-d', (int)strtotime((string)$r['created_at'])) . ' v' . (int)($d['version'] ?? 1);
header('Cache-Control: private, no-store');
?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($titreDoc) ?></title><link rel="stylesheet" href="apercu.css"></head><body>
<div class="noprint"><a href="editeur.php?id=<?= (int)$r['id'] ?>">← Modifier</a><button id="imprimer" type="button">Imprimer / Enregistrer en PDF</button></div>
<div class="page">
<div class="ent"><div><?php if ($logo) { echo '<img src="' . e($logo) . '" alt=""><br>'; } ?><b><?= e($raison) ?></b><br><?= $siret !== '' ? 'SIREN/SIRET : ' . e($siret) : '' ?></div>
<div class="cli"><b>Devis n° <?= e($num) ?></b><br>Date : <?= e($date) ?><br>Client : <?= e((string)$r['client_nom']) ?></div></div>
<h1><?= e((string)$r['titre']) ?></h1>
<table><tr><th>Prestation</th><th class="p">Prix</th></tr>
<?php foreach ($c['lignes'] as $n => $l): $p = $d['prestations'][$l['i']]; ?>
<tr><td><b><?= $n + 1 ?>. <?= e((string)$p['titre']) ?></b><?php foreach (array_slice($p['taches'] ?? [], 0, 8) as $t) { echo '<div class="sub">– ' . e((string)$t) . '</div>'; }
$mini = []; foreach (($p['materiel'] ?? []) as $m) { $pv = !empty($m['url']) ? ($d['produits'][dv_prod_cle((string)$m['url'])] ?? null) : null; if ($pv && !empty($pv['ok']) && !empty($pv['img']) && !isset($mini[$pv['img']])) { $mini[$pv['img']] = (string)$m['designation']; } }
if ($mini) { echo '<div class="mini">'; foreach (array_slice($mini, 0, 6, true) as $h => $des) { echo '<figure><img src="miniature.php?h=' . e((string)$h) . '" alt=""><figcaption>' . e($des) . '</figcaption></figure>'; } echo '</div>'; } ?></td>
<td class="p"><?php if ($l['offert']) { $v = (float)($p['valeur_offerte'] ?? 0); echo ($v > 0 ? '<span class="off">' . e(dv_fmt_eur($v)) . '</span> ' : '') . '<span class="tag">Offert</span>'; } else { echo e(dv_fmt_eur($l['prix'])); } ?></td></tr>
<?php endforeach;
if ($c['deplacement']['valeur'] > 0): ?><tr><td>Déplacement</td><td class="p"><?php if ($c['deplacement']['mode'] === 'facture') { echo e(dv_fmt_eur($c['deplacement']['prix'])); } else { echo '<span class="off">' . e(dv_fmt_eur($c['deplacement']['valeur'])) . '</span> <span class="tag">Offert</span>'; } ?></td></tr><?php endif; ?>
<tr class="tot"><td>Total</td><td class="p"><?= e(dv_fmt_eur($c['total'])) ?></td></tr></table>
<p class="petit">Coût du matériel à acquérir, à titre indicatif : <?= e(dv_fmt_eur($c['materiel'])) ?>. TVA non applicable, article 293 B du CGI.</p>
<?php if ($c['options']): ?><h2>Options facultatives (hors total)</h2><table>
<?php foreach ($c['options'] as $o): $p = $d['prestations'][$o['i']]; ?><tr><td><?= e((string)$p['titre']) ?></td><td class="p"><?= e($o['statut']) ?><?= $o['prix'] > 0 ? ' : ' . e(dv_fmt_eur($o['prix'])) : '' ?></td></tr><?php endforeach; ?></table>
<p class="petit">Les prix des options sont estimatifs : le matériel peut évoluer si vous revenez plus tard.</p><?php endif; ?>
<h2>Conditions de paiement</h2>
<p>Acompte à la validation : <b><?= e(dv_fmt_eur($c['acompte'])) ?></b> (couvre l’achat de tout le matériel). Solde à la livraison : <b><?= e(dv_fmt_eur($c['solde'])) ?></b>.</p>
<?php $pr = []; foreach (($d['prestations'] ?? []) as $p) { if (!empty($p['option'])) { continue; } foreach (dv_questions_norm($p['questions'] ?? []) as $q) { if ($q['rep'] !== '') { $pr[] = $q['q'] . ' ' . $q['rep']; } } }
if ($pr): ?><h2>Précisions retenues</h2><ul class="res"><?php foreach ($pr as $x) { echo '<li>' . e($x) . '</li>'; } ?></ul><?php endif; ?>
<?php $ph = dv_medias_liste((int)$r['id'], $aid, true); if ($ph): ?><h2>Photos du chantier</h2><div class="ph"><?php foreach ($ph as $m) { echo '<figure><img src="/gestion-bc/devis-app/media.php?id=' . (int)$m['id'] . '" alt="' . e((string)$m['legende']) . '">' . ($m['legende'] !== '' ? '<figcaption>' . e((string)$m['legende']) . '</figcaption>' : '') . '</figure>'; } ?></div><?php endif; ?>
<?php $res = array_values(array_filter($d['reserves'] ?? [], static fn($x) => !empty($x['on']))); if ($res): ?><h2>Réserves</h2><ul class="res"><?php foreach ($res as $x) { echo '<li>' . e((string)$x['txt']) . '</li>'; } ?></ul><?php endif; ?>
<p class="petit">Assurances responsabilité civile professionnelle et décennale<?= !empty($prof['assurance_nom']) ? ' : ' . e((string)$prof['assurance_nom']) : '' ?>.</p>
<p class="petit">Bon pour accord, date et signature du client :</p><p style="height:20mm"></p>
</div><script src="apercu.js"></script></body></html>
