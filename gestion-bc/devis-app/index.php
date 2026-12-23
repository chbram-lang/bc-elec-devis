<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
dv_head('Devis IA');
?>
<h1>Devis IA</h1>
<?php $st = dv_db()->prepare('SELECT id, titre, client_nom, statut, created_at FROM devis WHERE artisan_id = ? ORDER BY id DESC LIMIT 100'); $st->execute([dv_artisan_id()]); $lst = $st->fetchAll(); ?>
<div class="card"><p><a class="btn" href="/gestion-bc/devis-app/assistant.php">Nouveau devis</a></p>
<?php if (!$lst) { echo '<p class="mu">Aucun devis pour le moment.</p>'; } foreach ($lst as $q) { echo '<p><a href="/gestion-bc/devis-app/editeur.php?id=' . (int)$q['id'] . '">' . e(dv_devis_numero($q)) . ' · ' . e((string)$q['titre']) . '</a> <span class="mu">' . e((string)$q['client_nom']) . ' · ' . e((string)$q['statut']) . '</span></p>'; } ?>
<p class="mu">Les données sont rangées hors du dossier public du site.</p></div>
<div class="card"><a class="btn" href="/gestion-bc/devis-app/profil.php">Mon profil</a> <a class="btn g" href="/gestion-bc/devis-app/logos.php">Mon logo</a> <a class="btn g" href="/gestion-bc/devis-app/documents.php">Mes documents</a> <a class="btn g" href="/gestion-bc/devis-app/sante.php">Santé de l'hébergement</a></div>
<?php adm_foot();
