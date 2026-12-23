<?php
declare(strict_types=1);
// Assistant de création de devis (une prestation par écran). Fonctions pures : testées sans serveur.

// Ajoute une prestation (résultat IA ou null) au brouillon, avec ses réserves ; ajoute les réserves « électricité » dès qu'une prestation en relève.
function dv_wiz_add(array $d, string $titre, bool $option, ?array $ia): array {
    $p = dv_ia_to_presta($titre, $ia, $option);
    $n = 0; foreach (($d['prestations'] ?? []) as $x) { if (empty($x['option'])) { $n++; } }
    if (!$option) { $n++; }
    $pref = $option ? 'Option « ' . mb_substr($p['titre'], 0, 40) . ' » : ' : 'Prestation ' . $n . ' : ';
    foreach ($p['reserves_ia'] as $r) { $d['reserves'][] = ['txt' => $pref . $r, 'on' => true]; }
    unset($p['reserves_ia']);
    $d['prestations'][] = $p;
    if (dv_devis_a_elec($d)) {
        $txts = array_map(static fn($r) => (string)($r['txt'] ?? ''), $d['reserves'] ?? []);
        foreach (DV_RESERVES_ELEC as $r) { if (!in_array($r, $txts, true)) { $d['reserves'][] = ['txt' => $r, 'on' => true]; } }
    }
    return $d;
}
// Enregistre les réponses aux questions d'une prestation (liste déroulante, ou « Autre » en texte libre).
function dv_wiz_reponses(array $d, int $i, array $qr, array $qa): array {
    if (!isset($d['prestations'][$i])) { return $d; }
    $qs = dv_questions_norm($d['prestations'][$i]['questions'] ?? []);
    foreach ($qs as $k => $q) {
        $sel = (string)($qr[$k] ?? ''); $au = mb_substr(trim((string)($qa[$k] ?? '')), 0, 300);
        if ($sel !== '' && $sel !== '__autre__' && in_array($sel, $q['choix'], true)) { $qs[$k]['rep'] = $sel; $qs[$k]['autre'] = false; }
        elseif ($au !== '') { $qs[$k]['rep'] = $au; $qs[$k]['autre'] = true; }
        else { $qs[$k]['rep'] = ''; $qs[$k]['autre'] = false; }
    }
    $d['prestations'][$i]['questions'] = $qs;
    return $d;
}
// Applique le choix des réserves : $on = indices cochés ; $extra = réserve libre facultative.
function dv_wiz_reserves(array $d, array $on, string $extra): array {
    $on = array_map('intval', $on);
    foreach (($d['reserves'] ?? []) as $k => $r) { $d['reserves'][$k]['on'] = in_array($k, $on, true); }
    $extra = mb_substr(trim($extra), 0, 400);
    if ($extra !== '') { $d['reserves'][] = ['txt' => $extra, 'on' => true]; }
    return $d;
}
// Enregistre une photo envoyée par l'assistant (contrôle du vrai type du fichier). Renvoie '' si OK, sinon le message d'erreur.
function dv_wiz_photo(int $devisId, int $aid, string $tmp, int $size, string $legende): string {
    if ($size > 7 * 1024 * 1024) { return 'Photo trop lourde (7 Mo maximum).'; }
    if (!extension_loaded('fileinfo')) { return 'Contrôle du type de fichier indisponible : voir la page Santé.'; }
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!isset($ext[$mime])) { return 'Photos acceptées : JPG, PNG, WebP.'; }
    $n = (int)dv_db()->query('SELECT COUNT(*) FROM medias WHERE devis_id = ' . $devisId . ' AND artisan_id = ' . $aid)->fetchColumn();
    if ($n >= 30) { return 'Maximum 30 fichiers par devis.'; }
    $dir = dv_base() . '/medias-' . $aid;
    if (!dv_ensure_dir($dir)) { return 'Dossier de stockage impossible à créer.'; }
    $stored = bin2hex(random_bytes(16)) . '.' . $ext[$mime];
    if (!move_uploaded_file($tmp, $dir . '/' . $stored)) { return 'Enregistrement impossible.'; }
    dv_db()->prepare('INSERT INTO medias (devis_id, artisan_id, stored_name, mime, size, legende, created_at) VALUES (?,?,?,?,?,?,?)')
        ->execute([$devisId, $aid, $stored, $mime, $size, mb_substr($legende, 0, 120), date('c')]);
    return '';
}
