<?php
declare(strict_types=1);
require __DIR__ . '/_dv.php';
$aid = dv_artisan_id();
$types = ['rib' => 'RIB', 'decennale' => 'Décennale', 'sirene' => 'Avis Sirene', 'qualification' => 'Qualification (IRVE, RGE…)', 'autre' => 'Autre'];
$allowed = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
$max = 8 * 1024 * 1024; $err = '';
try {
    $db = dv_db();
    $tooBig = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    if ($tooBig) { $err = 'Fichier trop lourd pour le serveur (8 Mo maximum).'; }
    elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        if (!csrf_ok()) { $err = 'Session expirée, rechargez la page.'; }
        elseif (($_POST['action'] ?? '') === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $st = $db->prepare('SELECT stored_name FROM documents WHERE id = ? AND artisan_id = ?'); $st->execute([$id, $aid]);
            if ($r = $st->fetch()) {
                @unlink(dv_base() . '/docs-' . $aid . '/' . $r['stored_name']);
                $db->prepare('DELETE FROM documents WHERE id = ? AND artisan_id = ?')->execute([$id, $aid]);
                dv_flash('Document supprimé.');
            }
            header('Location: /gestion-bc/devis-app/documents.php', true, 303); exit;
        } else {
            $type = (string)($_POST['type'] ?? 'autre'); if (!isset($types[$type])) { $type = 'autre'; }
            $label = mb_substr(trim((string)($_POST['label'] ?? '')), 0, 120);
            $raw = trim((string)($_POST['expire_le'] ?? '')); $exp = dv_parse_date($raw);
            $f = $_FILES['fichier'] ?? null;
            if ($raw !== '' && !$exp) { $err = 'Date de fin de validité : format AAAA-MM-JJ.'; }
            elseif (!$f || (int)$f['error'] !== UPLOAD_ERR_OK) { $err = 'Aucun fichier reçu (ou fichier trop lourd).'; }
            elseif ((int)$f['size'] > $max) { $err = 'Fichier trop lourd (8 Mo maximum).'; }
            elseif (!extension_loaded('fileinfo')) { $err = 'Contrôle du type de fichier indisponible : voir la page Santé.'; }
            else {
                $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file((string)$f['tmp_name']);
                if (!isset($allowed[$mime])) { $err = 'Formats acceptés : PDF, JPG, PNG.'; }
                else {
                    $dir = dv_base() . '/docs-' . $aid;
                    if (!dv_ensure_dir($dir)) { $err = 'Dossier de stockage impossible à créer.'; }
                    else {
                        $stored = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                        if (!move_uploaded_file((string)$f['tmp_name'], $dir . '/' . $stored)) { $err = 'Enregistrement impossible.'; }
                        else {
                            $db->prepare('INSERT INTO documents (artisan_id, type, label, stored_name, mime, size, expire_le, created_at) VALUES (?,?,?,?,?,?,?,?)')
                               ->execute([$aid, $type, $label, $stored, $mime, (int)$f['size'], $exp, date('c')]);
                            dv_flash('Document ajouté.' . ($exp && dv_is_expired($exp) ? ' Attention : il est déjà expiré.' : ''));
                            header('Location: /gestion-bc/devis-app/documents.php', true, 303); exit;
                        }
                    }
                }
            }
        }
    }
    $st = $db->prepare('SELECT id, type, label, mime, size, expire_le FROM documents WHERE artisan_id = ? ORDER BY id DESC'); $st->execute([$aid]);
    $docs = $st->fetchAll();
} catch (Throwable $t) { dv_fail($t); }
dv_head('Documents'); ?>
<h1>Documents</h1>
<div class="card"><p class="mu">Réutilisables dans tous tes devis. Rien n'est bloqué : tu es seulement prévenu si un document est expiré.</p>
<?php if ($err) { echo '<p class="err">' . e($err) . '</p>'; } ?></div>
<?php foreach ($docs as $d): $x = dv_is_expired($d['expire_le']); ?>
<div class="card<?= $x ? ' new' : '' ?>"><b><?= e($types[$d['type']] ?? 'Autre') ?></b> <?= e((string)$d['label']) ?><br>
<span class="mu"><?= e((string)$d['mime']) ?> · <?= (int)round($d['size'] / 1024) ?> Ko<?= $d['expire_le'] ? ' · valable jusqu’au ' . e((string)$d['expire_le']) : '' ?></span>
<?php if ($x) { echo '<p class="err">Document expiré : à renouveler.</p>'; } ?>
<div class="row"><a class="btn g" href="/gestion-bc/devis-app/doc_download.php?id=<?= (int)$d['id'] ?>">Ouvrir</a>
<form method="post"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="d" type="submit">Supprimer</button></form></div></div>
<?php endforeach; if (!$docs) { echo '<div class="card"><p class="mu">Aucun document pour l’instant.</p></div>'; } ?>
<div class="card"><h2>Ajouter un document</h2>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
<label class="f">Type</label><select name="type"><?php foreach ($types as $k => $l) { echo '<option value="' . e($k) . '">' . e($l) . '</option>'; } ?></select>
<label class="f">Nom (facultatif)</label><input name="label" maxlength="120">
<label class="f">Valable jusqu'au (AAAA-MM-JJ, facultatif)</label><input name="expire_le" placeholder="2027-12-31">
<label class="f">Fichier (PDF, JPG ou PNG, 8 Mo max)</label><input type="file" name="fichier" accept="application/pdf,image/jpeg,image/png" required>
<p><button type="submit">Ajouter</button></p></form></div>
<?php adm_foot();
