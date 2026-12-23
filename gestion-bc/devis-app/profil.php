<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
$aid = dv_artisan_id();
$err = []; $warn = [];
try {
    $st = dv_db()->prepare('SELECT * FROM profils WHERE artisan_id = ?'); $st->execute([$aid]);
    $p = $st->fetch() ?: [];
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok()) { $err[] = 'Session expirée, rechargez la page.'; }
        else {
            $raison = trim((string)($_POST['raison'] ?? ''));
            $ss = trim((string)($_POST['siren_siret'] ?? ''));
            $taux = dv_parse_money((string)($_POST['taux_jour'] ?? ''));
            $mode = (($_POST['deplacement_mode'] ?? '') === 'facture') ? 'facture' : 'offert';
            $tarif = dv_parse_money((string)($_POST['deplacement_tarif'] ?? '0')) ?? 0.0;
            $anom = trim((string)($_POST['assurance_nom'] ?? ''));
            $araw = trim((string)($_POST['assurance_expire'] ?? ''));
            $aexp = dv_parse_date($araw);
            if (mb_strlen($raison) > 120 || mb_strlen($anom) > 120) { $err[] = 'Texte trop long.'; }
            if ($taux === null) { $err[] = 'Taux journalier : nombre attendu.'; }
            $digits = '';
            if ($ss !== '') {
                $pp = dv_parse_siren_siret($ss);
                if (!$pp) { $err[] = 'SIREN (9 chiffres) ou SIRET (14 chiffres) attendu.'; }
                else { $digits = $pp['digits']; if ($pp['warn']) { $warn[] = $pp['warn']; } }
            }
            if ($araw !== '' && !$aexp) { $err[] = 'Date de fin de l’assurance : format AAAA-MM-JJ.'; }
            if (!$err) {
                $vals = [$raison, $digits, $taux, $mode, $tarif, $anom, $aexp, date('c'), $aid];
                if ($p) { dv_db()->prepare('UPDATE profils SET raison=?, siren_siret=?, taux_jour=?, deplacement_mode=?, deplacement_tarif=?, assurance_nom=?, assurance_expire=?, updated_at=? WHERE artisan_id=?')->execute($vals); }
                else { dv_db()->prepare('INSERT INTO profils (raison, siren_siret, taux_jour, deplacement_mode, deplacement_tarif, assurance_nom, assurance_expire, updated_at, artisan_id) VALUES (?,?,?,?,?,?,?,?,?)')->execute($vals); }
                dv_flash('Profil enregistré.' . ($warn ? ' Attention : ' . implode(' ', $warn) : ''));
                header('Location: /gestion-bc/devis-app/profil.php', true, 303); exit;
            }
            $p = array_merge($p, ['raison' => $raison, 'siren_siret' => $ss, 'taux_jour' => (string)($_POST['taux_jour'] ?? ''), 'deplacement_mode' => $mode,
                'deplacement_tarif' => (string)($_POST['deplacement_tarif'] ?? ''), 'assurance_nom' => $anom, 'assurance_expire' => $araw]);
        }
    }
} catch (Throwable $t) { dv_fail($t); }
$v = fn(string $k): string => e((string)($p[$k] ?? ''));
dv_head('Profil'); ?>
<h1>Profil de l'artisan</h1>
<div class="card">
<?php foreach ($err as $x) { echo '<p class="err">' . e($x) . '</p>'; }
if (dv_is_expired($p['assurance_expire'] ?? null)) { echo '<p class="card new">Ton assurance est expirée. Rien n’est bloqué, mais pense à la mettre à jour avant d’envoyer un devis.</p>'; } ?>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
<label class="f">Nom de l'entreprise</label><input name="raison" value="<?= $v('raison') ?>" maxlength="120">
<label class="f">SIREN ou SIRET</label><input name="siren_siret" inputmode="numeric" value="<?= $v('siren_siret') ?>">
<label class="f">Taux journalier (journée de 7 h, en €)</label><input name="taux_jour" inputmode="decimal" value="<?= $v('taux_jour') ?>" required>
<label class="f">Déplacement</label>
<select name="deplacement_mode"><option value="offert"<?= (($p['deplacement_mode'] ?? 'offert') === 'offert') ? ' selected' : '' ?>>Offert</option><option value="facture"<?= (($p['deplacement_mode'] ?? '') === 'facture') ? ' selected' : '' ?>>Facturé</option></select>
<label class="f">Tarif du déplacement par jour travaillé (€)</label><input name="deplacement_tarif" inputmode="decimal" value="<?= $v('deplacement_tarif') ?>">
<label class="f">Assurance (nom de l'assureur)</label><input name="assurance_nom" value="<?= $v('assurance_nom') ?>" maxlength="120">
<label class="f">Assurance valable jusqu'au (AAAA-MM-JJ)</label><input name="assurance_expire" value="<?= $v('assurance_expire') ?>" placeholder="2027-12-31">
<p><button type="submit">Enregistrer</button></p></form></div>
<?php adm_foot();
