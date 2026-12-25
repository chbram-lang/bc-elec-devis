// node android/tests/calc.test.js : règles de calcul, puis comparaison avec le calcul PHP du site.
const fs = require('fs'), os = require('os'), path = require('path'), cp = require('child_process');
const C = require('../assets/calc.js'), K = require('../assets/catalogue.js');
let ko = 0;
const t = (nom, ok, info) => { if (!ok) ko++; console.log((ok ? 'ok   ' : 'ÉCHEC ') + nom + (ok ? '' : ' : ' + JSON.stringify(info))); };
const regl = { taux: 320, deplacement: 'offert', deplacementTarif: 50 };
const ref = [[1.5, 50.8848], [1.5, 656.2608], [0.5, 2.5944], [1, 215.8632], [2 / 7, 0], [0.5, 421.3008], [1, 572.9608]].map(([j, f]) => ({ heures: j * 7, forfait: f, materiel: [] }));
let c = C.devis({ prestations: ref.concat({ heures: 3.5, offert: true, materiel: [] }) }, regl);
t('devis de référence = 3 931,28 €, acompte 1 965,64 €', c.total === 3931.28 && c.acompte === 1965.64 && c.solde === 1965.64, c);
c = C.devis({ prestations: [{ heures: 7, option: true, materiel: [{ qte: 1, pu: null }] }] }, regl);
t('option hors total', c.total === 0 && c.options[0].prix === 320 && c.options[0].statut === 'Prix estimatif', c);
c = C.devis({ acomptePct: 10, prestations: [{ heures: 1.75, materiel: [{ qte: 10, pu: 100 }, { qte: 5, pu: 50, client: true }] }] }, regl);
t('l’acompte couvre le matériel', c.total === 1080 && c.acompte === 1000 && c.acompteReleve, c);
c = C.devis({ acomptePct: 30, prestations: [{ heures: 7, materiel: [{ qte: 1, pu: 1200, achat: 600 }, { qte: 1, pu: null, achat: 50 }] }] }, regl);
t('prix d’achat : marge calculée, acompte arrondi qui ne le révèle pas', c.total === 1520 && c.materiel === 1200 && c.margeMateriel === 600 && c.acompte === 608, c);
const ex = { taches: ['Dépose de l’ancien WC', 'Pose et raccordement', 'VMC contrôlée'], materiel: [{ d: 'Vis', qte: 100, pu: 9, petit: true }, { d: 'A', qte: 1, pu: 10 }, { d: 'B', qte: 3, pu: 50 }, { d: 'Client', qte: 1, pu: 999, client: true }, { d: 'C', qte: 1, pu: null }] };
t('3 articles principaux : les plus chers, sans ceux du client ni les vis', C.principaux(ex).map((l) => l.d).join() === 'B,A,C');
t('phrase « comprend »', C.comprend(ex) === 'Cette prestation comprend : dépose de l’ancien WC, pose et raccordement et VMC contrôlée.' && C.comprend({ phrase: ' À moi ', taches: ['x'] }) === 'À moi.' && C.comprend({ taches: [] }) === '', C.comprend(ex));
const mi = { mini: { id: 'z', url: 'u' }, materiel: [{ d: 'A', qte: 1, pu: 1, src: { url: 'u', exact: true } }] };
t('miniature seulement pour le modèle chiffré', C.miniature(mi) && !C.miniature({ mini: mi.mini, materiel: [{ d: 'A', qte: 1, pu: 1, src: { url: 'autre', exact: true } }] }) && !C.miniature({ mini: mi.mini, materiel: [{ d: 'A', qte: 1, pu: 1, src: { url: 'u', exact: false } }] }) && C.miniature({ mini: { id: 'z', perso: true }, materiel: [] }));
const of = (prix, exact, taxe) => ({ prix, exact, taxe });
t('prix moyen : même article en TTC d’abord', C.moyenne(C.comparables([of(100, true, 'TTC'), of(120, true, 'HT'), of(10, false, 'TTC'), of(500, true, null)])) === 110 && C.comparables([of(1, false, 'TTC'), of(2, false, null)]).length === 2 && C.moyenne([of(0.1), of(0.15)]) === 0.125);
t('nombres saisis', C.nombre('1 234,5') === 1234.5 && C.nombre('abc') === null && C.nombre('-3') === null && C.nombre('') === null && C.nombre('12,') === 12);
t('format', C.euros(1234.5) === '1\u00a0234,50\u00a0€' && C.euros(1.005) === '1,01\u00a0€' && C.duree(10.5) === '1,5 j' && C.duree(3) === '3 h');
t('SIREN et IBAN', C.siretValide('732 829 320') && !C.siretValide('732829321') && C.ibanValide('FR14 2004 1010 0505 0001 3M02 606') && !C.ibanValide('FR15 2004 1010 0505 0001 3M02 606'));
t('nom du fichier', C.nomFichier({ client: { nom: 'DUPONT / Élodie' }, date: '2026-12-24', version: 2 }) === 'Devis DUPONT Élodie 24-12-2026 v2.pdf');
t('catalogue : identifiants uniques, 4 questions au plus', new Set(K.C.map((x) => x.id)).size === K.C.length && K.C.every((x) => x.questions.length <= 4));

// 3 000 devis tirés au hasard, calculés des deux côtés.
let g = 42; const al = () => (g = (g * 1103515245 + 12345) % 2147483648) / 2147483648;
const cas = Array.from({ length: 3000 }, () => ({
  d: { marge: al() < 0.3 ? Math.round(al() * 30) : 0, acomptePct: [30, 40, 50, 60][Math.floor(al() * 4)],
    prestations: Array.from({ length: 1 + Math.floor(al() * 6) }, () => ({ heures: Math.round(al() * 80) / 4, forfait: Math.round(al() * 50000) / 100, offert: al() < 0.1, option: al() < 0.2,
      materiel: Array.from({ length: Math.floor(al() * 5) }, () => ({ qte: Math.round(al() * 200) / 10, pu: al() < 0.1 ? null : Math.round(al() * 20000) / 100, client: al() < 0.1 })) })) },
  r: { taux: 200 + Math.round(al() * 300), deplacement: al() < 0.5 ? 'offert' : 'facture', deplacementTarif: Math.round(al() * 80) } }));
const f = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'calc-')), 'cas.json');
fs.writeFileSync(f, JSON.stringify(cas));
const php = `require $argv[1]; $o=[]; foreach (json_decode(file_get_contents($argv[2]), true) as $x) { $d=$x['d']; $d['acompte_pct']=$d['acomptePct']; foreach ($d['prestations'] as &$p) { $p['jours']=dv_jours_depuis_heures((float)$p['heures']); } unset($p);
$c=dv_calc_devis($d, ['taux_jour'=>$x['r']['taux'],'deplacement_mode'=>$x['r']['deplacement'],'deplacement_tarif'=>$x['r']['deplacementTarif']]); $o[]=[$c['total'],$c['acompte'],$c['solde'],$c['materiel'],$c['deplacement']['valeur'],$c['sans_prix']]; } echo json_encode($o);`;
const lib = path.join(__dirname, '../../gestion-bc/devis-app/_dv_calc.php');
const site = JSON.parse(cp.execFileSync('php', ['-r', php, '--', lib, f], { maxBuffer: 1e8 }));
const ecarts = cas.map((x, i) => { const a = C.devis(x.d, x.r); return [[a.total, a.acompte, a.solde, a.materiel, a.deplacement.valeur, a.sansPrix], site[i]]; }).filter(([a, b]) => a.some((v, k) => Math.abs(v - b[k]) > 0.001));
t('3 000 devis identiques au calcul du site', ecarts.length === 0, ecarts.slice(0, 3));
process.exit(ko ? 1 : 0);
