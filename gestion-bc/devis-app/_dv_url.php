<?php
declare(strict_types=1);
// Adresse dédiée /pro-devis/ : l'appli est la même, seule l'adresse affichée change. Les liens et redirections internes sont réécrits pour rester sous /pro-devis/.
const DV_URL_ADMIN = '/gestion-bc/devis-app/';
const DV_URL_DEDIEE = '/pro-devis/';

function dv_url_dediee(string $uri): bool { return $uri === '/pro-devis' || str_starts_with($uri, '/pro-devis/'); }
function dv_url_reecrire(string $texte): string { return str_replace(DV_URL_ADMIN, DV_URL_DEDIEE, $texte); }
function dv_url_activer(string $uri): void {
    if (!dv_url_dediee($uri)) { return; }
    ob_start(static function (string $b): string {
        foreach (headers_list() as $h) { if (stripos($h, 'content-type:') === 0 && stripos($h, 'text/html') === false) { return $b; } }
        return dv_url_reecrire($b);
    });
    header_register_callback(static function (): void {
        foreach (headers_list() as $h) { if (stripos($h, 'location:') === 0 && str_contains($h, DV_URL_ADMIN)) { header(dv_url_reecrire($h), true); } }
    });
}
