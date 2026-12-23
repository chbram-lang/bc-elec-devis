<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
$aid = dv_artisan_id();
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (csrf_ok()) {
            $n = (int)($_POST['logo'] ?? 0);
            if ($n >= 1 && $n <= 10) {
                $st = dv_db()->prepare('SELECT 1 FROM profils WHERE artisan_id = ?'); $st->execute([$aid]);
                if ($st->fetch()) { dv_db()->prepare('UPDATE profils SET logo_choix = ? WHERE artisan_id = ?')->execute([$n, $aid]); }
                else { dv_db()->prepare('INSERT INTO profils (artisan_id, logo_choix, updated_at) VALUES (?,?,?)')->execute([$aid, $n, date('c')]); }
                dv_flash('Logo choisi.');
            }
        }
        header('Location: /gestion-bc/devis-app/logos.php', true, 303); exit;
    }
    $st = dv_db()->prepare('SELECT raison, logo_choix FROM profils WHERE artisan_id = ?'); $st->execute([$aid]);
    $p = $st->fetch() ?: [];
} catch (Throwable $t) { dv_fail($t); }
dv_head('Logo'); ?>
<h1>Choisis ton logo</h1>
<div class="card">
<?php if (empty($p['raison'])) { echo '<p class="card new">Renseigne le nom de l’entreprise dans le profil : les initiales du logo en dépendent.</p>'; } ?>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
<div style="display:grid;grid-template-columns:repeat(2,1fr);gap:.8rem">
<?php for ($i = 1; $i <= 10; $i++): $sel = ((int)($p['logo_choix'] ?? 0) === $i); ?>
<label style="border:3px solid <?= $sel ? '#f2c230' : '#d9d8d0' ?>;border-radius:.7rem;padding:.6rem;text-align:center;display:block">
<img src="/gestion-bc/devis-app/logo.php?n=<?= $i ?>" alt="Logo <?= $i ?>" width="96" height="96"><br>
<input type="radio" name="logo" value="<?= $i ?>"<?= $sel ? ' checked' : '' ?> style="width:auto"> Logo <?= $i ?></label>
<?php endfor; ?>
</div><p><button type="submit">Valider ce logo</button></p></form>
<p class="mu">L'envoi de ton propre logo viendra à l'étape suivante.</p></div>
<?php adm_foot();
