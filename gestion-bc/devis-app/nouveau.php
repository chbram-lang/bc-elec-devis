<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
// Chemin principal : titre, client, prestations en notes libres -> un appel IA par prestation -> brouillon chiffré par le code.
// Rien de personnel n'est envoyé à l'IA : ni le client, ni le titre ; seulement les prestations et un contexte technique.
$aid = dv_artisan_id();
$cfgFile = dv_base() . '/config-ia.php';
$cfg = is_file($cfgFile) ? include $cfgFile : [];
$err = ''; $titre = ''; $client = ''; $ctx = ''; $rows = array_fill(0, 8, ''); $opt = array_fill(0, 8, false);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $titre = mb_substr(trim((string)($_POST['titre'] ?? '')), 0, 120);
    $client = mb_substr(trim((string)($_POST['client'] ?? '')), 0, 120);
    $ctx = trim((string)($_POST['ctx'] ?? ''));
    $items = [];
    if (!csrf_ok()) { $err = 'Session expirée, rechargez la page.'; }
    elseif (mb_strlen($ctx) > 600) { $err = 'Contexte trop long (600 caractères max).'; }
    elseif (preg_match(DV_PII, $ctx)) { $err = 'Donnée personnelle détectée dans le contexte : envoi à l’IA bloqué.'; }
    else {
        for ($i = 0; $i < 8; $i++) {
            $txt = trim((string)($_POST['p'][$i] ?? '')); $rows[$i] = $txt; $opt[$i] = !empty($_POST['o'][$i]);
            if ($txt === '') { continue; }
            if (mb_strlen($txt) > 400) { $err = 'Prestation ' . ($i + 1) . ' trop longue (400 caractères max).'; break; }
            if (preg_match(DV_PII, $txt)) { $err = 'Donnée personnelle détectée dans la prestation ' . ($i + 1) . ' : envoi à l’IA bloqué.'; break; }
            $items[] = ['titre' => $txt, 'option' => $opt[$i]];
        }
        if (!$err && !$items) { $err = 'Saisis au moins une prestation.'; }
    }
    if (!$err) {
        try {
            $prof = dv_profil($aid); $note = '';
            $ia = [];
            if (!empty($cfg['api_key']) && extension_loaded('curl')) {
                @set_time_limit(200);
                $prompts = []; foreach ($items as $k => $it) { $prompts[$k] = dv_consigne($it['titre'], (float)$prof['taux_jour'], $ctx); }
                $ia = dv_ia_run($cfg, $prompts)['items'];
            } else { $note = ' L’IA n’est pas disponible (clé absente) : les prestations sont à compléter à la main.'; }
            $nbKo = 0;
            foreach ($items as $k => $it) { $items[$k]['data'] = $ia[$k]['data'] ?? null; if ($items[$k]['data'] === null) { $nbKo++; } }
            if ($ia && $nbKo) { $note = ' L’IA n’a pas répondu pour ' . $nbKo . ' prestation(s) : à compléter à la main.'; }
            $d = dv_brouillon($items); $d['ctx'] = $ctx;
            $id = dv_devis_insert($aid, $titre !== '' ? $titre : 'Nouveau devis', $client, $d);
            dv_flash('Brouillon créé. Renseigne le prix d’achat du matériel, puis ouvre l’aperçu.' . $note);
            header('Location: /gestion-bc/devis-app/editeur.php?id=' . $id, true, 303); exit;
        } catch (Throwable $t) { dv_fail($t); }
    }
}
dv_head('Nouveau devis'); ?>
<h1>Nouveau devis</h1>
<div class="card"><p class="mu">Écris tes prestations en quelques mots (une par ligne). L’IA propose durée, matériel, questions et réserves ; le prix est calculé par le code à ton taux journalier. Le nom du client et le titre ne sont jamais envoyés à l’IA. Pas de téléphone, d’e-mail ni d’adresse dans les prestations.</p>
<?php if ($err) { echo '<p class="err">' . e($err) . '</p>'; } ?>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
<label class="f">Titre du devis (par exemple « Maison à Gémenos »)</label><input name="titre" value="<?= e($titre) ?>" maxlength="120">
<label class="f">Nom du client</label><input name="client" value="<?= e($client) ?>" maxlength="120" autocomplete="off">
<label class="f">Contexte du chantier (facultatif, valable pour toutes les prestations)</label><textarea name="ctx" rows="3" maxlength="600"><?= e($ctx) ?></textarea>
<?php for ($i = 0; $i < 8; $i++): ?><label class="f">Prestation <?= $i + 1 ?></label><input name="p[<?= $i ?>]" value="<?= e($rows[$i]) ?>" maxlength="400">
<label class="mu"><input type="checkbox" name="o[<?= $i ?>]" value="1" style="width:auto"<?= $opt[$i] ? ' checked' : '' ?>> Option facultative (hors du total)</label><?php endfor; ?>
<p><button type="submit">Générer le brouillon</button></p></form></div>
<?php adm_foot();
