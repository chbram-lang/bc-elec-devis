<?php
// Faux site marchand pour les tests de vérification des liens produit. Lancement : php -S 127.0.0.1:PORT tests/fake-shop.php
$p = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$port = (string)($_SERVER['SERVER_PORT'] ?? '80');
$ld = static function (array $offer, string $img = '/img.png') use ($port): string {
    return '<!doctype html><html><head><title>Prise renforcée</title><script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'Prise renforcée 16 A', 'image' => $img, 'offers' => $offer + ['@type' => 'Offer']]) . '</script></head><body>produit</body></html>';
};
switch ($p) {
    case '/produit-ok': echo $ld(['price' => '59,90', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock']); break;
    case '/produit-rupture': echo $ld(['price' => 59.9, 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/OutOfStock']); break;
    case '/produit-ht': echo $ld(['priceSpecification' => ['price' => 50, 'priceCurrency' => 'EUR', 'valueAddedTaxIncluded' => false], 'availability' => 'https://schema.org/InStock']); break;
    case '/produit-sans-stock': echo $ld(['price' => 12.5, 'priceCurrency' => 'EUR']); break;
    case '/produit-usd': echo $ld(['price' => 12.5, 'priceCurrency' => 'USD', 'availability' => 'InStock']); break;
    case '/produit-meta': echo '<html><head><meta property="og:title" content="Câble R2V 3G2,5"><meta content="1 299,00" property="product:price:amount"><meta property="product:price:currency" content="EUR"><meta property="product:availability" content="in stock"><meta property="og:image" content="/img.png"></head></html>'; break;
    case '/produit-ok2': echo $ld(['price' => '19,90', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock']); break;
    case '/produit-ok3': echo $ld(['price' => '35,00', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock']); break;
    case '/moteur':   // faux moteur de recherche : une page produit par enseigne
        $q = (string)($_GET['q'] ?? ''); $map = ['leroymerlin' => 'produit-ok', 'castorama' => 'produit-ok2', 'bricodepot' => 'produit-rupture', 'rexel' => 'produit-meta', 'domomat' => 'produit-ok3', '123elec' => 'produit-ok', 'manomano' => 'produit-rupture', 'amazon' => 'produit-ok2'];
        foreach ($map as $k => $pg) { if (str_contains($q, $k)) { echo '<html><body><a class="result__a" href="//duckduckgo.com/l/?uddg=' . urlencode("http://127.0.0.1:$port/$pg") . '&rut=x">r</a></body></html>'; exit; } }
        echo '<html><body>aucun résultat</body></html>'; break;
    case '/photo.png': header('Content-Type: image/png'); readfile(__DIR__ . '/fixtures/photo.png'); break;
    case '/pac': echo str_replace('Prise renforc\u00e9e 16 A', 'PAC ESSAI-HW140X', $ld(['price' => 1], '/photo.png')); break;
    case '/pac-logo': echo $ld(['price' => 1], '/logo.png'); break;
    case '/redirection': header('Location: /produit-ok', true, 302); break;
    case '/img.png': header('Content-Type: image/png'); echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='); break;
    default: http_response_code(404); echo 'introuvable';
}
