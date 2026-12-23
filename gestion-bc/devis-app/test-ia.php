<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
// Test de DeepSeek sur le devis anonymisé de Redha. Un essai par clic (limite de durée de l'hébergement).
$cfgFile = dv_base() . '/config-ia.php';
$cfg = is_file($cfgFile) ? include $cfgFile : [];
$prompt = (string)@file_get_contents(__DIR__ . '/prompt-redha.txt');
$res = null; $err = '';
if (empty($cfg['api_key'])) { $err = 'Aucune clé enregistrée : va d’abord sur la page Clé IA.'; }
elseif ($prompt === '') { $err = 'Fichier prompt-redha.txt manquant.'; }
elseif (preg_match('/[\w.+-]+@[\w-]+\.[\w.]+|\b0[1-9]([ .]?\d{2}){4}\b|\bIBAN\b|\bFR\d{2}\s?\d{4}/i', $prompt)) { $err = 'Donnée personnelle détectée dans le texte : envoi bloqué.'; }
elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok()) { $err = 'Session expirée, rechargez la page.'; }
    elseif (!extension_loaded('curl')) { $err = 'curl absent sur le serveur.'; }
    else {
        @set_time_limit(280);
        $think = ($_POST['think'] ?? '') === '1';
        $body = ['model' => (string)($cfg['model'] ?? 'deepseek-flash'), 'messages' => [['role' => 'user', 'content' => $prompt]], 'stream' => false];
        $body['thinking'] = ['type' => $think ? 'enabled' : 'disabled'];
        $t0 = microtime(true);
        $ch = curl_init(rtrim((string)($cfg['base'] ?? 'https://api.deepseek.com'), '/') . '/chat/completions');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 270, CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $cfg['api_key']],
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE)]);
        $raw = (string)curl_exec($ch); $ce = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $j = json_decode($raw, true);
        $res = ['code' => $code, 'sec' => round(microtime(true) - $t0, 1), 'err' => $ce, 'think' => $think,
                'txt' => (string)($j['choices'][0]['message']['content'] ?? ''), 'in' => $j['usage']['prompt_tokens'] ?? '?', 'out' => $j['usage']['completion_tokens'] ?? '?',
                'raw' => substr($raw, 0, 500)];
        if ($res['txt'] !== '') {
            $d = dv_base() . '/resultats'; if (dv_ensure_dir($d)) { @file_put_contents($d . '/' . date('Ymd-His') . '.txt', $res['txt']); }
        }
    }
}
dv_head('Test IA'); ?>
<h1>Test DeepSeek sur le devis de Redha</h1>
<div class="card"><p class="mu">Le texte envoyé est anonymisé (aucun nom, adresse, e-mail ni téléphone). Un essai par clic.</p>
<?php if ($err) { echo '<p class="err">' . e($err) . '</p>'; } ?>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
<label class="f"><input type="checkbox" name="think" value="1" style="width:auto"> Raisonnement approfondi (plus lent)</label>
<p><button type="submit">Lancer un essai</button></p></form></div>
<?php if ($res): ?><div class="card"><p><b>HTTP <?= (int)$res['code'] ?></b> · <?= e((string)$res['sec']) ?> s · tokens entrée <?= e((string)$res['in']) ?> / sortie <?= e((string)$res['out']) ?><?= $res['think'] ? ' · raisonnement activé' : '' ?></p>
<?php if ($res['err']) { echo '<p class="err">Erreur réseau : ' . e($res['err']) . '</p>'; }
if ($res['txt'] !== '') { echo '<p><button type="button" id="copier">Copier la réponse</button></p>'; }
echo '<pre id="res" style="white-space:pre-wrap">' . e($res['txt'] !== '' ? $res['txt'] : $res['raw']) . '</pre>'; ?></div><script src="/gestion-bc/devis-app/copier.js"></script><?php endif;
adm_foot();
