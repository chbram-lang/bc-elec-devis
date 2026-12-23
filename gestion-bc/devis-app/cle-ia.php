<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
// Clé API DeepSeek : saisie ici, stockée hors du site public (bc-data/devis/config-ia.php), jamais réaffichée.
$file = dv_base() . '/config-ia.php';
$msg = ''; $err = '';
function dv_ia_load(string $f): array { if (!is_file($f)) { return []; } $c = include $f; return is_array($c) ? $c : []; }
function dv_ia_ping(string $key): array {
    $ch = curl_init('https://api.deepseek.com/models');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Accept: application/json']]);
    $body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $er = curl_error($ch); curl_close($ch);
    return [$code, $er, $body];
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok()) { $err = 'Session expirée, rechargez la page.'; }
    else {
        $act = (string)($_POST['act'] ?? '');
        if ($act === 'save') {
            $k = trim((string)($_POST['cle'] ?? ''));
            if (!preg_match('/^sk-[A-Za-z0-9_\-]{16,200}$/', $k)) { $err = 'Cette clé n’a pas le bon format (elle commence par sk-).'; }
            elseif (!dv_ensure_dir(dv_base())) { $err = 'Dossier de données impossible à créer.'; }
            else {
                $php = "<?php\nreturn " . var_export(['provider' => 'deepseek', 'base' => 'https://api.deepseek.com', 'model' => 'deepseek-flash', 'api_key' => $k], true) . ";\n";
                if (@file_put_contents($file, $php, LOCK_EX) === false) { $err = 'Enregistrement impossible sur le serveur.'; }
                else { @chmod($file, 0600); $msg = 'Clé enregistrée. Lance maintenant la vérification.'; }
            }
        } elseif ($act === 'check') {
            $c = dv_ia_load($file);
            if (empty($c['api_key'])) { $err = 'Aucune clé enregistrée.'; }
            elseif (!extension_loaded('curl')) { $err = 'curl absent sur le serveur.'; }
            else {
                [$code, $er, $body] = dv_ia_ping((string)$c['api_key']);
                if ($code === 200) { $msg = 'La clé fonctionne : DeepSeek répond.'; }
                elseif ($code === 401) { $err = 'DeepSeek refuse la clé (401) : elle est fausse ou désactivée.'; }
                elseif ($code === 0) { $err = 'Le serveur n’atteint pas DeepSeek : ' . ($er ?: 'connexion bloquée') . '.'; }
                else { $err = 'Réponse inattendue de DeepSeek (code ' . $code . ').'; }
            }
        } elseif ($act === 'delete') {
            @unlink($file); $msg = 'Clé supprimée.';
        }
    }
}
$has = !empty(dv_ia_load($file)['api_key']);
dv_head('Clé IA'); ?>
<h1>Clé API DeepSeek</h1>
<div class="card">
<?php if ($msg) { echo '<p class="ok">' . e($msg) . '</p>'; } if ($err) { echo '<p class="err">' . e($err) . '</p>'; } ?>
<p>État : <b><?= $has ? 'clé enregistrée' : 'aucune clé' ?></b>. La clé n'est jamais réaffichée.</p>
<form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="act" value="save">
<label class="f">Colle ta clé (commence par sk-)</label>
<input type="password" name="cle" autocomplete="off" autocapitalize="off" spellcheck="false" required>
<p><button type="submit">Enregistrer</button></p></form>
<?php if ($has): ?>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="act" value="check"><p><button type="submit">Vérifier que la clé fonctionne</button></p></form>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="act" value="delete"><p><button class="d" type="submit">Supprimer la clé</button></p></form>
<?php endif; ?></div>
<?php adm_foot();
