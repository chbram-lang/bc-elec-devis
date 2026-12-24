<?php
declare(strict_types=1);
// Tests du module Devis IA. Lancement : php tests/run.php   (code de sortie 1 si un contrôle échoue)
// Arborescence simulée dans un dossier temporaire ; DeepSeek est remplacé par tests/fake-deepseek.php.
$repo = dirname(__DIR__); $T = sys_get_temp_dir() . '/bcdv-' . getmypid(); $P = 18700 + getmypid() % 200; $FP = $P + 300;
function rmrf(string $d): void { if (!is_dir($d)) { return; } foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) { $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); } @rmdir($d); }
function cp(string $a, string $b): void { @mkdir($b, 0777, true); foreach (new DirectoryIterator($a) as $f) { if ($f->isDot()) { continue; } $f->isDir() ? cp($f->getPathname(), "$b/" . $f->getFilename()) : copy($f->getPathname(), "$b/" . $f->getFilename()); } }
rmrf($T); mkdir("$T/www/gestion-bc", 0777, true); mkdir("$T/bc-data/devis", 0777, true);
copy(__DIR__ . '/fixtures/lib.php', "$T/bc-data/lib.php"); file_put_contents("$T/bc-data/dossiers.php", "<?php\n");
foreach (['auth.php', '_login.php'] as $f) { copy(__DIR__ . "/fixtures/$f", "$T/www/gestion-bc/$f"); }
file_put_contents("$T/www/gestion-bc/index.php", "<?php echo 'accueil admin';");
copy("$repo/gestion-bc/_ui.php", "$T/www/gestion-bc/_ui.php"); cp("$repo/gestion-bc/devis-app", "$T/www/gestion-bc/devis-app");
$env = ['PATH' => (string)getenv('PATH'), 'PHP_CLI_SERVER_WORKERS' => '4', 'FAKE_LOG' => "$T/last.txt", 'DV_ALLOW_LOCAL' => '1'];
$null = [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
$fake = proc_open(['php', '-S', "127.0.0.1:$FP", __DIR__ . '/fake-deepseek.php'], $null, $p1, null, $env);
$SP = $FP + 1; $shop = proc_open(['php', '-S', "127.0.0.1:$SP", __DIR__ . '/fake-shop.php'], $null, $p3, null, $env);
$env['DV_SEARCH_URL'] = "http://127.0.0.1:$SP/moteur?q=%s";
$proc = proc_open(['php', '-d', 'post_max_size=64M', '-d', 'upload_max_filesize=32M', '-d', 'memory_limit=256M', '-S', "127.0.0.1:$P", '-t', "$T/www"], $null, $p2, null, $env); usleep(900000);
file_put_contents("$T/bc-data/devis/config-ia.php", "<?php return ['base'=>'http://127.0.0.1:$FP','model'=>'deepseek-flash','api_key'=>'sk-0123456789abcdef0123456789'];");
$ok = 0; $ko = 0; $skip = 0;
function t(string $n, bool $c, string $i = ''): void { global $ok, $ko; if ($c) { $ok++; echo "OK   $n\n"; } else { $ko++; echo "ECHEC $n $i\n"; } }
class C { public $jar; function __construct() { $this->jar = tempnam(sys_get_temp_dir(), 'jar'); }
  function req($p, $post = null, $follow = false) { global $P; $ch = curl_init("http://127.0.0.1:$P/$p");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_HEADER => 1, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_FOLLOWLOCATION => $follow]);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, 1); curl_setopt($ch, CURLOPT_POSTFIELDS, $post); }
    $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE); curl_close($ch);
    return ['code' => $code, 'head' => substr((string)$r, 0, $hs), 'body' => substr((string)$r, $hs)]; }
  function csrf($p) { $r = $this->req($p); preg_match('/name="csrf" value="([0-9a-f]+)"/', $r['body'], $m); return $m[1] ?? ''; } }
require __DIR__ . '/unit.php';
$D = 'gestion-bc/devis-app/';
$anon = new C; $adm = new C;
$anon = new C; $adm = new C;
foreach (['index.php', 'profil.php', 'logos.php', 'documents.php', 'sante.php', 'logo.php?n=1', 'doc_download.php?id=1'] as $pg) {
  $r = $anon->req($D . $pg); t("sans connexion, $pg redirige vers la connexion", $r['code'] === 303 && str_contains($r['head'], '/gestion-bc/'), (string)$r['code']);
}
$adm->req('gestion-bc/_login.php');
$r = $adm->req($D . 'index.php');
t('accueil du module (connecté)', $r['code'] === 200 && str_contains($r['body'], 'Devis IA') && str_contains($r['body'], 'btn g'));
t('menu de l’admin : entrée « Devis IA » présente', str_contains($r['body'], 'href="/gestion-bc/devis-app/"'));
$r = $adm->req($D . 'sante.php');
t('page Santé : PHP et extensions affichés', $r['code'] === 200 && str_contains($r['body'], 'pdo_sqlite') && str_contains($r['body'], 'écriture possible'));
$r = $adm->req($D . 'sante.php', ['csrf' => $adm->csrf($D . 'sante.php')]);
t('page Santé : test des sites externes exécuté sans erreur PHP', $r['code'] === 200 && str_contains($r['body'], 'legrand.fr') && !str_contains($r['body'], 'Fatal'));
$r = $adm->req($D . 'sante.php', ['csrf' => 'faux']);
t('page Santé : test refusé sans jeton valide', !str_contains($r['body'], 'legrand.fr'));
// Profil
$prof = ['raison' => 'Brahim <b>Élec</b>', 'siren_siret' => '123', 'taux_jour' => '320', 'deplacement_mode' => 'offert', 'deplacement_tarif' => '50', 'assurance_nom' => 'Assureur', 'assurance_expire' => '2020-01-01'];
$r = $adm->req($D . 'profil.php', ['csrf' => $adm->csrf($D . 'profil.php')] + $prof);
t('SIRET invalide refusé', str_contains($r['body'], 'SIREN (9 chiffres) ou SIRET'));
$prof['siren_siret'] = '552 100 554';
$r = $adm->req($D . 'profil.php', ['csrf' => $adm->csrf($D . 'profil.php')] + $prof, true);
t('profil enregistré', str_contains($r['body'], 'Profil enregistré'));
t('assurance expirée signalée sans bloquer', str_contains($r['body'], 'assurance est expirée'));
t('HTML du nom échappé', !str_contains($r['body'], '<b>Élec</b>') && str_contains($r['body'], '&lt;b&gt;'));
$r = $adm->req($D . 'profil.php', ['csrf' => 'faux'] + $prof);
t('profil : envoi sans jeton refusé', str_contains($r['body'], 'Session expirée'));
$prof['taux_jour'] = 'abc';
$r = $adm->req($D . 'profil.php', ['csrf' => $adm->csrf($D . 'profil.php')] + $prof);
t('taux non numérique refusé', str_contains($r['body'], 'nombre attendu'));
// Documents
$pdf = tempnam(sys_get_temp_dir(), 'pdf'); file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
$php = tempnam(sys_get_temp_dir(), 'php'); file_put_contents($php, "<?php echo 'pwn';");
$gif = tempnam(sys_get_temp_dir(), 'gif'); file_put_contents($gif, "GIF89a<?php echo 'pwn';");
$big = tempnam(sys_get_temp_dir(), 'big'); file_put_contents($big, "%PDF-1.4\n" . str_repeat('A', 9 * 1024 * 1024));
function up($c, $f, $n, $m, $x = []) { global $D; return $c->req($D . 'documents.php', ['csrf' => $c->csrf($D . 'documents.php'), 'type' => 'rib', 'label' => 'Mon RIB'] + $x + ['fichier' => new CURLFile($f, $m, $n)], true); }
$r = up($adm, $pdf, 'rib.pdf', 'application/pdf', ['expire_le' => '2020-05-05']);
t('PDF accepté', str_contains($r['body'], 'Document ajouté'));
t('document expiré signalé', str_contains($r['body'], 'Document expiré'));
t('fichier PHP refusé', str_contains(up($adm, $php, 'x.php', 'application/pdf')['body'], 'Formats acceptés'));
t('PHP camouflé en image refusé', str_contains(up($adm, $gif, 'x.png', 'image/png')['body'], 'Formats acceptés'));
t('fichier de plus de 8 Mo refusé', str_contains(up($adm, $big, 'gros.pdf', 'application/pdf')['body'], 'trop lourd'));
t('date invalide refusée', str_contains(up($adm, $pdf, 'r.pdf', 'application/pdf', ['expire_le' => '31/12/2027'])['body'], 'AAAA-MM-JJ'));
$r = $adm->req($D . 'doc_download.php?id=1');
t('téléchargement du document', $r['code'] === 200 && str_starts_with($r['body'], '%PDF') && str_contains($r['head'], 'nosniff'));
t('document inexistant : 404', $adm->req($D . 'doc_download.php?id=99')['code'] === 404);
$files = glob('' . $T . '/bc-data/devis/docs-1/*');
t('fichier rangé hors du site public avec un nom aléatoire', count($files) === 1 && !str_contains(basename($files[0]), 'rib'));
t('base de données hors du site public', is_file('' . $T . '/bc-data/devis/devis.db') && !is_file('' . $T . '/www/gestion-bc/devis-app/devis.db'));
t('le dossier des données n’est pas accessible par le web', ($anon->req('bc-data/devis/devis.db'))['code'] === 404);
$r = $adm->req($D . 'documents.php', ['csrf' => 'faux', 'action' => 'delete', 'id' => 1]);
t('suppression sans jeton refusée', $adm->req($D . 'doc_download.php?id=1')['code'] === 200);
$adm->req($D . 'documents.php', ['csrf' => $adm->csrf($D . 'documents.php'), 'action' => 'delete', 'id' => 1]);
t('suppression : fichier effacé', count(glob('' . $T . '/bc-data/devis/docs-1/*')) === 0);
// Logo
$r = $adm->req($D . 'logos.php', ['csrf' => $adm->csrf($D . 'logos.php'), 'logo' => '3'], true);
t('logo 3 choisi', str_contains($r['body'], 'Logo choisi') && preg_match('/#f2c230[^>]*>\s*<img src="\/gestion-bc\/devis-app\/logo\.php\?n=3"/', $r['body']) === 1);
$adm->req($D . 'logos.php', ['csrf' => $adm->csrf($D . 'logos.php'), 'logo' => '99']);
$r = $adm->req($D . 'logo.php?n=3');
t('logo SVG sans balise injectée', $r['code'] === 200 && str_contains($r['head'], 'image/svg+xml') && !str_contains($r['body'], '<b>'));

// ---- Clé IA ----
$K = $D . 'cle-ia.php'; $cfgf = "$T/bc-data/devis/config-ia.php"; unlink($cfgf);
t('clé : mauvais format refusé', str_contains($adm->req($K, ['csrf' => $adm->csrf($K), 'act' => 'save', 'cle' => 'abc'])['body'], 'bon format'));
$r = $adm->req($K, ['csrf' => $adm->csrf($K), 'act' => 'save', 'cle' => 'sk-0123456789abcdef0123456789']);
t('clé enregistrée et jamais réaffichée', str_contains($r['body'], 'Clé enregistrée') && !str_contains($r['body'], '0123456789abcdef'));
t('clé : fichier en 0600 hors du site public', is_file($cfgf) && substr(sprintf('%o', fileperms($cfgf)), -3) === '600');
t('clé : envoi sans jeton refusé', str_contains($adm->req($K, ['csrf' => 'x', 'act' => 'delete'])['body'], 'Session expirée'));
$adm->req($K, ['csrf' => $adm->csrf($K), 'act' => 'delete']); clearstatcache(); t('clé supprimée', !is_file($cfgf));
file_put_contents($cfgf, "<?php return ['base'=>'http://127.0.0.1:$FP','model'=>'deepseek-flash','api_key'=>'sk-0123456789abcdef0123456789'];");
// ---- Test devis ----
$V = $D . 'test-devis.php';
t('test devis : exemple et contexte préremplis', str_contains($adm->req($V . '?ex=1')['body'], 'Tranchée et rebouchage'));
@unlink("$T/last.txt");
$r = $adm->req($V, ['csrf' => $adm->csrf($V), 'ctx' => 'Maison, électricien seul', 'p[0]' => 'Prestation A', 'p[1]' => 'Prestation B']); $b = $r['body'];
t('test devis : 2 cartes', substr_count($b, 'Durée : ') === 2);
t('test devis : 3,5 h = 0,5 j, main-d’œuvre 160 € au taux de 320', substr_count($b, 'Durée : 0,5 j') === 2 && substr_count($b, '160,00') >= 2);
t('test devis : total 320 €', str_contains($b, '320,00'));
t('test devis : étapes affichées, HTML échappé', str_contains($b, 'Étapes (durée moyenne)') && !str_contains($b, '<b>x</b>') && str_contains($b, '&lt;b&gt;'));
t('test devis : section de câble calculée (70 m, 1500 W = 4 mm²)', str_contains($b, 'section minimale calculée <b>4 mm²</b>'));
t('test devis : consommables listés', str_contains($b, 'Consommables'));
t('test devis : bouton copier', str_contains($b, 'id="copier"'));
preg_match('/en ([\d.]+) s/', $b, $m); t('test devis : appels en parallèle (2 x 0,3 s en moins de 0,9 s)', isset($m[1]) && (float)$m[1] < 0.9, (string)($m[1] ?? '?'));
$l = (string)@file_get_contents("$T/last.txt");
t('consigne : contexte transmis', str_contains($l, 'Maison, électricien seul'));
t('consigne : aucune restriction de mégohmmètre', !str_contains($l, 'Pas de mégohmmètre'));
t('consigne : raisonnement désactivé par défaut', str_contains($l, '"disabled"'));
t('consigne : périmètre minimal et durée moyenne demandés', str_contains($l, 'MOYENNE') && str_contains($l, 'Périmètre minimal'));
t('test devis : e-mail refusé dans une prestation', str_contains($adm->req($V, ['csrf' => $adm->csrf($V), 'p[0]' => 'contact a@b.fr'])['body'], 'Donnée personnelle'));
t('test devis : e-mail refusé dans le contexte', str_contains($adm->req($V, ['csrf' => $adm->csrf($V), 'ctx' => 'a@b.fr', 'p[0]' => 'A'])['body'], 'Donnée personnelle'));
t('test devis : sans jeton refusé', str_contains($adm->req($V, ['csrf' => 'x', 'p[0]' => 'A'])['body'], 'Session expirée'));
t('test devis : sans connexion, redirigé', $anon->req($V)['code'] === 303);
if (extension_loaded('gd')) {
  $im = imagecreatetruecolor(1600, 1200); $jp = "$T/p.jpg"; imagejpeg($im, $jp);
  $b = $adm->req($V, ['csrf' => $adm->csrf($V), 'p[0]' => 'Prestation A', 'ph[0]' => new CURLFile($jp, 'image/jpeg', 'p.jpg')])['body'];
  preg_match('/essai_img\.php\?f=([0-9a-f]{32}\.jpg)/', $b, $mm); t('photo enregistrée et affichée', isset($mm[1]));
  if (isset($mm[1])) { $sz = getimagesizefromstring($adm->req($D . 'essai_img.php?f=' . $mm[1])['body']); t('photo réduite à 1000 px', $sz && max($sz[0], $sz[1]) <= 1000); t('photo inaccessible sans connexion', $anon->req($D . 'essai_img.php?f=' . $mm[1])['code'] === 303); }
  t('photo : chemin piégé refusé', str_contains($adm->req($D . 'essai_img.php?f=../devis.db')['body'], 'Introuvable'));
} else { $skip++; echo "IGNORE photos (extension gd absente)\n"; }

// Parcours devis : nouveau -> éditeur -> aperçu
$N = $D . 'nouveau.php';
t('nouveau devis : page affichée', str_contains($adm->req($N)['body'], 'Générer le brouillon'));
t('nouveau devis : sans connexion, redirigé', $anon->req($N)['code'] === 303);
t('nouveau devis : sans jeton refusé', str_contains($adm->req($N, ['csrf' => 'x', 'p[0]' => 'A'])['body'], 'Session expirée'));
t('nouveau devis : e-mail refusé, rien envoyé à l’IA', str_contains($adm->req($N, ['csrf' => $adm->csrf($N), 'p[0]' => 'appeler a@b.fr'])['body'], 'Donnée personnelle'));
t('nouveau devis : prestation vide refusée', str_contains($adm->req($N, ['csrf' => $adm->csrf($N)])['body'], 'au moins une prestation'));
@unlink("$T/last.txt");
$r = $adm->req($N, ['csrf' => $adm->csrf($N), 'titre' => 'Maison Dupont', 'client' => 'Mme Dupont', 'ctx' => 'Maison ancienne', 'p[0]' => 'Prise cuisine', 'p[1]' => 'Borne de recharge', 'o[1]' => '1']);
t('nouveau devis : redirigé vers l’éditeur', $r['code'] === 303 && preg_match('#editeur\.php\?id=(\d+)#', $r['head'], $mid) === 1, $r['head']);
$id = (int)($mid[1] ?? 0); $E = $D . 'editeur.php?id=' . $id;
$l = (string)@file_get_contents("$T/last.txt");
t('IA : prestations envoyées, client et titre jamais envoyés', str_contains($l, 'Prise cuisine') && !str_contains($l, 'Dupont'));
$r = $adm->req($E); $b = $r['body'];
t('éditeur : brouillon chiffré par le code (3,5 h = 0,5 j = 160 €, option à part)', $r['code'] === 200 && str_contains($b, '160,00') && str_contains($b, 'Total : 160,00'));
t('éditeur : ligne de matériel sans prix signalée', str_contains($b, 'sans prix'));
t('éditeur : mode expert affiche les lignes de matériel', str_contains($adm->req($E . '&mode=expert')['body'], 'Boîtier'));
t('éditeur : autre compte / numéro inconnu = 404', $adm->req($D . 'editeur.php?id=9999')['code'] === 404);
$post = ['csrf' => $adm->csrf($E), 'id' => $id, 'mode' => 'expert', 'titre' => 'Maison Dupont', 'client' => 'Mme Dupont', 'marge' => '0', 'acompte_pct' => '50',
  'p[0][src]' => 0, 'p[0][titre]' => 'Prise cuisine', 'p[0][jours]' => '1', 'p[0][forfait]' => '0',
  'p[0][m][0][designation]' => 'Boîtier', 'p[0][m][0][qte]' => '4', 'p[0][m][0][pu]' => '25', 'p[0][m][1][designation]' => 'Serre-câbles', 'p[0][m][1][qte]' => '20', 'p[0][m][1][pu]' => '0,5',
  'p[1][src]' => 1, 'p[1][titre]' => 'Borne de recharge', 'p[1][jours]' => '1', 'p[1][forfait]' => '900', 'p[1][option]' => '1',
  'r[0]' => 'Réserve A', 'ron[0]' => '1', 'new_reserves' => 'Réserve B'];
$r = $adm->req($E, $post, true); $b = $r['body'];
t('éditeur : enregistrement', str_contains($b, 'Devis enregistré'));
t('éditeur : total = 1 j × 320 + matériel 110 € = 430 €, option exclue', str_contains($b, 'Total : 430,00') && str_contains($b, 'acompte 215,00'));
$r = $adm->req($E, ['csrf' => 'x'] + $post); t('éditeur : envoi sans jeton refusé', str_contains($r['body'], 'Session expirée'));
$r = $adm->req($D . 'apercu.php?id=' . $id); $b = $r['body'];
t('aperçu : prix global, total, TVA 293 B', $r['code'] === 200 && str_contains($b, '430,00') && str_contains($b, '293 B du CGI') && !str_contains($b, 'HT') && !str_contains($b, 'TTC'));
t('aperçu : option « Prix estimatif » hors total', str_contains($b, 'Prix estimatif') && str_contains($b, 'Options facultatives'));
t('aperçu : acompte 215 € couvrant le matériel, solde 215 €', str_contains($b, 'Acompte à la validation') && substr_count($b, '215,00') >= 2);
t('aperçu : réserves cochées affichées', str_contains($b, 'Réserve A') && str_contains($b, 'Réserve B'));
t('aperçu : titre du PDF et script externe', str_contains($b, '<title>Devis Mme Dupont ') && str_contains($b, 'src="apercu.js"') && !preg_match('/<script>/', $b));
t('aperçu : sans connexion, redirigé', $anon->req($D . 'apercu.php?id=' . $id)['code'] === 303);
t('aperçu : devis inconnu = 404', $adm->req($D . 'apercu.php?id=9999')['code'] === 404);
t('liste des devis sur l’accueil', str_contains($adm->req($D . 'index.php')['body'], 'Maison Dupont'));
// Offert, déplacement
$post['p[0][offert]'] = '1'; $post['p[0][valeur_offerte]'] = '150'; $post['csrf'] = $adm->csrf($E);
$adm->req($E, $post, true); $b = $adm->req($D . 'apercu.php?id=' . $id)['body'];
t('aperçu : prestation offerte barrée avec « Offert »', str_contains($b, 'class="off"') && str_contains($b, '>Offert<'));
// IA vide puis relance automatique
@unlink("$T/last.txt");
$r = $adm->req($N, ['csrf' => $adm->csrf($N), 'titre' => 'T2', 'p[0]' => 'Prise [[VIDE]]'], true);
$l = (string)@file_get_contents("$T/last.txt");
t('IA vide : relancée sans raisonnement avec plus de place', substr_count($l, '--THINKING') === 2 && str_contains($l, 'MAXTOK 8000') && str_contains($r['body'], 'Durée') === false && str_contains($r['body'], '160,00'));
// IA en panne : brouillon quand même modifiable
$r = $adm->req($N, ['csrf' => $adm->csrf($N), 'titre' => 'T3', 'p[0]' => 'Panne [[ECHEC]]', 'p[1]' => 'Autre'], true);
t('IA en panne : brouillon créé, message clair, éditable à la main', str_contains($r['body'], 'n’a pas répondu pour 1 prestation') && str_contains($r['body'], 'Panne [[ECHEC]]') && str_contains($r['body'], 'name="p[0][heures]"'));
// Clé IA absente
unlink("$T/bc-data/devis/config-ia.php");
$r = $adm->req($N, ['csrf' => $adm->csrf($N), 'titre' => 'T4', 'p[0]' => 'Sans clé'], true);
t('sans clé IA : brouillon manuel créé', str_contains($r['body'], 'L’IA n’est pas disponible') && str_contains($r['body'], 'name="p[0][titre]"'));

// Lot 4 bis : heures exactes, questions à liste déroulante, réserves adaptées au domaine
file_put_contents("$T/bc-data/devis/config-ia.php", "<?php return ['base'=>'http://127.0.0.1:$FP','model'=>'deepseek-flash','api_key'=>'sk-0123456789abcdef0123456789'];");
$r = $adm->req($N, ['csrf' => $adm->csrf($N), 'titre' => 'Infiltration', 'p[0]' => 'Reprise infiltration en toiture'], true); $b = $r['body'];
preg_match('/name="id" value="(\d+)"/', $b, $mi); $iid = $mi[1] ?? '0'; $EI = $D . 'editeur.php?id=' . $iid;
t('réserves : devis sans électricité, aucune réserve électrique', !str_contains($b, 'tableaux électriques') && !str_contains($b, 'tableau électrique') && str_contains($b, 'prix du matériel susceptibles'));
$r = $adm->req($EI); $b = $r['body'];
t('questions : liste déroulante avec les choix, « Autre » et zone de texte', str_contains($b, 'class="qsel"') && str_contains($b, '>Oui<') && str_contains($b, 'value="__autre__"') && str_contains($b, 'class="qaut"'));
t('questions : ancienne question texte seule reste utilisable', str_contains($b, 'Q2 ancienne') && str_contains($b, 'name="p[0][qa][1]"'));
t('heures : champ en heures, étapes de l’IA affichées', str_contains($b, 'name="p[0][heures]" inputmode="decimal" value="3,5"') && str_contains($b, 'Repérer 1 h'));
t('éditeur : script de recalcul en direct, sans script en ligne', str_contains($b, 'src="editeur.js"') && str_contains($b, 'id="t-tot"') && !preg_match('/<script>/', $b));
t('éditeur.js servi', $adm->req($D . 'editeur.js')['code'] === 200);
$pi = ['csrf' => $adm->csrf($EI), 'id' => $iid, 'mode' => 'simple', 'titre' => 'Infiltration', 'client' => '', 'marge' => '0', 'acompte_pct' => '50',
  'p[0][src]' => '0', 'p[0][titre]' => 'Reprise infiltration en toiture', 'p[0][heures]' => '4', 'p[0][forfait]' => '0', 'p[0][qr][0]' => 'Oui', 'p[0][qa][0]' => '', 'p[0][qr][1]' => '', 'p[0][qa][1]' => 'Pente à 30 degrés'];
$r = $adm->req($EI, $pi, true); $b = $r['body'];
preg_match('/Total : [^<·]*/', $b, $tt); t('heures : 4 h au taux de 320 € = 182,86 € (pas d’arrondi au quart de jour)', str_contains($b, 'Total : 182,86'), (string)($tt[0] ?? ''));
t('questions : réponses enregistrées (choix et autre)', str_contains($b, '<option value="Oui" selected>') && str_contains($b, 'value="Pente à 30 degrés"'));
$b = $adm->req($D . 'apercu.php?id=' . $iid)['body'];
t('aperçu : précisions retenues affichées', str_contains($b, 'Précisions retenues') && str_contains($b, 'Q1 Oui') && str_contains($b, 'Pente à 30 degrés'));
t('aperçu : aucune réserve électrique sur un devis sans électricité', !str_contains($b, 'tableau') && !str_contains($b, 'attestation de conformité'));
t('réserves : devis avec électricité garde les réserves électriques', str_contains($adm->req($D . 'editeur.php?id=' . $id)['body'], 'Réserve A'));
$r = $adm->req($N, ['csrf' => $adm->csrf($N), 'titre' => 'Elec', 'p[0]' => 'Remplacement de prises'], true);
t('réserves : devis électrique, réserves électriques ajoutées', str_contains($r['body'], 'tableaux électriques exclus'));
t('calcul : jours depuis heures sans arrondi', abs(dv_jours_depuis_heures(4.0) - 4 / 7) < 1e-12 && dv_jours_depuis_heures(7.0) === 1.0 && dv_jours_depuis_heures(0.0) === 0.0);

// Lot 4 : liens produit vérifiés côté serveur (prix TTC + stock), miniatures, protection contre l'accès au réseau interne
require_once "$repo/gestion-bc/devis-app/_dv_prod.php";
t('lien : adresse locale ou interne refusée', !dv_url_sure('http://127.0.0.1/') && !dv_url_sure('http://169.254.169.254/latest') && !dv_url_sure('http://192.168.1.10/') && !dv_url_sure('file:///etc/passwd') && !dv_url_sure('ftp://exemple.fr/x') && !dv_url_sure('http://user:pw@exemple.fr/') && !dv_url_sure('http://exemple.fr:8080/'));
t('lien : prix « 1 299,00 » lu correctement', dv_prod_num('1 299,00') === 1299.0 && dv_prod_num('59,90') === 59.9 && dv_prod_num('1.299,50') === 1299.5 && dv_prod_num('abc') === null && dv_prod_num(0) === null);
$h1 = '<script type="application/ld+json">{"@type":"Product","name":"Disjoncteur","offers":[{"@type":"Offer","price":"8.40","priceCurrency":"EUR","availability":"https://schema.org/InStock"}]}</script>';
$q1 = dv_prod_parse($h1);
t('lien : lecture JSON-LD (prix, devise, stock)', $q1['prix'] === 8.4 && $q1['devise'] === 'EUR' && $q1['stock'] === true && $q1['nom'] === 'Disjoncteur');
$q2 = dv_prod_parse('<meta content="49,00" property="og:price:amount"><meta property="og:price:currency" content="EUR"><meta property="og:availability" content="out of stock">');
t('lien : lecture des balises meta, rupture détectée', $q2['prix'] === 49.0 && $q2['stock'] === false);
t('lien : page sans prix', dv_prod_parse('<html>rien</html>')['prix'] === null);
$S = "http://127.0.0.1:$SP"; $E = 'gestion-bc/devis-app/editeur.php'; $vv = new C;
$vv->req($D . 'sante.php'); $vv->req('gestion-bc/_login.php');
$r = $vv->req($D . 'nouveau.php', ['csrf' => $vv->csrf($D . 'nouveau.php'), 'titre' => 'Test liens', 'p[0]' => 'Prise renforcée'], true);
preg_match('/name="id" value="(\d+)"/', $r['body'], $mi); $qid = $mi[1] ?? '0';
$post = static fn(string $url, string $verif = '0:0') => ['csrf' => $GLOBALS['vv']->csrf($GLOBALS['E'] . '?id=' . $GLOBALS['qid'] . '&mode=expert'), 'id' => $GLOBALS['qid'], 'mode' => 'expert', 'titre' => 'Test liens', 'client' => '',
    'p[0][src]' => '0', 'p[0][titre]' => 'Prise renforcée', 'p[0][jours]' => '1', 'p[0][forfait]' => '0', 'p[0][m][0][designation]' => 'Prise 16 A', 'p[0][m][0][qte]' => '2', 'p[0][m][0][url]' => $url, 'verif' => $verif];
$r = $vv->req($E, $post("$S/produit-ok"), true);
t('lien vérifié : prix TTC et stock retenus, message affiché', str_contains($r['body'], 'Vérifié le') && str_contains($r['body'], '59,90') && str_contains($r['body'], 'Lien vérifié'));
preg_match('/Total : ([\d\s,]+) €/u', $r['body'], $mt);
t('lien vérifié : total = 1 j × taux du profil + 2 × 59,90', ($mt[1] ?? '') === '439,80');
preg_match('/miniature\.php\?h=([a-f0-9]{40})/', $r['body'], $mh);
t('lien vérifié : miniature enregistrée sur le serveur', !empty($mh[1]) && is_file("$T/bc-data/devis/img/{$mh[1]}.img"));
$im = $vv->req($D . 'miniature.php?h=' . ($mh[1] ?? 'x'));
t('miniature servie à l’artisan connecté (image)', $im['code'] === 200 && stripos($im['head'], 'image/') !== false);
t('miniature refusée sans connexion', (new C)->req($D . 'miniature.php?h=' . ($mh[1] ?? 'x'))['code'] === 303 && $vv->req($D . 'miniature.php?h=../../etc')['code'] === 404);
$ap = $vv->req($D . 'apercu.php?id=' . $qid);
t('aperçu : miniature du matériel vérifié, sans prix de ligne', str_contains($ap['body'], 'class="mini"') && str_contains($ap['body'], 'miniature.php?h=') && !str_contains($ap['body'], '59,90'));
$r = $vv->req($E, $post("$S/redirection"), true);
t('lien : redirection suivie jusqu’à la page produit', str_contains($r['body'], 'Lien vérifié'));
$r = $vv->req($E, $post("$S/produit-meta"), true);
t('lien : prix lu dans les balises meta (1 299,00 €)', str_contains($r['body'], '1 299,00'));
foreach (['produit-rupture' => 'indisponible', 'produit-ht' => 'hors taxes', 'produit-sans-stock' => 'n’indique pas le stock', 'produit-usd' => 'USD', 'introuvable' => 'HTTP 404'] as $pg => $msg) {
    $r = $vv->req($E, $post("$S/$pg"), true);
    t("lien refusé ($pg) : message clair et aucun prix retenu", str_contains($r['body'], 'Lien non retenu') && str_contains($r['body'], $msg) && !str_contains($r['body'], 'Vérifié le'));
}
$r = $vv->req($E, $post('javascript:alert(1)'), true);
t('lien : adresse non web refusée', str_contains($r['body'], 'adresse complète') || str_contains($r['body'], 'Colle'));
// Lot 5 : photos et vidéos jointes au devis
$mid5 = $mi[1] ?? '0'; $M = $D . 'medias.php?id=' . $iid;
$png5 = "$T/m5.png"; file_put_contents($png5, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
$mp4 = "$T/m5.mp4"; file_put_contents($mp4, "\0\0\0\x18ftypmp42\0\0\0\0mp42isom" . str_repeat("\0", 2000));
$php5 = "$T/m5.php"; file_put_contents($php5, "<?php echo 'pwn';");
$big5 = "$T/m5big.mp4"; file_put_contents($big5, "\0\0\0\x18ftypmp42\0\0\0\0mp42isom" . str_repeat("\0", 9 * 1024 * 1024));
$up5 = fn($f, $n, $m, $x = []) => $adm->req($M, ['csrf' => $adm->csrf($M), 'id' => $iid, 'legende' => 'Tache au plafond'] + $x + ['fichier' => new CURLFile($f, $m, $n)], true);
t('médias : page accessible depuis l’éditeur', str_contains($adm->req($EI)['body'], 'medias.php?id=' . $iid));
t('médias : photo acceptée', str_contains($up5($png5, 'chantier-plafond.png', 'image/png')['body'], 'Fichier ajouté'));
t('médias : vidéo acceptée', str_contains($up5($mp4, 'a.mp4', 'video/mp4')['body'], 'Fichier ajouté'));
t('médias : fichier PHP refusé', str_contains($up5($php5, 'x.png', 'image/png')['body'], 'Formats acceptés'));
t('médias : fichier trop lourd refusé', str_contains($up5($big5, 'g.mp4', 'video/mp4')['body'], 'trop lourd'));
$b = $adm->req($M)['body'];
t('médias : liste avec légende, lecteur vidéo', str_contains($b, 'Tache au plafond') && str_contains($b, '<video') && str_contains($b, '<img'));
$r = $adm->req($D . 'media.php?id=1');
t('médias : lecture protégée par le type', $r['code'] === 200 && str_contains($r['head'], 'image/png') && str_contains($r['head'], 'nosniff'));
t('médias : sans connexion, refusé', $anon->req($D . 'media.php?id=1')['code'] !== 200);
t('médias : fichier inexistant : 404', $adm->req($D . 'media.php?id=99')['code'] === 404);
t('médias : rangés hors du site public, nom aléatoire', count(glob("$T/bc-data/devis/medias-1/*")) === 2 && !str_contains(implode('', glob("$T/bc-data/devis/medias-1/*")), 'chantier-plafond'));
$b = $adm->req($D . 'apercu.php?id=' . $iid)['body'];
t('médias : seules les photos figurent dans l’aperçu', str_contains($b, 'Photos du chantier') && substr_count($b, 'media.php?id=') === 1 && !str_contains($b, '<video'));
$adm->req($M, ['csrf' => $adm->csrf($M), 'id' => $iid, 'action' => 'legende', 'mid' => 1, 'legende' => 'Nouvelle legende']);
t('médias : légende modifiable', str_contains($adm->req($M)['body'], 'Nouvelle legende'));
$adm->req($M, ['csrf' => 'faux', 'id' => $iid, 'action' => 'delete', 'mid' => 1]);
t('médias : suppression sans jeton refusée', $adm->req($D . 'media.php?id=1')['code'] === 200);
$adm->req($M, ['csrf' => $adm->csrf($M), 'id' => $iid, 'action' => 'delete', 'mid' => 1]);
t('médias : suppression efface le fichier', $adm->req($D . 'media.php?id=1')['code'] === 404 && count(glob("$T/bc-data/devis/medias-1/*")) === 1);
t('médias : devis d’un autre compte invisible', $adm->req($D . 'medias.php?id=9999')['code'] === 404);

// Lot 5 bis : vidéo lourde envoyée par morceaux
$vid = "\0\0\0\x18ftypmp42\0\0\0\0mp42isom" . str_repeat("\0", 4 * 1024 * 1024); $CH5 = 3 * 1024 * 1024; $u5 = bin2hex(random_bytes(16));
$ck = function ($uid, $i, $data) use ($adm, $M, $iid) { $f = tempnam(sys_get_temp_dir(), 'ck'); file_put_contents($f, $data); $r = $adm->req($M, ['csrf' => $adm->csrf($M), 'id' => $iid, 'action' => 'chunk', 'uid' => $uid, 'idx' => $i, 'morceau' => new CURLFile($f, 'application/octet-stream', 'm.bin')]); return json_decode($r['body'], true); };
$fin = fn($uid) => json_decode($adm->req($M, ['csrf' => $adm->csrf($M), 'id' => $iid, 'action' => 'finish', 'uid' => $uid, 'legende' => 'Video fuite'])['body'], true);
t('vidéo par morceaux : morceau 1 accepté', ($ck($u5, 0, substr($vid, 0, $CH5))['ok'] ?? false) === true);
t('vidéo par morceaux : morceau hors séquence refusé', ($ck($u5, 5, 'x')['ok'] ?? true) === false);
t('vidéo par morceaux : morceau 2 accepté', ($ck($u5, 1, substr($vid, $CH5))['ok'] ?? false) === true);
t('vidéo par morceaux : assemblage validé', ($fin($u5)['ok'] ?? false) === true);
$b = $adm->req($M)['body'];
t('vidéo par morceaux : vidéo de plus de 3 Mo listée', str_contains($b, 'Video fuite') && str_contains($b, '4096 Ko'));
$u6 = bin2hex(random_bytes(16)); $ck($u6, 0, "<?php echo 'pwn';");
t('vidéo par morceaux : contenu non vidéo refusé', ($fin($u6)['ok'] ?? true) === false && count(glob("$T/bc-data/devis/tmp-1/*.part")) === 0);
t('vidéo par morceaux : identifiant invalide refusé', ($ck('../../x', 0, 'x')['ok'] ?? true) === false);
t('médias : le script d’envoi est servi', $adm->req($D . 'medias.js')['code'] === 200);

// Assistant guidé (une prestation par écran)
file_put_contents("$T/bc-data/devis/config-ia.php", "<?php return ['base'=>'http://127.0.0.1:$FP','model'=>'deepseek-flash','api_key'=>'sk-0123456789abcdef0123456789'];");
$AS = $D . 'assistant.php';
t('assistant : sans connexion, redirigé', $anon->req($AS)['code'] === 303);
t('assistant : écran de départ', str_contains($adm->req($AS)['body'], 'name="client"'));
$r = $adm->req($AS, ['csrf' => $adm->csrf($AS), 'action' => 'start', 'client' => 'M. Test', 'titre' => 'Maison test', 'ctx' => 'Maison de 1975'], true); $b = $r['body'];
preg_match('/name="id" value="(\d+)"/', $b, $mw); $wid = $mw[1] ?? '0'; $AW = $AS . '?id=' . $wid;
t('assistant : devis créé, écran Prestation 1 avec photo et vidéo', $wid !== '0' && str_contains($b, 'Prestation 1') && str_contains($b, 'name="ph[]"') && str_contains($b, 'id="wvid"'));
t('assistant : contexte avec e-mail refusé', str_contains($adm->req($AS, ['csrf' => $adm->csrf($AS), 'action' => 'start', 'client' => 'X', 'ctx' => 'a@b.fr'], true)['body'], 'Donnée personnelle'));
$pngw = "$T/w1.png"; file_put_contents($pngw, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
$r = $adm->req($AS, ['csrf' => $adm->csrf($AW), 'id' => $wid, 'action' => 'analyse', 'txt' => 'Reprise infiltration en toiture', 'ph[0]' => new CURLFile($pngw, 'image/png', 'p.png')], true); $b = $r['body'];
t('assistant : écran de questions avec liste déroulante et « Autre »', str_contains($b, 'Reprise infiltration en toiture') && str_contains($b, 'class="big qsel"') && str_contains($b, 'value="__autre__"') && str_contains($b, 'J’ai fini mes prestations'));
t('assistant : photo rattachée au devis', str_contains($adm->req($D . 'medias.php?id=' . $wid)['body'], 'Prestation 1 : Reprise infiltration'));
t('assistant : prestation avec e-mail refusée', str_contains($adm->req($AS, ['csrf' => $adm->csrf($AW), 'id' => $wid, 'action' => 'analyse', 'txt' => 'écrire à a@b.fr'], true)['body'], 'Donnée personnelle'));
$r = $adm->req($AS, ['csrf' => $adm->csrf($AW), 'id' => $wid, 'action' => 'rep', 'n' => 1, 'qr[0]' => '__autre__', 'qa[0]' => 'Bac acier', 'suite' => 'suite'], true);
t('assistant : retour à l’écran de saisie, 1 prestation enregistrée', str_contains($r['body'], 'Prestation 2') && str_contains($r['body'], '1 prestation(s) enregistrée(s)'));
$adm->req($AS, ['csrf' => $adm->csrf($AW), 'id' => $wid, 'action' => 'analyse', 'txt' => 'Remplacer 3 prises'], true);
$r = $adm->req($AS, ['csrf' => $adm->csrf($AW), 'id' => $wid, 'action' => 'rep', 'n' => 2, 'suite' => 'fin'], true); $b = $r['body'];
t('assistant : écran des réserves, la réserve générale et la réserve IA sont proposées', str_contains($b, '<h1>Réserves</h1>') && str_contains($b, 'prix du matériel susceptibles') && str_contains($b, 'name="on[]"'));
$r = $adm->req($AS, ['csrf' => $adm->csrf($AW), 'id' => $wid, 'action' => 'reserves', 'on[0]' => '0', 'extra' => 'Accès toit fourni'], true); $b = $r['body'];
t('assistant : après les réserves, écran du matériel', str_contains($b, 'Où l’acheter'));
$b = $adm->req($D . 'apercu.php?id=' . $wid)['body'];
t('assistant : devis généré avec la réponse « Autre », la réserve libre et sans réserve décochée', str_contains($b, 'Bac acier') && str_contains($b, 'Accès toit fourni') && !str_contains($b, 'aucune attestation de conformité'));
t('assistant : script servi', $adm->req($D . 'wiz.js')['code'] === 200);

// Offres d'achat : 1 livraison + 2 retraits, vérifiées
$rm = $adm->req($AS . '?id=' . $wid . '&v=m'); $bm = $rm['body'];
t('matériel : écran des offres, recherche en attente', str_contains($bm, 'Où l’acheter') && str_contains($bm, 'data-todo="1"') && str_contains($bm, 'Recherche des offres en attente'));
$jo = json_decode($adm->req($D . 'offres.php', ['csrf' => $adm->csrf($AS . '?id=' . $wid . '&v=m'), 'id' => $wid, 'i' => 0, 'j' => 0])['body'], true);
t('matériel : 3 offres trouvées et vérifiées', ($jo['ok'] ?? false) === true && ($jo['n'] ?? 0) === 3, json_encode($jo));
$bm = $adm->req($AS . '?id=' . $wid . '&v=m')['body'];
t('matériel : 1 livraison et 2 retraits proposés avec prix TTC', substr_count($bm, '<b>Livraison</b>') === 1 && substr_count($bm, '<b>Retrait</b>') === 2 && str_contains($bm, '35,00 €') && str_contains($bm, '19,90 €') && str_contains($bm, '59,90 €'));
t('matériel : offre en rupture ou prix hors taxes jamais proposée', !str_contains($bm, '1 299,00'));
t('matériel : l’offre la moins chère est présélectionnée', preg_match('/value="\d+" style="width:auto" checked><span><b>Retrait<\/b> · Castorama/', $bm) === 1);
t('matériel : sans connexion, recherche refusée', ($anon->req($D . 'offres.php', ['id' => $wid, 'i' => 0, 'j' => 0])['code'] ?? 0) === 303);
$r = $adm->req($AS, ['csrf' => $adm->csrf($AS . '?id=' . $wid . '&v=m'), 'id' => $wid, 'action' => 'materiel', 'ch[0][0]' => '0'], true);
t('matériel : validation, choix du chiffrage détaillé ou de la génération', str_contains($r['body'], '<h1>Chiffrage</h1>') && str_contains($r['body'], 'editeur.php?id=' . $wid . '&mode=expert') && str_contains($r['body'], 'apercu.php?id=' . $wid) && str_contains($r['body'], 'Total estimé'));
$be = $adm->req($E . '?id=' . $wid . '&mode=expert')['body'];
t('matériel : l’offre choisie apparaît vérifiée dans le chiffrage détaillé', str_contains($be, 'Vérifié le') && str_contains($be, '35,00'));
$jc = json_decode($adm->req($D . 'offres.php', ['csrf' => $adm->csrf($AS . '?id=' . $wid . '&v=m'), 'id' => $wid, 'i' => 0, 'j' => 0])['body'], true);
t('matériel : 2e recherche identique servie par le cache partagé (instantané)', ($jc['cache'] ?? false) === true && ($jc['n'] ?? 0) === 3);
$js = json_decode($adm->req($D . 'offres.php', ['csrf' => $adm->csrf($AS . '?id=' . $wid . '&v=m'), 'id' => $wid, 'i' => 0, 'j' => 0, 'skip' => 1])['body'], true);
t('matériel : mode « sans recherche » : réponse immédiate, aucune offre inventée', ($js['ok'] ?? false) === true && ($js['n'] ?? -1) === 0 && ($js['ko'] ?? false) === true);
$bl = $adm->req($AS . '?id=' . $wid . '&v=m')['body'];
t('matériel : ligne sans offre : liens de recherche (sans prix) et saisie du prix', str_contains($bl, 'tbm=shop') && str_contains($bl, 'name="px[0][0]"') && str_contains($bl, 'Aucune offre vérifiée automatiquement'));
$adm->req($AS, ['csrf' => $adm->csrf($AS . '?id=' . $wid . '&v=m'), 'id' => $wid, 'action' => 'materiel', 'px[0][0]' => '12,5'], true);
t('matériel : prix saisi à la main enregistré sur la ligne', str_contains($adm->req($E . '?id=' . $wid . '&mode=expert')['body'], '12,5'));
t('matériel : écran des photos, liste des photos accumulées', str_contains($adm->req($AS . '?id=' . $wid)['body'], 'id="wlist"'));

require __DIR__ . '/appli.php';

echo "\n$ok réussis, $ko échecs" . ($skip ? ", $skip ignoré(s)" : '') . "\n";
proc_terminate($proc); proc_terminate($fake); proc_terminate($shop); rmrf($T); exit($ko ? 1 : 0);
