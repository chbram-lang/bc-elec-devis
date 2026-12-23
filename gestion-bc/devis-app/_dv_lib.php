<?php
declare(strict_types=1);
// Fonctions communes du module devis (toutes préfixées dv_ pour ne jamais entrer en conflit avec le reste de l'admin).
function dv_luhn_ok(string $digits): bool {
    $sum = 0; $alt = false;
    for ($i = strlen($digits) - 1; $i >= 0; $i--) {
        $d = (int)$digits[$i];
        if ($alt) { $d *= 2; if ($d > 9) { $d -= 9; } }
        $sum += $d; $alt = !$alt;
    }
    return $sum % 10 === 0;
}
// ['kind'=>'siren'|'siret','digits'=>…,'warn'=>?string] ou null si le format est impossible.
function dv_parse_siren_siret(string $raw): ?array {
    $d = (string)preg_replace('/\D+/', '', $raw);
    if (strlen($d) === 9)  { return ['kind' => 'siren', 'digits' => $d, 'warn' => dv_luhn_ok($d) ? null : 'Ce SIREN ne passe pas le contrôle de clé : vérifie la saisie.']; }
    if (strlen($d) === 14) { return ['kind' => 'siret', 'digits' => $d, 'warn' => dv_luhn_ok($d) ? null : 'Ce SIRET ne passe pas le contrôle de clé : vérifie la saisie.']; }
    return null;
}
function dv_parse_date(string $s): ?string {
    $s = trim($s); if ($s === '') { return null; }
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return ($d && $d->format('Y-m-d') === $s) ? $s : null;
}
function dv_is_expired(?string $date, ?string $today = null): bool {
    if (!$date) { return false; }
    return $date < ($today ?? date('Y-m-d'));
}
function dv_parse_money(string $s): ?float {
    $s = str_replace([' ', ','], ['', '.'], trim($s));
    if ($s === '' || !is_numeric($s)) { return null; }
    $v = (float)$s; return ($v >= 0 && $v < 100000) ? round($v, 2) : null;
}
function dv_initiales(string $nom): string {
    $nom = trim((string)preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $nom));
    $mots = array_values(array_filter(preg_split('/\s+/', $nom) ?: []));
    $i = '';
    foreach (array_slice($mots, 0, 2) as $m) { $i .= mb_strtoupper(mb_substr($m, 0, 1)); }
    return $i !== '' ? $i : 'AB';
}
// 10 propositions générées à partir du nom : forme et couleurs. Aucune donnée externe.
function dv_logo_svg(int $n, string $nom): string {
    $n = max(1, min(10, $n));
    $pal = [['#0F2A43', '#F5B301'], ['#14202B', '#F5B301'], ['#1B7F4B', '#FFFFFF'], ['#A12315', '#FFFFFF'], ['#0F2A43', '#FFFFFF'],
            ['#F5B301', '#14202B'], ['#4A5968', '#FFFFFF'], ['#124E8C', '#FFFFFF'], ['#14202B', '#FFFFFF'], ['#F5B301', '#0F2A43']];
    [$bg, $fg] = $pal[$n - 1];
    $t = htmlspecialchars(dv_initiales($nom), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $k = $n % 5;
    if ($k === 1)      { $shape = '<rect width="120" height="120" rx="22" fill="' . $bg . '"/>'; }
    elseif ($k === 2) { $shape = '<circle cx="60" cy="60" r="58" fill="' . $bg . '"/>'; }
    elseif ($k === 3) { $shape = '<polygon points="60,4 114,34 114,86 60,116 6,86 6,34" fill="' . $bg . '"/>'; }
    elseif ($k === 4) { $shape = '<rect width="120" height="120" fill="' . $bg . '"/><rect x="6" y="6" width="108" height="108" fill="none" stroke="' . $fg . '" stroke-width="3"/>'; }
    else              { $shape = '<path d="M0 0h120v90q-60 40-120 0z" fill="' . $bg . '"/>'; }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120" width="120" height="120">' . $shape .
        '<text x="60" y="76" text-anchor="middle" font-family="Arial,sans-serif" font-size="46" font-weight="700" fill="' . $fg . '">' . $t . '</text></svg>';
}
