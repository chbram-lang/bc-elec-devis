<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
function dv_ini(string $k): string { $v = ini_get($k); return $v === false ? 'inconnu' : (string)$v; }
$ext = ['pdo_sqlite' => 'Base de données du module (SQLite)', 'fileinfo' => 'Contrôle du type des fichiers envoyés', 'mbstring' => 'Textes accentués',
        'gd' => 'Réduction des images', 'curl' => 'Accès aux sites et à l’IA', 'openssl' => 'Connexions sécurisées', 'imap' => 'Lecture de la boîte de réponses des fournisseurs (facultatif)'];
$base = dv_base(); $write = 'non testé';
if (dv_ensure_dir($base)) {
    $t = $base . '/.test-' . bin2hex(random_bytes(4));
    $write = (@file_put_contents($t, 'ok') !== false) ? 'écriture possible' : 'écriture impossible';
    @unlink($t);
} else { $write = 'dossier impossible à créer'; }
$free = @disk_free_space($base) ?: @disk_free_space(__DIR__);
$res = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && csrf_ok() && extension_loaded('curl')) {
    $res = [];
    foreach (['https://www.legrand.fr/', 'https://www.hager.fr/', 'https://www.schneider-electric.fr/', 'https://www.leroymerlin.fr/', 'https://api.deepseek.com/', 'https://api.anthropic.com/'] as $u) {
        $ch = curl_init($u);
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; test-hebergement)']);
        $t0 = microtime(true); curl_exec($ch);
        $res[$u] = ['code' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE), 'err' => curl_error($ch), 'ms' => (int)round((microtime(true) - $t0) * 1000)];
        curl_close($ch);
    }
}
dv_head('Santé'); ?>
<h1>Santé de l'hébergement</h1>
<div class="card"><h2>PHP</h2>
<p>Version : <b><?= e(PHP_VERSION) ?></b> <?= version_compare(PHP_VERSION, '8.0.0', '>=') ? '' : '<span class="err">(8.0 minimum conseillé)</span>' ?></p>
<table class="t"><tr><th>Extension</th><th>Rôle</th><th>État</th></tr>
<?php foreach ($ext as $k => $role) { $ok = extension_loaded($k); echo '<tr><td>' . e($k) . '</td><td>' . e($role) . '</td><td>' . ($ok ? '<span class="ok">présente</span>' : '<span class="err">absente</span>') . '</td></tr>'; } ?>
</table></div>
<div class="card"><h2>Limites</h2><table class="t">
<tr><td>Taille d'un fichier envoyé</td><td><?= e(dv_ini('upload_max_filesize')) ?></td></tr>
<tr><td>Taille totale d'un envoi</td><td><?= e(dv_ini('post_max_size')) ?></td></tr>
<tr><td>Durée maximale d'un script</td><td><?= e(dv_ini('max_execution_time')) ?> s</td></tr>
<tr><td>Mémoire d'un script</td><td><?= e(dv_ini('memory_limit')) ?></td></tr>
<tr><td>Espace disque libre</td><td><?= $free ? e((string)round($free / 1048576)) . ' Mo' : 'inconnu' ?></td></tr>
<tr><td>Dossier des données (hors site public)</td><td><?= e($write) ?></td></tr></table></div>
<div class="card"><h2>Accès du serveur aux sites externes</h2>
<p class="mu">Test à lancer une fois : le serveur interroge chaque site (sans rien envoyer). Un code 200, 301 ou 403 montre que la connexion passe ; une erreur montre un blocage.</p>
<?php if ($res !== null): ?><table class="t"><tr><th>Site</th><th>Code</th><th>Délai</th></tr>
<?php foreach ($res as $u => $r) { echo '<tr><td>' . e($u) . '</td><td>' . ($r['code'] ? (int)$r['code'] : '<span class="err">' . e($r['err'] ?: 'échec') . '</span>') . '</td><td>' . (int)$r['ms'] . ' ms</td></tr>'; } ?>
</table><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><p><button type="submit"<?= extension_loaded('curl') ? '' : ' disabled' ?>>Lancer le test</button></p></form></div>
<?php adm_foot();
