<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
// Photos et vidéos jointes à un devis : stockées et affichées seulement (l'IA ne les lit pas). Les photos sont imprimées en fin de devis.
$aid = dv_artisan_id();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$r = dv_devis_load($id, $aid);
if (!$r) { http_response_code(404); dv_head('Devis introuvable'); echo '<div class="card"><p class="err">Devis introuvable.</p></div>'; adm_foot(); exit; }
$allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/quicktime' => 'mov'];
$max = 7 * 1024 * 1024; $maxVideo = 150 * 1024 * 1024; $CH = 3 * 1024 * 1024; $maxPar = 30; $err = '';
$ajax = ($_SERVER['HTTP_X_AJAX'] ?? '') === '1';
$videoMimes = ['video/mp4' => 'mp4', 'video/quicktime' => 'mov'];
function dv_json(array $a): never { header('Content-Type: application/json'); echo json_encode($a); exit; }
function dv_fin(int $id, bool $ajax, string $msg): never {
    dv_flash($msg);
    if ($ajax) { dv_json(['ok' => true]); }
    header('Location: /gestion-bc/devis-app/medias.php?id=' . $id, true, 303); exit;
}
try {
    $db = dv_db();
    $tooBig = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    if ($tooBig) { $err = 'Fichier trop lourd pour le serveur (7 Mo maximum). Utilise l’envoi depuis cette page (par morceaux).'; }
    elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok()) { $err = 'Session expirée, rechargez la page.'; }
        elseif (($_POST['action'] ?? '') === 'chunk' || ($_POST['action'] ?? '') === 'finish') {
            // Envoi d'une grosse vidéo par morceaux de 3 Mo (contourne la limite du serveur) ; contrôles refaits à la fin.
            $uid = (string)($_POST['uid'] ?? '');
            if (!preg_match('/^[0-9a-f]{32}$/', $uid)) { dv_json(['ok' => false, 'err' => 'Identifiant d’envoi invalide.']); }
            $tdir = dv_base() . '/tmp-' . $aid;
            if (!dv_ensure_dir($tdir)) { dv_json(['ok' => false, 'err' => 'Dossier temporaire impossible à créer.']); }
            foreach (glob($tdir . '/*.part') ?: [] as $old) { if (filemtime($old) < time() - 86400) { @unlink($old); } }
            $part = $tdir . '/' . $uid . '.part';
            if ($_POST['action'] === 'chunk') {
                $idx = (int)($_POST['idx'] ?? -1); $f = $_FILES['morceau'] ?? null;
                if (!$f || (int)$f['error'] !== UPLOAD_ERR_OK || (int)$f['size'] > $CH) { dv_json(['ok' => false, 'err' => 'Morceau reçu invalide.']); }
                if ($idx === 0) { @unlink($part); }
                if ($idx < 0 || (is_file($part) ? filesize($part) : 0) !== $idx * $CH) { dv_json(['ok' => false, 'err' => 'Morceau hors séquence : recommence l’envoi.']); }
                if ($idx * $CH + (int)$f['size'] > $maxVideo) { @unlink($part); dv_json(['ok' => false, 'err' => 'Vidéo trop lourde (150 Mo maximum).']); }
                file_put_contents($part, (string)file_get_contents((string)$f['tmp_name']), FILE_APPEND);
                dv_json(['ok' => true]);
            }
            $nb = (int)$db->query('SELECT COUNT(*) FROM medias WHERE devis_id = ' . $id . ' AND artisan_id = ' . $aid)->fetchColumn();
            if (!is_file($part)) { dv_json(['ok' => false, 'err' => 'Envoi introuvable : recommence.']); }
            $mime = extension_loaded('fileinfo') ? (string)(new finfo(FILEINFO_MIME_TYPE))->file($part) : '';
            if ($nb >= $maxPar) { @unlink($part); dv_json(['ok' => false, 'err' => 'Maximum ' . $maxPar . ' fichiers par devis.']); }
            if (!isset($videoMimes[$mime])) { @unlink($part); dv_json(['ok' => false, 'err' => 'Formats vidéo acceptés : MP4, MOV.']); }
            $dir = dv_base() . '/medias-' . $aid;
            if (!dv_ensure_dir($dir)) { dv_json(['ok' => false, 'err' => 'Dossier de stockage impossible à créer.']); }
            $stored = bin2hex(random_bytes(16)) . '.' . $videoMimes[$mime];
            $size = (int)filesize($part);
            if (!@rename($part, $dir . '/' . $stored)) { dv_json(['ok' => false, 'err' => 'Enregistrement impossible.']); }
            $db->prepare('INSERT INTO medias (devis_id, artisan_id, stored_name, mime, size, legende, created_at) VALUES (?,?,?,?,?,?,?)')
               ->execute([$id, $aid, $stored, $mime, $size, mb_substr(trim((string)($_POST['legende'] ?? '')), 0, 120), date('c')]);
            dv_fin($id, true, 'Vidéo ajoutée.');
        }
        elseif (($_POST['action'] ?? '') === 'delete') {
            $mid = (int)($_POST['mid'] ?? 0);
            $st = $db->prepare('SELECT stored_name FROM medias WHERE id = ? AND devis_id = ? AND artisan_id = ?'); $st->execute([$mid, $id, $aid]);
            if ($m = $st->fetch()) {
                @unlink(dv_base() . '/medias-' . $aid . '/' . $m['stored_name']);
                $db->prepare('DELETE FROM medias WHERE id = ? AND artisan_id = ?')->execute([$mid, $aid]);
                dv_flash('Fichier supprimé.');
            }
            header('Location: /gestion-bc/devis-app/medias.php?id=' . $id, true, 303); exit;
        } elseif (($_POST['action'] ?? '') === 'legende') {
            $db->prepare('UPDATE medias SET legende = ? WHERE id = ? AND devis_id = ? AND artisan_id = ?')
               ->execute([mb_substr(trim((string)($_POST['legende'] ?? '')), 0, 120), (int)($_POST['mid'] ?? 0), $id, $aid]);
            dv_flash('Légende enregistrée.');
            header('Location: /gestion-bc/devis-app/medias.php?id=' . $id, true, 303); exit;
        } else {
            $legende = mb_substr(trim((string)($_POST['legende'] ?? '')), 0, 120);
            $f = $_FILES['fichier'] ?? null;
            $nb = (int)$db->query('SELECT COUNT(*) FROM medias WHERE devis_id = ' . $id . ' AND artisan_id = ' . $aid)->fetchColumn();
            if (!$f || (int)$f['error'] !== UPLOAD_ERR_OK) { $err = 'Aucun fichier reçu (ou fichier trop lourd).'; }
            elseif ($nb >= $maxPar) { $err = 'Maximum ' . $maxPar . ' fichiers par devis.'; }
            elseif ((int)$f['size'] > $max) { $err = 'Fichier trop lourd (7 Mo maximum).'; }
            elseif (!extension_loaded('fileinfo')) { $err = 'Contrôle du type de fichier indisponible : voir la page Santé.'; }
            else {
                $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file((string)$f['tmp_name']);
                if (!isset($allowed[$mime])) { $err = 'Formats acceptés : JPG, PNG, WebP, MP4, MOV.'; }
                else {
                    $dir = dv_base() . '/medias-' . $aid;
                    if (!dv_ensure_dir($dir)) { $err = 'Dossier de stockage impossible à créer.'; }
                    else {
                        $stored = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                        if (!move_uploaded_file((string)$f['tmp_name'], $dir . '/' . $stored)) { $err = 'Enregistrement impossible.'; }
                        else {
                            $db->prepare('INSERT INTO medias (devis_id, artisan_id, stored_name, mime, size, legende, created_at) VALUES (?,?,?,?,?,?,?)')
                               ->execute([$id, $aid, $stored, $mime, (int)$f['size'], $legende, date('c')]);
                            dv_fin($id, $ajax, 'Fichier ajouté.');
                        }
                    }
                }
            }
        }
    }
    if ($ajax && $err !== '') { dv_json(['ok' => false, 'err' => $err]); }
    $ms = dv_medias_liste($id, $aid);
} catch (Throwable $t) { dv_fail($t); }
dv_head('Photos / vidéos'); ?>
<h1>Photos / vidéos · devis <?= e(dv_devis_numero($r)) ?></h1>
<p class="bar"><a class="btn g" href="editeur.php?id=<?= $id ?>">← Retour au devis</a><a class="btn g" href="apercu.php?id=<?= $id ?>">Aperçu</a></p>
<div class="card"><p class="mu">Servent de mémoire du chantier. L’IA ne les analyse pas : décris l’essentiel dans la légende. Les photos sont imprimées en fin de devis ; les vidéos restent seulement ici.</p>
<?php if ($err) { echo '<p class="err">' . e($err) . '</p>'; } ?></div>
<?php foreach ($ms as $m): $vid = str_starts_with((string)$m['mime'], 'video/'); $u = '/gestion-bc/devis-app/media.php?id=' . (int)$m['id']; ?>
<div class="card">
<?php if ($vid) { echo '<video src="' . e($u) . '" controls preload="metadata" style="max-width:100%"></video>'; } else { echo '<img src="' . e($u) . '" alt="' . e((string)$m['legende']) . '" style="max-width:100%">'; } ?>
<p class="mu"><?= $vid ? 'Vidéo' : 'Photo' ?> · <?= (int)round($m['size'] / 1024) ?> Ko</p>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="mid" value="<?= (int)$m['id'] ?>"><input type="hidden" name="action" value="legende">
<input name="legende" value="<?= e((string)$m['legende']) ?>" maxlength="120" placeholder="Légende"><button type="submit">Enregistrer la légende</button></form>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="mid" value="<?= (int)$m['id'] ?>"><input type="hidden" name="action" value="delete"><button class="d" type="submit">Supprimer</button></form></div>
<?php endforeach; if (!$ms) { echo '<div class="card"><p class="mu">Aucun fichier pour l’instant.</p></div>'; } ?>
<div class="card"><h2>Ajouter</h2>
<form method="post" enctype="multipart/form-data" id="mf" data-ch="<?= $CH ?>" data-max-video="<?= $maxVideo ?>"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="id" value="<?= $id ?>">
<label class="f">Légende (facultatif)</label><input name="legende" maxlength="120">
<label class="f">Photo ou vidéo (JPG, PNG, WebP, MP4, MOV)</label><input type="file" name="fichier" accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime" required>
<p><button type="submit">Ajouter</button></p><p class="mu" id="mst">Les photos sont réduites automatiquement avant l’envoi. Les vidéos (150 Mo max) partent par morceaux, sans compression : filme en qualité standard si possible.</p></form></div>
<script src="medias.js"></script>
<?php adm_foot();
