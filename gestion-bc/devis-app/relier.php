<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
require __DIR__ . '/_dv_appli.php';
// Relie l'appli Android à cet espace : code à usage unique, à recopier dans l'appli.
$code = ''; $err = '';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok()) { $err = 'Session expirée, rechargez la page.'; }
        elseif (($_POST['act'] ?? '') === 'code') { $code = dv_appli_code(); }
        elseif (($_POST['act'] ?? '') === 'retirer') {
            $id = (string)($_POST['id'] ?? '');
            dv_appli_etat(static function (array &$e) use ($id) { $e['tel'] = array_values(array_filter($e['tel'], static fn($t) => $t['id'] !== $id)); });
            dv_flash('Téléphone retiré.'); header('Location: /gestion-bc/devis-app/relier.php', true, 303); exit;
        }
    }
    $tel = dv_appli_etat(static fn(array &$e) => $e['tel']);
} catch (Throwable $t) { dv_fail($t); }
dv_head('Téléphone'); ?>
<h1>Relier l’appli du téléphone</h1>
<div class="card"><?php if ($err) { echo '<p class="err">' . e($err) . '</p>'; } ?>
<?php if ($code !== ''): ?><p>Recopie ce code dans l’appli :</p><p style="font-size:2.2rem;font-weight:700;letter-spacing:.1em;margin:.3rem 0" id="code"><?= e(substr($code, 0, 4) . ' ' . substr($code, 4)) ?></p>
<p class="mu">Il marche une seule fois, pendant <?= DV_APPLI_CODE_MIN ?> minutes.</p>
<?php else: ?><p>L’appli pourra demander à DeepSeek la liste du matériel. Ta clé reste sur ce site.</p><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="act" value="code"><button type="submit"<?= $code !== '' ? ' class="g"' : '' ?>><?= $code !== '' ? 'Créer un autre code' : 'Créer un code' ?></button></form></div>
<?php if ($tel): ?><div class="card"><b>Téléphones reliés</b><?php foreach ($tel as $t): ?><form method="post" class="row sp" style="margin-top:.6rem"><span>Relié le <?= e(date('d/m/Y à H:i', (int)strtotime((string)$t['le']))) ?></span>
<input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="act" value="retirer"><input type="hidden" name="id" value="<?= e((string)$t['id']) ?>"><button class="d" type="submit">Retirer</button></form><?php endforeach; ?></div><?php endif; ?>
<?php adm_foot();
