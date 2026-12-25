<?php
declare(strict_types=1);
// Fiche produit vérifiée côté serveur : la page est lue ici, le prix et le stock viennent de la page, jamais de l'IA.
// Un prix n'est retenu que si la page indique un prix TTC en euros ET un produit en stock. Sinon : message clair, aucun prix.
const DV_FOURNISSEURS = ['Domomat' => 'domomat.com', '123elec' => '123elec.com', 'Leroy Merlin' => 'leroymerlin.fr', 'Rexel' => 'rexel.fr'];

// Adresse web publique uniquement : jamais le réseau interne du serveur (protection SSRF). $ip reçoit l'adresse résolue.
function dv_url_sure(string $url, ?string &$ip = null): bool {
    $u = parse_url($url);
    if (!is_array($u) || !in_array(strtolower((string)($u['scheme'] ?? '')), ['http', 'https'], true) || empty($u['host']) || isset($u['user']) || isset($u['pass'])) { return false; }
    $local = getenv('DV_ALLOW_LOCAL') !== false && getenv('DV_ALLOW_LOCAL') !== '';   // réservé aux tests automatiques
    if (isset($u['port']) && !$local && !in_array((int)$u['port'], [80, 443], true)) { return false; }
    $host = (string)$u['host'];
    $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
    if (!filter_var($ip, FILTER_VALIDATE_IP)) { return false; }
    return $local ? true : (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

// GET avec redirections suivies à la main (chaque saut est revérifié), taille limitée, adresse IP épinglée.
function dv_http_get(string $url, int $max = 2000000, int $sauts = 3, string $ua = 'Mozilla/5.0 (compatible; BCElecDevis/1.0)', int $timeout = 15): array {
    for ($n = 0; $n <= $sauts; $n++) {
        if (!dv_url_sure($url, $ip)) { return ['ok' => false, 'err' => 'Adresse refusée (seules les pages web publiques sont acceptées).']; }
        $u = parse_url($url); $port = (int)($u['port'] ?? (strtolower((string)$u['scheme']) === 'https' ? 443 : 80));
        $buf = ''; $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => min(8, $timeout),
            CURLOPT_RESOLVE => [$u['host'] . ':' . $port . ':' . $ip], CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => $ua, CURLOPT_HTTPHEADER => ['Accept-Language: fr-FR,fr;q=0.9'], CURLOPT_ENCODING => '',
            CURLOPT_WRITEFUNCTION => static function ($c, $d) use (&$buf, $max) { $buf .= $d; return strlen($buf) > $max ? 0 : strlen($d); }]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $loc = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL); $err = curl_error($ch); curl_close($ch);
        if ($code >= 300 && $code < 400 && $loc !== '') { $url = $loc; continue; }
        if ($code !== 200) { return ['ok' => false, 'err' => $code > 0 ? 'Page inaccessible (HTTP ' . $code . ').' : 'Page inaccessible (' . ($err !== '' ? $err : 'réseau') . ').']; }
        return ['ok' => true, 'body' => $buf, 'url' => $url];
    }
    return ['ok' => false, 'err' => 'Trop de redirections.'];
}

function dv_prod_num($v): ?float {
    if (is_int($v) || is_float($v)) { return $v > 0 ? (float)$v : null; }
    $s = preg_replace('/[^\d.,]/', '', (string)$v) ?? '';
    if ($s === '') { return null; }
    if (str_contains($s, ',') && str_contains($s, '.')) { $s = str_replace(',', '.', str_replace('.', '', $s)); } else { $s = str_replace(',', '.', $s); }
    return is_numeric($s) && (float)$s > 0 && (float)$s < 1000000 ? (float)$s : null;
}
function dv_ld_nodes($x, array &$out): void {
    if (!is_array($x)) { return; }
    if (isset($x['@type'])) { $out[] = $x; }
    foreach ($x as $v) { if (is_array($v)) { dv_ld_nodes($v, $out); } }
}
function dv_prod_stock(string $s): ?bool {
    if (preg_match('/OutOfStock|SoldOut|Discontinued|PreOrder|BackOrder|out.of.stock|oos/i', $s)) { return false; }
    if (preg_match('/InStock|LimitedAvailability|OnlineOnly|InStoreOnly|in.?stock/i', $s)) { return true; }
    return null;
}
function dv_prod_bool($v): ?bool { if (is_bool($v)) { return $v; } if (is_string($v)) { $l = strtolower($v); if ($l === 'true') { return true; } if ($l === 'false') { return false; } } return null; }

// Lit nom, prix, devise, stock, image dans le JSON-LD « Product » ou, à défaut, dans les balises meta de la page.
function dv_prod_parse(string $html, string $url = ''): array {
    $o = ['nom' => '', 'prix' => null, 'devise' => '', 'stock' => null, 'image' => '', 'ttc' => null];
    if (preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m)) {
        foreach ($m[1] as $js) {
            $j = json_decode(trim($js), true); $nodes = []; dv_ld_nodes($j, $nodes);
            foreach ($nodes as $n) {
                $t = $n['@type']; $t = is_array($t) ? implode(' ', array_map('strval', $t)) : (string)$t;
                if (stripos($t, 'Product') === false) { continue; }
                if ($o['nom'] === '' && !empty($n['name']) && is_string($n['name'])) { $o['nom'] = trim($n['name']); }
                if ($o['image'] === '' && !empty($n['image'])) { $im = $n['image']; $im = is_array($im) ? (isset($im['url']) ? $im['url'] : ($im[0]['url'] ?? $im[0] ?? '')) : $im; if (is_string($im)) { $o['image'] = $im; } }
                $of = $n['offers'] ?? null; if (!is_array($of)) { continue; }
                $list = (isset($of['price']) || isset($of['lowPrice']) || isset($of['@type'])) ? [$of] : $of;
                foreach ($list as $f) {
                    if (!is_array($f) || $o['prix'] !== null) { continue; }
                    $spec = is_array($f['priceSpecification'] ?? null) ? ($f['priceSpecification'][0] ?? $f['priceSpecification']) : [];
                    $p = dv_prod_num($f['price'] ?? $f['lowPrice'] ?? ($spec['price'] ?? null));
                    if ($p === null) { continue; }
                    $o['prix'] = $p; $o['devise'] = (string)($f['priceCurrency'] ?? ($spec['priceCurrency'] ?? ''));
                    $o['stock'] = dv_prod_stock((string)($f['availability'] ?? ''));
                    $o['ttc'] = dv_prod_bool($spec['valueAddedTaxIncluded'] ?? null);
                }
            }
        }
    }
    $meta = [];
    if (preg_match_all('#<meta\s[^>]*>#i', $html, $tags)) {
        foreach ($tags[0] as $tg) {
            if (preg_match('#(?:property|name|itemprop)=["\']([^"\']+)["\']#i', $tg, $a) && preg_match('#content=["\']([^"\']*)["\']#i', $tg, $b)) { $meta[strtolower($a[1])] = html_entity_decode($b[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
        }
    }
    if ($o['prix'] === null) {
        $p = dv_prod_num($meta['product:price:amount'] ?? $meta['og:price:amount'] ?? ($meta['price'] ?? null));
        if ($p !== null) { $o['prix'] = $p; $o['devise'] = (string)($meta['product:price:currency'] ?? $meta['og:price:currency'] ?? ($meta['pricecurrency'] ?? '')); }
        if ($o['stock'] === null) { $o['stock'] = dv_prod_stock((string)($meta['product:availability'] ?? $meta['og:availability'] ?? ($meta['availability'] ?? ''))); }
    }
    if ($o['image'] === '') { $o['image'] = (string)($meta['og:image'] ?? ''); }
    if ($o['nom'] === '') { $o['nom'] = (string)($meta['og:title'] ?? ''); }
    $o['nom'] = mb_substr(trim(html_entity_decode($o['nom'], ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 200);
    return $o;
}

// Adresse complète d'une image citée dans la page $page.
function dv_prod_img_url(string $img, string $page): string {
    if (str_starts_with($img, '//')) { $img = 'https:' . $img; }
    elseif (!preg_match('#^https?://#i', $img)) { $b = parse_url($page); $root = ($b['scheme'] ?? 'https') . '://' . ($b['host'] ?? '') . (isset($b['port']) ? ':' . $b['port'] : ''); $img = $root . ($img[0] === '/' ? '' : '/') . $img; }
    return $img;
}
// Télécharge une image et la réduit en JPEG si l'extension GD est présente. '' si impossible.
function dv_prod_img_lire(string $url, int $cote = 240): string {
    $g = dv_http_get($url, 3000000); if (!$g['ok']) { return ''; }
    $info = @getimagesizefromstring($g['body']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) { return ''; }
    $out = $g['body'];
    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
        $im = @imagecreatefromstring($g['body']);
        if ($im) {
            $w = imagesx($im); $h = imagesy($im); $s = min(1.0, $cote / max($w, $h)); $nw = max(1, (int)round($w * $s)); $nh = max(1, (int)round($h * $s));
            $c = imagecreatetruecolor($nw, $nh); imagefill($c, 0, 0, (int)imagecolorallocate($c, 255, 255, 255)); imagecopyresampled($c, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
            ob_start(); imagejpeg($c, null, 82); $j = (string)ob_get_clean(); if ($j !== '') { $out = $j; }
        }
    } elseif (strlen($out) > 400000) { return ''; }
    return $out;
}
// Miniature mise en cache sur le serveur. Retourne l'empreinte, ou '' si impossible.
function dv_prod_img(string $img, string $page): string {
    if ($img === '') { return ''; }
    $img = dv_prod_img_url($img, $page); $out = dv_prod_img_lire($img); if ($out === '') { return ''; }
    $dir = dv_base() . '/img'; if (!dv_ensure_dir($dir)) { return ''; }
    $h = sha1($img);
    return @file_put_contents($dir . '/' . $h . '.img', $out, LOCK_EX) !== false ? $h : '';
}

// Vérifie une page produit. ok = vrai seulement si prix TTC en euros ET produit en stock.
function dv_prod_verifier(string $url): array {
    $url = trim($url); $r = ['ok' => false, 'err' => '', 'nom' => '', 'prix' => null, 'date' => date('c'), 'host' => '', 'img' => ''];
    if (mb_strlen($url) > 500 || !preg_match('#^https?://#i', $url)) { $r['err'] = 'Colle l’adresse complète de la page produit (https://…).'; return $r; }
    $r['host'] = (string)parse_url($url, PHP_URL_HOST);
    $g = dv_http_get($url); if (!$g['ok']) { $r['err'] = (string)$g['err']; return $r; }
    $p = dv_prod_parse((string)$g['body'], (string)$g['url']); $r['nom'] = $p['nom'];
    if ($p['prix'] === null) { $r['err'] = 'Prix introuvable sur la page : aucun prix retenu.'; return $r; }
    if ($p['devise'] !== '' && strtoupper($p['devise']) !== 'EUR') { $r['err'] = 'Prix en ' . $p['devise'] . ' : aucun prix retenu.'; return $r; }
    if ($p['ttc'] === false) { $r['err'] = 'Prix affiché hors taxes : aucun prix retenu.'; return $r; }
    if ($p['stock'] === false) { $r['err'] = 'Produit indisponible (rupture ou précommande) : aucun prix retenu.'; return $r; }
    if ($p['stock'] === null) { $r['err'] = 'La page n’indique pas le stock : aucun prix retenu, à vérifier sur la page.'; return $r; }
    $r['prix'] = $p['prix']; $r['ok'] = true; $r['img'] = dv_prod_img((string)$p['image'], (string)$g['url']);
    return $r;
}
function dv_prod_cle(string $url): string { return sha1(trim($url)); }

// Vérifie l'adresse $url et applique le résultat à toutes les lignes de matériel qui la portent. Retourne le message à afficher.
function dv_prod_appliquer(array &$d, string $url): string {
    $url = trim($url); $v = dv_prod_verifier($url); $d['produits'][dv_prod_cle($url)] = $v; $n = 0;
    foreach ($d['prestations'] as $i => $p) { foreach (($p['materiel'] ?? []) as $j => $m) {
        if (trim((string)($m['url'] ?? '')) === $url && $v['ok']) { $d['prestations'][$i]['materiel'][$j]['pu'] = $v['prix']; $n++; }
    } }
    return $v['ok'] ? 'Lien vérifié : ' . dv_fmt_eur((float)$v['prix']) . ' TTC, en stock (' . $v['host'] . '). Prix appliqué à ' . $n . ' ligne(s).' : 'Lien non retenu : ' . $v['err'];
}
// Liens de recherche chez les fournisseurs habituels (recherche Google limitée au site) : l'artisan choisit le produit, le serveur le vérifie.
function dv_prod_recherches(string $designation): array {
    $o = []; foreach (DV_FOURNISSEURS as $nom => $host) { $o[$nom] = 'https://www.google.com/search?q=' . rawurlencode('site:' . $host . ' ' . $designation); }
    return $o;
}
