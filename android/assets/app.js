// Écrans de l'appli. Les données restent sur le téléphone. Seules les demandes de matériel et de tarifs passent par le site de l'artisan (voir Ia).
'use strict';
const $ = (s, r) => (r || document).querySelector(s);
const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => '&#' + c.charCodeAt(0) + ';');
const { euros, nombre, court, duree } = Calc;
const uid = () => Date.now().toString(36) + Math.floor(Math.random() * 1e6).toString(36);
const aujourdhui = () => { const d = new Date(); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
const copie = (x) => JSON.parse(JSON.stringify(x));

// ---------- Stockage : fichiers privés de l'appli (Android) ou localStorage (essais dans un navigateur)
const Disque = window.Natif ? {
  lire: (n) => Natif.lire(n) || null, ecrire: (n, t) => Natif.ecrire(n, t), supprimer: (n) => Natif.supprimer(n), lister: () => JSON.parse(Natif.lister())
} : {
  lire: (n) => localStorage.getItem(n), ecrire: (n, t) => { try { localStorage.setItem(n, t); return true; } catch (e) { return false; } },
  supprimer: (n) => localStorage.removeItem(n), lister: () => Object.keys(localStorage)
};
const lireJson = (n, defaut) => { try { return JSON.parse(Disque.lire(n)) || defaut; } catch (e) { return defaut; } };
function garder(n, o) { if (!Disque.ecrire(n, typeof o === 'string' ? o : JSON.stringify(o))) { toast('Enregistrement impossible : la mémoire du téléphone est peut-être pleine.'); return false; } return true; }

const PROFIL = { raison: '', nom: '', metier: '', metiers: [], adresse: '', tel: '', email: '', siret: '', assurance: '', titulaire: '', iban: '', bic: '', mentions: '', logo: '',
  taux: 320, deplacement: 'offert', deplacementTarif: 50, acomptePct: 50, validite: 30, prochain: 1, pret: false,
  message: 'Bonjour,\n\nVoici votre devis. Les options sont à affiner ensemble, et je reste disponible pour en parler.\n\nBonne journée,' };
let profil = Object.assign({}, PROFIL, lireJson('profil.json', {}));
// La version 1.0 imprimait « Électricité et domotique » par défaut : l'appli est maintenant ouverte à tous les métiers.
if (profil.pret && !profil.v11 && profil.metier === 'Électricité et domotique') profil.metier = '';
profil.v11 = true;
let modeles = lireJson('modeles.json', []);
let tous = [];
function charger() { tous = Disque.lister().filter((n) => /^devis-.*\.json$/.test(n)).map((n) => lireJson(n, null)).filter(Boolean).sort((a, b) => b.modifie - a.modifie); }
charger();

let d = null;                      // devis ouvert
let vue = { nom: profil.pret ? 'accueil' : 'bienvenue' };
let pile = [];
let minuterie = null;
function sauver() { clearTimeout(minuterie); minuterie = null; if (!d) return; d.modifie = Date.now(); garder('devis-' + d.id + '.json', d); if (!tous.includes(d)) tous.unshift(d); }
function bientot() { clearTimeout(minuterie); minuterie = setTimeout(sauver, 400); }
document.addEventListener('visibilitychange', () => { if (document.hidden && minuterie) sauver(); });

const reglages = (x) => ({ taux: x.taux, deplacement: x.deplacement, deplacementTarif: x.deplacementTarif });
const calcul = (x) => Calc.devis(x, reglages(x));

// ---------- Métiers. Une prestation de la version 1.0, sans métier, est électrique.
const nomMetier = (k) => (Catalogue.METIERS.find((m) => m[0] === k) || ['', '', ''])[2];
const estElec = (p) => p.metier === undefined || p.metier === 'elec';
const MOTS_ELEC = /[ée]lectri|\bprises?\b(?! (de|en) )|interrupteur|disjoncteur|diff[ée]rentiel|luminaire|[ée]clairage|\bspots?\b|domotique|borne de recharge|rj45/i;
const sansAccent = (t) => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
const metiersTries = () => Catalogue.METIERS.slice().sort((a, b) => profil.metiers.includes(b[0]) - profil.metiers.includes(a[0]));

// ---------- DeepSeek, interrogé par le site de l'artisan : la clé n'est jamais dans l'appli
const Ia = window.Natif && Natif.relie ? { relie: () => Natif.relie(), appeler: (id, q) => Natif.appeler(id, JSON.stringify(q)), oublier: () => Natif.oublier(), site: () => Natif.ouvrirSite(), ouvrir: (u) => Natif.ouvrir(u) }
  : window.IaEssai || { relie: () => false, appeler: (id) => setTimeout(() => reponseIa(id, 0, ''), 50), oublier() {}, site() {}, ouvrir() {} };
const attenteIa = {};
function appelerIa(q) { return new Promise((ok) => { const id = uid(); attenteIa[id] = ok; Ia.appeler(id, q); }); }
window.reponseIa = (id, code, texte) => { let j = {}; try { j = JSON.parse(texte) || {}; } catch (e) { /* page d'erreur du serveur */ } if (attenteIa[id]) attenteIa[id]({ code, j }); delete attenteIa[id]; };
const ERREURS_IA = { cle: 'La clé DeepSeek du site est absente ou refusée. Vérifie-la dans l’espace Devis IA, page Clé IA.', solde: 'Le compte DeepSeek n’a plus de crédit.', quota: 'La limite de demandes du jour est atteinte.', personnel: 'Une donnée personnelle a été repérée dans la prestation. Retire-la puis recommence.', recherche: 'La recherche sur internet n’a pas répondu. Réessaie.', ia: 'DeepSeek n’a pas donné de réponse utilisable. Réessaie.' };
const erreurIa = ({ code, j }) => (code === 0 ? 'Pas de réponse du site. Vérifie ta connexion internet.' : ERREURS_IA[j.err] || 'Le site a répondu avec une erreur (' + code + ').');
// Texte envoyé : la prestation et ses précisions, jamais le client. Son nom, son adresse, un numéro ou un e-mail écrits dans une prestation sont masqués.
function sansClient(t, x) {
  let s = String(t);
  const mots = x.client.nom.split(/[\s,.-]+/).filter((m) => m.length > 2), bouts = x.client.adresse.split(',').map((m) => m.trim()).filter((m) => m.length > 3);
  for (const m of bouts.concat(mots)) s = s.replace(new RegExp('(?<![\\p{L}\\d])' + m.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '(?![\\p{L}\\d])', 'giu'), '…');
  return s.replace(/[\w.+-]+@[\w-]+\.[\w.]+/g, '…').replace(/(?:\+33 ?|\b0)[1-9](?:[ .-]?\d{2}){4}\b/g, '…').replace(/\bFR\d{2}[ \d A-Z]{10,}/g, '…');
}
function demandeMateriel(p, x) {
  const rep = p.questions.filter((q) => q.rep).map((q) => q.q.replace(/\s*\?$/, '') + ' : ' + q.rep);
  const prec = rep.concat(p.taches.filter(Boolean).length ? ['Étapes : ' + p.taches.filter(Boolean).join(' ; ')] : [], p.note ? [p.note] : []).join('. ');
  return { action: 'materiel', metier: nomMetier(p.metier === undefined ? 'elec' : p.metier), prestation: sansClient(p.titre, x).slice(0, 300), precisions: sansClient(prec, x).slice(0, 1500) };
}

// ---------- Tarifs publics : trouvés sur internet par le site de l'artisan, ils deviennent le prix client.
// Le prix d'achat est facultatif. Il sert à voir la marge et ne figure jamais sur le PDF.
const TVA = 1.2, PERIME = 30;
const joursDepuis = (t) => Math.floor((Date.parse(aujourdhui()) - Date.parse(t)) / 864e5);
const cleArticle = (l) => sansAccent(l.d).replace(/[^a-z0-9]+/g, ' ').trim() + '|' + sansAccent(l.u || '');
let achats = lireJson('achats.json', {});
const reprendreAchats = (lignes) => { for (const l of lignes) { const a = achats[cleArticle(l)]; if (a && l.achat == null) l.achat = a; } };
const aChercher = (p) => p.materiel.filter((l) => !l.client && l.d.trim() && (l.pu == null || (l.src && (joursDepuis(l.src.t) > PERIME || Calc.pieces(l)))));
// Le prix client est la moyenne des tarifs retenus.
function poserOffres(l, os) {
  const p = os.map((o) => o.prix); l.pu = Calc.moyenne(os);
  l.src = { urls: os.map((o) => o.url), sites: os.map((o) => o.site), exact: os.every((o) => o.exact), taxe: os.every((o) => o.taxe) ? 'TTC' : '', ecart: Math.max(...p) > 2 * Math.min(...p), t: aujourdhui() };
}
const douteux = (s) => !s.exact || !s.taxe || s.ecart || Calc.sources({ src: s }).length === 1;
// Cherche par lots de 8 articles. Un prix saisi pendant la recherche n'est pas remplacé.
async function chercherTarifs(p, x, lignes) {
  if (p.attente || !lignes.length) return;
  lignes.forEach(Calc.enLots);
  Object.defineProperty(p, 'attente', { value: 'tarifs', configurable: true, enumerable: false }); if (presentEst(p, x)) rafraichir();
  let trouves = 0, faits = 0, changes = 0, panne = null;
  for (let i = 0; i < lignes.length && !panne; i += 8) {
    const lot = lignes.slice(i, i + 8), r = await appelerIa({ action: 'tarifs', metier: nomMetier(p.metier === undefined ? 'elec' : p.metier), articles: lot.map((l) => { const n = sansClient(l.d, x).slice(0, 170); return Calc.tailleLot(l) ? { d: n + ' (boîte de 50 ou 100)', u: 'pièce' } : { d: n, u: l.u || '' }; }) });
    if (r.code !== 200 || !Array.isArray(r.j.tarifs)) { panne = r; break; }
    lot.forEach((l, k) => { faits++; if (l.pu != null && !l.src) return; const o = Calc.offresLot(l, (r.j.tarifs[k] || []).filter((z) => Number(z.prix) > 0));
      l.offres = o; if (!o.length) return; const av = l.src ? l.pu : null; poserOffres(l, Calc.comparables(o)); if (av != null && av !== l.pu) changes++; trouves++; });
  }
  delete p.attente; x.modifie = Date.now(); if (tous.includes(x)) garder('devis-' + x.id + '.json', x);
  if (trouves && !panne) chercherPhoto(p, x);
  if (panne && panne.code === 401) Ia.oublier();
  if (presentEst(p, x)) rafraichir();
  if (panne) toast(panne.code === 401 ? 'Ce téléphone n’est plus relié à ton site. Relie-le à nouveau.' : panne.code === 400 && panne.j.err === 'action' ? 'Ton site n’a pas encore la recherche de tarifs : sa mise à jour reste à faire.' : erreurIa(panne));
  else toast(trouves ? trouves + (trouves > 1 ? ' tarifs trouvés' : ' tarif trouvé') + ' sur ' + faits + '.' + (changes ? ' ' + pluriel(changes, 'prix').replace(/prixs$/, 'prix') + ' en changement.' : '') : 'Aucun tarif public trouvé. Précise la désignation ou saisis le prix.');
}
// Photo de l'article principal, prise sur la page de son tarif. Jamais celle d'un article seulement proche.
const articlePhoto = (p) => Calc.principaux(p).find((l) => l.src && l.src.exact);
async function chercherPhoto(p, x, dire) {
  const l = articlePhoto(p); if (!l || p.attentePhoto || (p.mini && p.mini.perso) || (Calc.miniature(p) && Calc.sources(l).includes(p.mini.url) && !dire)) return;
  Object.defineProperty(p, 'attentePhoto', { value: true, configurable: true, enumerable: false }); if (dire) rafraichir();
  let ok = false, r = null;
  for (const url of Calc.sources(l).slice(0, 3)) { // 3 pages au plus
    r = await appelerIa({ action: 'photo', url, article: sansClient(l.d, x).slice(0, 200) });
    try { if (r.code === 200 && r.j.image && !(p.mini && p.mini.perso)) { const id = uid(); if (garder('photo-' + id + '.txt', await reduire('data:;base64,' + r.j.image, 400, 'image/jpeg'))) { poserMini(p, { id, url }); x.modifie = Date.now(); if (tous.includes(x)) garder('devis-' + x.id + '.json', x); ok = true; } } } catch (e) { /* image illisible */ }
    if (ok || r.code !== 404) break;
  }
  delete p.attentePhoto; if (presentEst(p, x) && $('#voile').hidden && (ok || dire)) rafraichir();
  if (dire && !ok) toast(r.code === 404 || r.code === 200 ? 'Aucune photo utilisable sur ces sites. Mets la tienne.' : r.code === 400 ? 'Ton site n’a pas encore la recherche de photos : sa mise à jour reste à faire.' : erreurIa(r));
}
// Logo du site de l'artisan, repris tel quel. Un logo clair, fait pour un fond foncé, est posé sur le bleu du devis pour rester lisible.
async function logoDuSite(dire) {
  if (!Ia.relie() || (!dire && (profil.logo || profil.sansLogo))) return;
  const r = await appelerIa({ action: 'logo' });
  try { if (r.code !== 200) throw r;
    const i = new Image(); await new Promise((ok, non) => { i.onload = ok; i.onerror = non; i.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(r.j.svg); });
    const l = i.width || 300, h = i.height || 300, k = 900 / Math.max(l, h), c = document.createElement('canvas'), x = c.getContext('2d'), m = 40; c.width = Math.round(l * k) + 2 * m; c.height = Math.round(h * k) + 2 * m;
    x.drawImage(i, m, m, c.width - 2 * m, c.height - 2 * m); const o = x.getImageData(0, 0, c.width, c.height).data; let vus = 0, clairs = 0, a = c.width, b = c.height, e = 0, f = 0;
    for (let q = 0; q < o.length; q += 4) if (o[q + 3] > 40) { vus++; if (Math.min(o[q], o[q + 1], o[q + 2]) > 200) clairs++; const X = q / 4 % c.width, Y = Math.floor(q / 4 / c.width); a = Math.min(a, X); e = Math.max(e, X); b = Math.min(b, Y); f = Math.max(f, Y); }
    if (vus < 200) throw r;
    const fonce = clairs / vus > 0.4 && vus < 0.9 * (e - a + 1) * (f - b + 1), g = fonce ? m : 0, z = document.createElement('canvas'), y = z.getContext('2d'); z.width = e - a + 1 + 2 * g; z.height = f - b + 1 + 2 * g;
    if (fonce) { y.fillStyle = '#0F2A43'; y.fillRect(0, 0, z.width, z.height); } y.drawImage(c, a, b, e - a + 1, f - b + 1, g, g, e - a + 1, f - b + 1);
    profil.logo = z.toDataURL('image/png'); delete profil.sansLogo; garder('profil.json', profil); toast('Logo de ton site ajouté à tes devis.'); if (vue.nom === 'reglages') rafraichir();
  } catch (err) { if (dire) toast(r.code === 404 || r.code === 200 ? 'Aucun logo utilisable sur ton site. Ajoute ton fichier.' : r.code === 400 ? 'Ton site n’a pas encore cette fonction : sa mise à jour reste à faire.' : erreurIa(r)); }
}
function poserMini(p, m) { const a = p.mini; if (m) p.mini = m; else delete p.mini; if (a) nettoyerPhotos([a.id]); }
const idsPhotos = (p) => p.photos.map((x) => x.id).concat(p.mini ? [p.mini.id] : []);
const presentEst = (p, x) => d === x && vue.nom === 'prestation' && vue.p === p.id;
const margeLigne = (l) => (l.achat != null && l.pu != null ? Calc.r2((l.pu - l.achat) * l.qte) : null);
function origine(l) {
  const m = margeLigne(l), s = l.src;
  const n = s ? Calc.sources(l).length : 0, et = (t) => `<span class="et att">${t}</span> `;
  return (s ? `${n > 1 ? 'Prix moyen de ' + n + ' tarifs publics' : 'Tarif public'} (${esc((s.sites || [s.site]).join(', '))}), vu le ${Calc.dateFr(s.t)}. ${n === 1 ? et('Un seul tarif trouvé') : ''}${s.exact ? '' : et(n > 1 ? 'Articles proches' : 'Article proche')}${s.taxe ? '' : et('HT ou TTC non précisé')}${s.ecart ? et('Écart important') : ''}` : '')
    + (m == null ? '' : `<b${m < 0 ? ' style="color:var(--rouge)"' : ''}>${m < 0 ? 'Perte' : 'Ta marge'} : ${euros(Math.abs(m))}.</b> `);
}

// Sous chaque ligne de matériel : son total, ou l'alerte rouge s'il n'y a pas de prix.
function basLigne(l, i, cherche) {
  const lot = Calc.tailleLot(l) ? Calc.quantite(l) : '', prix = !l.client && l.pu != null;
  const alerte = l.client || prix || !l.d.trim() ? '' : cherche ? 'Recherche du tarif…' : `<span class="et refuse">${l.offres ? 'Aucun tarif public trouvé' : 'Sans prix, tarif pas encore cherché'}</span>`;
  return (lot || alerte || prix ? `<div class="r s"><span>${[lot, alerte].filter(Boolean).join(' ')}</span>${prix ? `<b class="tl">Total : ${euros(Calc.r2(l.qte * l.pu))}</b>` : ''}</div>` : '')
    + (l.client || (!l.src && !l.offres && l.pu == null) ? '' : `<div class="s"><span class="or">${origine(l)}</span><button class="ln" data-a="prixLigne" data-v="${i}">Source et marge</button></div>`);
}

// ---------- Réserves : une liste par devis, chaque réserve se souvient de sa prestation
const Reserves = {
  textes(x) {
    return (x.reserves || []).filter((r) => r.on).map((r) => { const p = r.src && x.prestations.find((q) => q.id === r.src); return (p ? p.titre + ' : ' : '') + r.txt; });
  },
  // Ajoute ou retire les réserves automatiques selon le contenu du devis, sans toucher aux choix déjà faits.
  accorder(x) {
    const auto = (cle, txt, utile) => {
      const k = x.reserves.findIndex((r) => r.auto === cle);
      if (utile && k < 0) x.reserves.unshift({ id: uid(), txt, on: true, auto: cle }); else if (!utile && k >= 0) x.reserves.splice(k, 1);
    };
    auto('amiante', Catalogue.RESERVE_AMIANTE, x.annee === 'Avant 1997' && x.prestations.some((p) => p.percage));
    auto('tableau', Catalogue.RESERVE_TABLEAU, x.prestations.some(estElec) && !x.prestations.some((p) => p.tableau));
    x.reserves = x.reserves.filter((r) => !r.src || x.prestations.some((p) => p.id === r.src));
  }
};
window.Reserves = Reserves;

// ---------- Création
function nouveauDevis(client) {
  const n = Math.max(1, Math.floor(Number(profil.prochain) || 1)), date = aujourdhui();
  d = { id: uid(), numero: date.slice(0, 4) + '-' + String(n).padStart(3, '0'), version: 1, statut: 'brouillon', date, modifie: Date.now(), titre: '',
    client: Object.assign({ nom: '', adresse: '', tel: '', email: '' }, client), annee: '', taux: profil.taux, marge: 0, acomptePct: profil.acomptePct, validite: profil.validite,
    deplacement: profil.deplacement, deplacementTarif: profil.deplacementTarif, prestations: [],
    reserves: Catalogue.RESERVES_GENERALES.map((txt) => ({ id: uid(), txt, on: true })), prepare: Catalogue.PREPARE.map((txt) => ({ txt, on: true })) };
  profil.prochain = n + 1; garder('profil.json', profil); sauver();
}
// Après l'ajout, « Retour » ramène à la liste des travaux, pas au choix du métier.
function ouvrirAjout(p) { while (pile.length && pile[pile.length - 1].nom === 'choisir') pile.pop(); aller('prestation', { p: p.id }, true); }
function ajouterPrestation(src, titre) {
  const m = src || {};
  const p = { id: uid(), ic: m.ic || '🛠️', titre: titre || m.titre || '', heures: m.heures || 0, forfait: m.forfait || 0, note: m.note || '', phrase: m.phrase || '', offert: false, option: false, valeurOfferte: 0,
    metier: src ? (m.metier === undefined ? 'elec' : m.metier) : (vue.metier || (MOTS_ELEC.test(titre) ? 'elec' : '')), percage: src ? !!m.percage : true, tableau: !!m.tableau, taches: (m.taches || []).slice(), photos: [],
    questions: (m.questions || []).map((q) => ({ q: q.q, choix: q.choix.slice(), rep: '' })),
    materiel: (m.materiel || []).map((l) => (typeof l === 'string' ? { d: l, qte: 1, pu: null, client: false, auto: l } : copie(l))) };
  reprendreAchats(p.materiel);
  d.prestations.push(p);
  for (const txt of m.reserves || []) d.reserves.push({ id: uid(), txt, on: true, src: p.id });
  for (const txt of m.prepare || []) if (!d.prepare.some((x) => x.txt === txt)) d.prepare.push({ txt, on: true });
  Reserves.accorder(d); sauver();
  return p;
}
const presta = () => d.prestations.find((p) => p.id === vue.p);

// ---------- Navigation
function aller(nom, o, remplace) { if (minuterie) sauver(); if (!remplace) pile.push(Object.assign({}, vue, { y: ($('main') || {}).scrollTop || 0 })); vue = Object.assign({ nom }, o); rendre(); }
function racine(nom) { if (minuterie) sauver(); pile = []; vue = { nom }; d = null; rendre(); }
function retour() {
  if (!$('#voile').hidden) { fermer(); return true; }
  if (!pile.length) { if (vue.nom === 'accueil' || vue.nom === 'bienvenue') return false; racine('accueil'); return true; }
  if (minuterie) sauver();
  const v = pile.pop(); vue = v; if (['accueil', 'modeles', 'reglages'].includes(v.nom)) d = null; rendre(); if ($('main')) $('main').scrollTop = v.y || 0; return true;
}
window.retour = retour;
function rendre() {
  const y = vue.garde ? $('main').scrollTop : 0;
  $('#app').innerHTML = VUES[vue.nom]();
  if (vue.garde) { $('main').scrollTop = y; vue.garde = false; }
  if (vue.nom === 'apercu') setTimeout(dessinerApercu, 30);
}
function rafraichir() { vue.garde = true; rendre(); }

// ---------- Fragments d'écran
const tete = (titre, sous, etape) => `<header>${pile.length ? '<button class="ret" data-a="retour">‹ Retour</button>' : ''}<h1>${esc(titre)}</h1>${sous ? `<p>${esc(sous)}</p>` : ''}${etape ? `<div class="etapes" aria-label="Étape ${etape} sur 4">${[1, 2, 3, 4].map((i) => `<i class="${i <= etape ? 'on' : ''}"></i>`).join('')}</div>` : ''}</header>`;
const onglets = (cur) => `<nav>${[['accueil', 'Devis'], ['modeles', 'Modèles'], ['reglages', 'Réglages']].map(([k, t]) => `<button data-a="onglet" data-v="${k}"${k === cur ? ' aria-current="page"' : ''}>${t}</button>`).join('')}</nav>`;
// data-m : chemin de la donnée modifiée (o: objet courant, d: devis, r: profil)
const champ = (lib, m, val, o = {}) => `<label>${esc(lib)}${o.long ? `<textarea data-m="${m}" placeholder="${esc(o.ex || '')}">${esc(val)}</textarea>` : `<input type="${o.type || 'text'}" ${o.num ? 'inputmode="decimal" data-n="1"' : ''} data-m="${m}" value="${esc(o.num ? (val == null || val === 0 && !o.zero ? '' : court(val)) : val)}" placeholder="${esc(o.ex || '')}" autocomplete="off">`}</label>`;
const puces = (act, choix, cur) => `<div class="pu">${choix.map((c) => { const [v, t] = Array.isArray(c) ? c : [c, c]; return `<button data-a="${act}" data-v="${esc(v)}" aria-pressed="${String(v) === String(cur)}">${esc(t)}</button>`; }).join('')}</div>`;
const bascule = (act, lib, on) => `<button class="sw" role="switch" aria-checked="${!!on}" data-a="${act}"><span>${esc(lib)}</span><i></i></button>`;
const coche = (act, v, lib, on) => `<button class="ck" role="checkbox" aria-checked="${!!on}" data-a="${act}" data-v="${v}"><i></i><span>${esc(lib)}</span></button>`;
const STATUTS = { brouillon: 'Brouillon', envoye: 'Envoyé', accepte: 'Accepté', refuse: 'Refusé', remplace: 'Remplacé' };
const nomClient = (x) => x.client.nom || 'Client à renseigner';
const pluriel = (n, mot) => n + ' ' + mot + (n > 1 ? 's' : '');

const VUES = {
  bienvenue: () => tete('Bienvenue', 'Quelques points à vérifier, puis ton premier devis.') + `<main>
    <div class="c">${champ('Nom de ton entreprise', 'r.raison', profil.raison, { ex: 'Entreprise Dupont' })}${champ('Taux journalier (7 h), en €', 'r.taux', profil.taux, { num: 1 })}${champ('Numéro de ton prochain devis', 'r.prochain', profil.prochain, { num: 1 })}
    <p class="s">Reprends la suite de tes devis actuels pour ne pas avoir deux fois le même numéro.</p></div>
    <div class="c">${choixMetiers()}</div>
    <p class="s">SIRET, assurance, IBAN et logo se remplissent dans Réglages. Tes devis et tes clients restent sur ce téléphone.</p></main>
    <footer><button class="b p" data-a="commencer">Commencer</button></footer>`,

  accueil: () => {
    const f = (vue.cherche || '').toLowerCase();
    const l = tous.filter((x) => !f || (nomClient(x) + ' ' + x.numero + ' ' + x.client.adresse + ' ' + x.titre).toLowerCase().includes(f));
    const carte = (x) => { const c = calcul(x); return `<button class="c" data-a="ouvrir" data-v="${x.id}"><div class="r b0"><b>${esc(nomClient(x))}</b><span class="et ${x.statut}">${STATUTS[x.statut]}</span></div><div class="r b0 s" style="margin-top:4px"><span>${esc(x.numero)}${x.version > 1 ? ' v' + x.version : ''} · ${pluriel(x.prestations.length, 'prestation')}</span><span class="px" style="color:var(--encre)">${euros(c.total)}</span></div></button>`; };
    const bloc = (t, s) => { const g = l.filter((x) => s.includes(x.statut)); return g.length ? `<h2>${t}</h2>` + g.map(carte).join('') : ''; };
    const manque = !profil.siret || !profil.assurance;
    return tete('Mes devis', profil.raison) + `<main><button class="b p" data-a="nouveau">Nouveau devis</button>
      ${manque && tous.length ? '<button class="c" data-a="onglet" data-v="reglages"><b>Complète tes réglages</b><div class="s">Il manque ton SIRET ou ton assurance sur les devis.</div></button>' : ''}
      ${tous.length > 4 || f ? `<label>Rechercher<input type="search" id="cherche" value="${esc(vue.cherche || '')}" placeholder="Client, ville ou numéro"></label>` : ''}
      <div id="liste">${VUES.listeDevis(bloc, l)}</div></main>` + onglets('accueil');
  },
  listeDevis: (bloc, l) => (l.length ? bloc('En cours', ['brouillon']) + bloc('Envoyés', ['envoye']) + bloc('Acceptés', ['accepte']) + bloc('Refusés et remplacés', ['refuse', 'remplace'])
    : `<div class="vide"><b>${tous.length ? 'Aucun résultat' : 'Aucun devis pour le moment'}</b>${tous.length ? 'Essaie un autre nom ou un autre numéro.' : 'Le premier prend quelques minutes : le client, les travaux, le PDF.'}</div>`),

  client: () => tete('Le client', 'Devis ' + d.numero, 1) + `<main><div class="c">${champ('Nom et prénom', 'd.client.nom', d.client.nom, { ex: 'DUPONT Marie' })}${champ('Adresse du chantier', 'd.client.adresse', d.client.adresse, { ex: 'Rue, code postal, ville' })}
      <div class="duo">${champ('Téléphone', 'd.client.tel', d.client.tel, { type: 'tel' })}${champ('E-mail', 'd.client.email', d.client.email, { type: 'email' })}</div></div>
      <div class="c"><b>Logement construit</b>${puces('annee', ['Avant 1997', 'Après 1997', 'Je ne sais pas'], d.annee)}${champ('Objet du devis (facultatif)', 'd.titre', d.titre, { ex: 'Éclairage du jardin' })}</div>
      <div class="c">${champ('Ton taux journalier pour ce devis, en €', 'd.taux', d.taux, { num: 1 })}</div></main>
      <footer><button class="b p" data-a="versTravaux">Continuer vers les travaux</button></footer>`,

  travaux: () => { const c = calcul(d); return tete('Les travaux', nomClient(d), 2) + `<main>${d.prestations.map((p, i) => cartePresta(p, i, c)).join('') || '<div class="vide"><b>Que fais-tu chez ce client ?</b>Ajoute une prestation, tu la détailleras ensuite.</div>'}
      <button class="b t" data-a="choisir">Ajouter une prestation</button></main>
      <footer>${pied(c)}<button class="b p" data-a="versDevis"${d.prestations.length ? '' : ' disabled style="opacity:.45"'}>Voir le devis</button></footer>`; },

  choisir: () => tete(vue.metier ? nomMetier(vue.metier) : 'Quelle prestation ?', nomClient(d)) + `<main><label>${vue.metier ? 'Cherche, ou écris la tienne' : 'Cherche dans tous les métiers, ou écris la tienne'}<input type="text" id="libre" value="${esc(vue.cherche || '')}" placeholder="Remplacer la baignoire" autocomplete="off"></label><div id="resultats">${VUES.resultats()}</div></main>`,
  resultats: () => {
    const t = (vue.cherche || '').trim(), tousMots = sansAccent(t).split(/[^a-z0-9]+/).filter((x) => x.length > 2 || /\d/.test(x)).map((x) => (x.length > 4 ? x.replace(/(er|es|e|s|x)$/, '') : x));
    // « remplacer la baignoire » cherche « baignoire » : le verbe ne compte que s'il est seul.
    const utiles = tousMots.filter((k) => !/^(rempla|pos[er]?$|install|chang|refai|refec|creer|creat|faire|ajout|repar|depos|avec|pour|dans|les|des|une|sur)/.test(k)), mots = utiles.length ? utiles : tousMots;
    const bout = (m, a) => `<button data-a="${a}" data-v="${m.id}"><span aria-hidden="true">${m.ic}</span>${esc(m.titre)}</button>`, grille = (l, a) => `<div class="gr">${l.map((m) => bout(m, a)).join('')}</div>`;
    const dans = (m) => !vue.metier || (m.metier === undefined ? 'elec' : m.metier) === vue.metier;
    const note = (m) => { const x = sansAccent(m.titre + ' ' + nomMetier(m.metier)), y = sansAccent((m.taches || []).join(' ')); return mots.reduce((n, k) => n + (x.includes(k) ? 3 : y.includes(k) ? 1 : 0), 0); };
    const tri = (l) => (mots.length ? l.map((m) => [note(m), m]).filter((x) => x[0] > 0).sort((p, q) => q[0] - p[0]).slice(0, 12).map((x) => x[1]) : l);
    const mod = tri(modeles.filter(dans)), cat = tri(Catalogue.C.filter(dans));
    return (t ? `<button class="b p" data-a="ajouterLibre">Ajouter « ${esc(t.length > 60 ? t.slice(0, 60) + '…' : t)} »</button>` : '') + (mod.length ? '<h2>Mes modèles</h2>' + grille(mod, 'ajouterModele') : '')
      + (mots.length || vue.metier ? (cat.length ? `<h2>${mots.length ? 'Prestations proches' : 'Prestations courantes'}</h2>` + grille(cat, 'ajouterCat') : '')
        : '<h2>Choisis un métier</h2><div class="gr">' + metiersTries().map(([k, ic, n]) => `<button data-a="metier" data-v="${k}"><span aria-hidden="true">${ic}</span>${esc(n)}</button>`).join('') + '</div>');
  },

  prestation: () => { const p = presta(), c = Calc.prestation(p, d.taux, d.marge);
    return tete(p.titre || 'Prestation', nomClient(d)) + `<main>
      <div class="c">${champ('Intitulé sur le devis', 'o.titre', p.titre)}</div>
      ${p.questions.length ? `<div class="c"><b>À voir avec le client</b>${p.questions.map((q, i) => `<div><span class="s">${esc(q.q)}</span><div class="pu">${q.choix.map((x) => `<button data-a="rep" data-i="${i}" data-v="${esc(x)}" aria-pressed="${q.rep === x}">${esc(x)}</button>`).join('')}<button data-a="repAutre" data-i="${i}" aria-pressed="${!!q.rep && !q.choix.includes(q.rep)}">${q.rep && !q.choix.includes(q.rep) ? esc(q.rep) : 'Autre'}</button></div></div>`).join('')}</div>` : ''}
      <div class="c"><div class="r"><b>Durée</b><div class="pas"><button data-a="h-" aria-label="Retirer une demi-heure">−</button><input type="text" inputmode="decimal" data-n="1" data-m="o.heures" id="heures" value="${p.heures ? court(p.heures) : ''}" placeholder="0" aria-label="Durée en heures"><span>h</span><button data-a="h+" aria-label="Ajouter une demi-heure">+</button></div></div>${puces('heures', [[1, '1 h'], [3.5, '½ jour'], [7, '1 jour'], [10.5, '1,5 jour'], [14, '2 jours'], [21, '3 jours']], p.heures)}</div>
      <div class="c"><b>Matériel</b>${p.attente ? `<button class="b" disabled>${p.attente === 'tarifs' ? 'Recherche des tarifs publics…' : 'DeepSeek prépare la liste…'}</button>` : `<button class="b" data-a="ia">${p.propose ? 'Voir la liste de DeepSeek' : 'Demander la liste à DeepSeek'}</button>`}${!p.attente && aChercher(p).length ? '<button class="b" data-a="tarifs">Chercher les tarifs publics</button>' : ''}${champ('Montant global de matériel, en €', 'o.forfait', p.forfait, { num: 1, ex: '0' })}<p class="s">Ou détaille ligne par ligne. Le client ne voit que le prix de la prestation.</p>
        ${p.materiel.map((l, i) => `<div class="li"><input type="text" data-m="o.materiel.${i}.d" value="${esc(l.d)}" aria-label="Désignation" placeholder="Désignation"><button class="x" data-a="supMat" data-v="${i}" aria-label="Retirer ${esc(l.d)}">✕</button><div class="qp"><input type="text" inputmode="decimal" data-n="1" data-m="o.materiel.${i}.qte" value="${court(l.qte)}" aria-label="Quantité${l.u ? ' en ' + esc(l.u) : ''}"><input type="text" inputmode="decimal" data-n="nul" data-m="o.materiel.${i}.pu" value="${l.pu == null ? '' : court(l.pu)}" placeholder="Prix client €${l.u ? ' / ' + esc(l.u) : ''}" aria-label="Prix unitaire"${l.client ? ' disabled' : ''}><button class="et ${l.client ? 'att' : ''}" style="border:0;min-height:44px" data-a="matClient" data-v="${i}">${l.client ? 'Client fournit' : 'Je fournis'}</button></div><div class="sp" data-b="${i}">${basLigne(l, i, p.attente === 'tarifs')}</div></div>`).join('')}
        <button class="b t" data-a="ajMat">Ajouter une ligne</button></div>
      <div class="c"><b>Ce qui sera réalisé</b>${p.taches.map((t, i) => `<div class="li"><input type="text" data-m="o.taches.${i}" value="${esc(t)}" aria-label="Étape ${i + 1}"><button class="x" data-a="supTache" data-v="${i}" aria-label="Retirer cette étape">✕</button></div>`).join('')}<button class="b t" data-a="ajTache">Ajouter une étape</button>${champ('Ce que comprend la prestation, en une phrase', 'o.phrase', p.phrase || '', { long: 1, ex: Calc.comprendAuto(p) || 'Cette prestation comprend…' })}${champ('Précision écrite sur le devis (facultatif)', 'o.note', p.note, { long: 1 })}</div>
      <div class="c"><b>Miniature sur le devis</b>${Calc.miniature(p) ? `<div class="r"><img class="mini" alt="Miniature" src="${Disque.lire('photo-' + p.mini.id + '.txt') || ''}"><span class="s">${p.mini.perso ? 'Ta photo.' : 'Photo de l’article chiffré, prise sur la page de son tarif.'}</span></div>` : `<p class="s">${articlePhoto(p) ? 'L’appli peut reprendre la photo de l’article principal.' : 'Mets ta photo. L’appli en trouve une quand le tarif de l’article exact est connu.'}</p>`}
        ${!Calc.miniature(p) && articlePhoto(p) && Ia.relie() ? `<button class="b" data-a="miniWeb"${p.attentePhoto ? ' disabled' : ''}>${p.attentePhoto ? 'Recherche de la photo…' : 'Chercher la photo de l’article'}</button>` : ''}<div class="duo"><button class="b n" data-a="miniPerso">Mettre ma photo</button>${Calc.miniature(p) ? '<button class="b n" data-a="miniSup">Retirer</button>' : ''}</div></div>
      <div class="c"><b>Photos du chantier</b><div class="ph">${p.photos.map((x) => `<button data-a="photo" data-v="${x.id}"><img alt="${esc(x.legende || 'Photo')}" src="${Disque.lire('photo-' + x.id + '.txt') || ''}"></button>`).join('')}</div><button class="b t" data-a="ajPhoto">Ajouter une photo</button></div>
      <div class="c">${bascule('option', 'Option, hors total', p.option)}${bascule('offert', 'Offerte au client', p.offert)}${p.offert ? champ('Valeur affichée barrée, en €', 'o.valeurOfferte', p.valeurOfferte, { num: 1 }) : ''}${bascule('percage', 'Je perce ou je dépose', p.percage)}</div>
      <button class="b n" data-a="modele">Enregistrer dans mes modèles</button><button class="b d" data-a="supPresta">Supprimer cette prestation</button></main>
      <footer><div class="r b0"><span class="s" id="detail">${detail(p, c)}</span><span class="px" id="prix" style="font-size:22px">${euros(c.prix)}</span></div><button class="b p" data-a="retour">Terminé</button></footer>`; },

  devis: () => { const c = calcul(d), fige = d.statut !== 'brouillon', nr = d.reserves.filter((r) => r.on).length, np = d.prepare.filter((x) => x.on).length;
    return tete(nomClient(d), 'Devis ' + d.numero + ', version ' + d.version, 3) + `<main>
      ${fige ? `<div class="c"><div class="r"><b>Devis ${STATUTS[d.statut].toLowerCase()}</b><span class="et ${d.statut}">${STATUTS[d.statut]}</span></div>${d.statut === 'remplace' ? '<p class="s">Une version plus récente existe.</p>' : `${puces('statut', [['envoye', 'Envoyé'], ['accepte', 'Accepté'], ['refuse', 'Refusé']], d.statut)}<button class="b" data-a="version">Modifier : créer la version ${d.version + 1}</button>`}</div>` : ''}
      ${d.prestations.map((p, i) => cartePresta(p, i, c, fige)).join('')}
      ${fige ? '' : '<button class="b t" data-a="choisir">Ajouter une prestation</button>'}
      <div class="c"><div class="r b0"><b>Total</b><span class="px" style="font-size:24px">${euros(c.total)}</span></div><div class="r b0 s"><span>Matériel compris</span><span>${euros(c.materiel)}, ${c.partMateriel} %</span></div>${c.margeMateriel ? `<div class="r b0 s"><span>Ta marge sur le matériel <span class="et">Toi seul</span></span><span>${euros(Math.abs(c.margeMateriel)).replace(/^/, c.margeMateriel < 0 ? '− ' : '')}</span></div>` : ''}<div class="r b0 s"><span>À la validation</span><span>${euros(c.acompte)}</span></div><div class="r b0 s"><span>À la livraison</span><span>${euros(c.solde)}</span></div>
        ${c.acompteReleve ? '<p class="s"><span class="et att">Acompte relevé</span> Il a été monté pour couvrir le matériel à acheter.</p>' : ''}</div>
      ${fige ? '' : `<div class="c"><b>Acompte</b>${puces('acompte', [[30, '30 %'], [40, '40 %'], [50, '50 %'], [60, '60 %']], d.acomptePct)}<b style="display:block;margin-top:14px">Déplacement</b>${puces('deplacement', [['offert', 'Offert, affiché barré'], ['facture', 'Facturé'], ['aucun', 'Ne pas afficher']], d.deplacement)}${d.deplacement === 'aucun' ? '' : champ('Prix par jour de chantier, en €', 'd.deplacementTarif', d.deplacementTarif, { num: 1 })}<b style="display:block;margin-top:14px">Validité</b>${puces('validite', [[15, '15 jours'], [30, '30 jours'], [60, '60 jours']], d.validite)}${profil.iban ? bascule('rib', 'Afficher mon IBAN', d.afficherRib !== false) : ''}</div>
      <button class="c r" style="display:flex" data-a="reserves"><b>Réserves</b><span class="et att">${pluriel(nr, 'cochée')} ›</span></button>
      <button class="c r" style="display:flex" data-a="prepare"><b>Ce que le client prépare</b><span class="et">${np} ›</span></button>
      <button class="c r" style="display:flex" data-a="modifClient"><b>Client et taux journalier</b><span class="et">${euros(d.taux)} / jour ›</span></button>`}
      <div class="duo"><button class="b n" data-a="dupliquer">Dupliquer</button><button class="b d" data-a="supDevis">Supprimer</button></div></main>
      <footer><button class="b p" data-a="apercu">Voir le PDF</button></footer>`; },

  reserves: () => tete('Réserves', 'Décoche celles qui ne te protègent de rien.') + `<main><div class="c">${d.reserves.map((r) => { const p = r.src && d.prestations.find((x) => x.id === r.src); return coche('cocheR', r.id, (p ? p.titre + ' : ' : '') + r.txt, r.on); }).join('')}</div>
      <label>Ajouter une réserve<textarea id="ajout" placeholder="Courte et précise"></textarea></label><button class="b" data-a="ajReserve">Ajouter la réserve</button></main><footer><button class="b p" data-a="retour">Terminé</button></footer>`,

  prepare: () => tete('Ce que le client prépare', nomClient(d)) + `<main><div class="c">${d.prepare.map((x, i) => coche('cocheP', i, x.txt, x.on)).join('')}</div>
      <label>Ajouter une ligne<input type="text" id="ajout" autocomplete="off"></label><button class="b" data-a="ajPrepare">Ajouter la ligne</button></main><footer><button class="b p" data-a="retour">Terminé</button></footer>`,

  apercu: () => tete('Le PDF', nomClient(d), 4) + `<main><div id="alertes">${alertes()}</div><div class="pg" id="pages"><p class="s">Préparation du PDF…</p></div></main>
      <footer><button class="b p" data-a="partager">Envoyer au client</button><button class="b" data-a="enregistrerPdf">Enregistrer sur le téléphone</button></footer>`,

  modeles: () => tete('Mes modèles', 'Tes prestations avec leur durée et leur matériel.') + `<main>${modeles.map((m) => `<div class="c r"><div><b>${m.ic} ${esc(m.titre)}</b><div class="s">${duree(m.heures)}, matériel ${euros(Calc.materiel(m))}</div></div><button class="b d" style="width:auto" data-a="supModele" data-v="${m.id}">Supprimer</button></div>`).join('') || '<div class="vide"><b>Aucun modèle pour le moment</b>Dans une prestation, touche « Enregistrer dans mes modèles ». Tu la retrouveras ici, déjà chiffrée.</div>'}</main>` + onglets('modeles'),

  reglages: () => { const e1 = profil.siret && !Calc.siretValide(profil.siret), e2 = profil.iban && !Calc.ibanValide(profil.iban);
    return tete('Réglages', 'Ces informations s’impriment sur tes devis.') + `<main>
      <h2>Mon entreprise</h2><div class="c">${champ('Nom de l’entreprise', 'r.raison', profil.raison)}${champ('Ton nom', 'r.nom', profil.nom)}${champ('Activité écrite sous le nom (facultatif)', 'r.metier', profil.metier, { ex: 'Rénovation tous corps d’état' })}${champ('Adresse', 'r.adresse', profil.adresse)}<div class="duo">${champ('Téléphone', 'r.tel', profil.tel, { type: 'tel' })}${champ('E-mail', 'r.email', profil.email, { type: 'email' })}</div>${champ('SIREN ou SIRET', 'r.siret', profil.siret, { type: 'tel' })}<div class="err" id="eSiret"${e1 ? '' : ' hidden'}>Ce numéro ne passe pas le contrôle : vérifie la saisie.</div>${champ('Assurance : assureur, contrat, zone couverte', 'r.assurance', profil.assurance, { long: 1 })}
        ${profil.logo ? `<div class="r"><img src="${profil.logo}" alt="Logo" style="height:64px;max-width:160px;object-fit:contain"><button class="b d" style="width:auto" data-a="supLogo">Retirer</button></div>` : `${Ia.relie() ? '<button class="b" data-a="logoSite">Reprendre le logo de mon site</button>' : ''}<button class="b t" data-a="logo">Ajouter mon logo</button>`}</div>
      <h2>Mes métiers</h2><div class="c">${choixMetiers()}</div>
      <h2>Matériel et tarifs par DeepSeek</h2><div class="c">${Ia.relie() ? '<div class="r"><b>Appli reliée à ton site</b><span class="et ok">Active</span></div><button class="b n" data-a="delier">Couper la liaison</button>' : '<p class="s">Relie l’appli à ton site : ta clé DeepSeek y est déjà et n’en sort pas.</p><button class="b" data-a="relier">Relier l’appli</button>'}<p class="s">DeepSeek reçoit seulement le métier, la prestation, tes précisions et le nom des articles dont il cherche le tarif public. Le nom, l’adresse et les coordonnées du client ne sont pas envoyés.</p></div>
      <h2>Mes prix</h2><div class="c">${champ('Taux journalier (7 h), en €', 'r.taux', profil.taux, { num: 1 })}<div><b>Déplacement</b>${puces('rDep', [['offert', 'Offert'], ['facture', 'Facturé'], ['aucun', 'Ne pas afficher']], profil.deplacement)}</div>${champ('Déplacement par jour de chantier, en €', 'r.deplacementTarif', profil.deplacementTarif, { num: 1 })}${champ('Numéro du prochain devis', 'r.prochain', profil.prochain, { num: 1 })}</div>
      <h2>Virement</h2><div class="c">${champ('Titulaire du compte', 'r.titulaire', profil.titulaire)}${champ('IBAN', 'r.iban', profil.iban)}<div class="err" id="eIban"${e2 ? '' : ' hidden'}>Cet IBAN ne passe pas le contrôle : vérifie la saisie.</div>${champ('BIC', 'r.bic', profil.bic)}</div>
      <h2>Textes</h2><div class="c">${champ('Message envoyé avec le devis', 'r.message', profil.message, { long: 1 })}${champ('Mentions ajoutées en fin de devis', 'r.mentions', profil.mentions, { long: 1 })}</div>
      <h2>Sauvegarde</h2><div class="c"><p class="s">Tes devis sont seulement sur ce téléphone. Fais une sauvegarde de temps en temps et range-la ailleurs, par exemple sur ton Drive.</p><button class="b" data-a="sauvegarde">Sauvegarder mes données</button><button class="b n" data-a="restaurer">Restaurer une sauvegarde</button></div></main>` + onglets('reglages'); }
};
const choixMetiers = () => `<b>Tes métiers</b><p class="s">Ils passent en premier. Les autres restent disponibles.</p><div class="pu">${Catalogue.METIERS.map(([k, ic, n]) => `<button data-a="monMetier" data-v="${k}" aria-pressed="${profil.metiers.includes(k)}">${ic} ${esc(n)}</button>`).join('')}</div>`;
function detail(p, c) { return `${duree(p.heures)}, matériel ${euros(c.materiel)}${c.sansPrix ? `<br><span class="et att">${pluriel(c.sansPrix, 'ligne')} sans prix</span>` : ''}`; }
function pied(c) { return `<div class="r b0"><span class="s">Total</span><span class="px" style="font-size:22px">${euros(c.total)}</span></div>`; }
function cartePresta(p, i, c, fige) {
  const l = c.lignes.concat(c.options).find((x) => x.i === i);
  const corps = `<div class="r b0"><b>${p.ic} ${esc(p.titre || 'Sans titre')}</b><span class="px">${p.offert ? 'Offert' : euros(l.prix)}</span></div><div class="s" style="margin-top:4px">${duree(p.heures)}, matériel ${euros(l.materiel)}${p.option ? ' <span class="et envoye">Option</span>' : ''}${l.sansPrix ? ` <span class="et att">${pluriel(l.sansPrix, 'ligne')} sans prix</span>` : ''}</div>`;
  return fige ? `<div class="c">${corps}</div>` : `<button class="c" data-a="modifier" data-v="${p.id}">${corps}</button>`;
}
// Points à relire avant l'envoi. Aucun ne bloque.
function alertes() {
  const c = calcul(d), a = [], nz = d.prestations.filter((p) => !p.heures && !p.offert).map((p) => p.titre);
  if (!profil.logo) a.push('Ton logo manque : ajoute-le dans Réglages.');
  if (!d.client.nom) a.push('Le nom du client est vide.');
  if (!d.taux) a.push('Le taux journalier est à zéro.');
  if (nz.length) a.push('Durée à saisir : ' + nz.join(', ') + '.');
  if (c.sansPrix) a.push(pluriel(c.sansPrix, 'ligne') + ' de matériel sans prix : le total est trop bas.');
  const lg = d.prestations.filter((p) => !p.offert).flatMap((p) => p.materiel.filter((l) => !l.client)), dire = (n, un, pl) => { if (n) a.push(n > 1 ? n + ' ' + pl : '1 ' + un); };
  const sansPhrase = d.prestations.filter((p) => !Calc.comprend(p)).map((p) => p.titre), sansMini = d.prestations.filter((p) => !Calc.miniature(p)).map((p) => p.titre);
  if (sansPhrase.length) a.push('Phrase « comprend » à écrire : ' + sansPhrase.join(' ; ') + '.');
  if (sansMini.length) a.push('Sans miniature : ' + sansMini.join(' ; ') + '.');
  dire(lg.filter((l) => l.src && douteux(l.src)).length, 'prix d’article à vérifier : un seul tarif, article proche ou écart important.', 'prix d’articles à vérifier : un seul tarif, articles proches ou écart important.');
  dire(lg.filter((l) => l.src && joursDepuis(l.src.t) > PERIME).length, 'tarif public date de plus de 30 jours.', 'tarifs publics datent de plus de 30 jours.');
  const perte = lg.filter((l) => margeLigne(l) < 0).map((l) => l.d); if (perte.length) a.push('Vendu moins cher que ton achat : ' + perte.join(' ; ') + '.');
  if (!profil.siret || !Calc.siretValide(profil.siret)) a.push('SIREN ou SIRET absent ou incorrect dans Réglages.');
  if (!profil.adresse) a.push('Ton adresse manque dans Réglages.');
  if (!profil.assurance) a.push('Ton assurance manque dans Réglages.');
  const hors = profil.metiers.length ? [...new Set(d.prestations.map((p) => (p.metier === undefined ? 'elec' : p.metier)))].filter((k) => k && !profil.metiers.includes(k)).map(nomMetier) : [];
  if (hors.length) a.push('Hors de tes métiers habituels : ' + hors.join(' ; ') + '. Vérifie que ton assurance couvre ces travaux.');
  if (profil.iban && !Calc.ibanValide(profil.iban)) a.push('Ton IBAN ne passe pas le contrôle.');
  return a.length ? `<div class="c"><span class="et att">À vérifier avant l’envoi</span>${a.map((x) => `<div>${esc(x)}</div>`).join('')}</div>` : '';
}

// ---------- PDF
let pdfPret = null;
function fabriquer() {
  const photos = {};
  for (const p of d.prestations) { const m = Calc.miniature(p), t = m && Disque.lire('photo-' + m.id + '.txt'); if (t) photos[m.id] = t; }
  for (const p of d.prestations) for (const x of p.photos) { const t = Disque.lire('photo-' + x.id + '.txt'); if (t) photos[x.id] = t; }
  const r = Pdf.genere({ devis: d, profil, calcul: calcul(d), photos, Calc });
  r.b64 = r.doc.output('datauristring').split('base64,')[1];
  return r;
}
function dessinerApercu() {
  const z = $('#pages'); if (!z) return;
  try { pdfPret = fabriquer(); } catch (e) { pdfPret = null; z.innerHTML = `<p class="err">Le PDF n’a pas pu être créé : ${esc(e.message)}</p>`; return; }
  let im = []; if (window.Natif) { try { im = JSON.parse(Natif.pages(pdfPret.b64)); } catch (e) { im = []; } }
  z.innerHTML = `<p class="s">${esc(pdfPret.fichier)}, ${pluriel(pdfPret.pages, 'page')}</p>` + im.map((s, i) => `<img alt="Page ${i + 1}" src="${s}">`).join('');
}

// ---------- Photos : réduites avant d'être gardées
function reduire(f, cote, type) {
  return new Promise((ok, non) => { const charger = (src) => { const i = new Image(); i.onerror = non; i.onload = () => {
    const k = Math.min(1, cote / Math.max(i.width, i.height)), c = document.createElement('canvas'); c.width = Math.max(1, Math.round(i.width * k)); c.height = Math.max(1, Math.round(i.height * k));
    const x = c.getContext('2d'); if (type === 'image/jpeg') { x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); } x.drawImage(i, 0, 0, c.width, c.height); ok(c.toDataURL(type, 0.8)); }; i.src = src; };
    if (typeof f === 'string') return charger(f);
    const l = new FileReader(); l.onerror = non; l.onload = () => charger(l.result); l.readAsDataURL(f); });
}
function choisirFichier(accept, multiple) {
  return new Promise((ok) => { const f = $('#fichier'); f.value = ''; f.accept = accept; f.multiple = !!multiple; f.onchange = () => ok([...f.files]); f.click(); });
}
// Une photo peut servir à deux versions d'un devis : le fichier n'est effacé que s'il n'est plus utilisé.
function nettoyerPhotos(ids) { for (const id of ids) if (!tous.some((x) => x.prestations.some((p) => idsPhotos(p).includes(id)))) Disque.supprimer('photo-' + id + '.txt'); }

// ---------- Fenêtres
function feuille(html, brancher) { const v = $('#voile'); v.innerHTML = `<div role="dialog" aria-modal="true">${html}</div>`; v.hidden = false; brancher && brancher(v); }
function fermer() { $('#voile').hidden = true; $('#voile').innerHTML = ''; }
function confirmer(titre, texte, bouton, suite) { feuille(`<h3>${esc(titre)}</h3><p>${esc(texte)}</p><button class="b d" id="oui">${esc(bouton)}</button><button class="b n" data-a="fermer">Annuler</button>`, () => { $('#oui').onclick = () => { fermer(); suite(); }; }); }
function demander(titre, val, bouton, suite) { feuille(`<h3>${esc(titre)}</h3><input type="text" id="rep" value="${esc(val)}" aria-label="${esc(titre)}"><button class="b p" id="oui">${esc(bouton)}</button><button class="b n" data-a="fermer">Annuler</button>`, () => { $('#rep').focus(); $('#oui').onclick = () => { const t = $('#rep').value.trim(); fermer(); suite(t); }; }); }
let tt; function toast(s) { const t = $('#toast'); t.textContent = s; t.classList.add('on'); clearTimeout(tt); tt = setTimeout(() => t.classList.remove('on'), 3200); }

// Liste proposée par DeepSeek : rien n'entre dans le devis sans l'accord de l'artisan, et le prix reste à saisir.
function compterListe(p) { const n = p.propose.l.filter((l) => l.on).length, b = $('#oui'); b.textContent = n ? 'Ajouter ' + pluriel(n, 'ligne') : 'Ne rien ajouter'; }
function montrerListe(p) {
  const groupe = (t, petit) => { const g = p.propose.l.map((l, i) => [l, i]).filter(([l]) => l.petit === petit); return g.length ? `<b>${t}</b><div>${g.map(([l, i]) => coche('cocheM', i, Calc.quantite(l) + ' · ' + l.d, l.on)).join('')}</div>` : ''; };
  feuille(`<h3>Matériel proposé par DeepSeek</h3><p>Relis les quantités : l’IA peut se tromper. Les tarifs publics sont cherchés ensuite.</p>${groupe('Matériel', false)}${groupe('Petites fournitures', true)}${p.propose.h.length ? `<div class="c"><span class="et att">À vérifier</span>${p.propose.h.map((h) => `<div class="s">${esc(h)}</div>`).join('')}</div>` : ''}${p.propose.c && !Calc.comprend(p) ? `<div class="c"><b>Phrase pour le devis</b><div class="s">${esc(p.propose.c)} Tu pourras la corriger.</div></div>` : ''}<button class="b p" id="oui"></button><button class="b n" id="autre">Demander une autre liste</button>`, () => {
    compterListe(p);
    $('#autre').onclick = () => { delete p.propose; fermer(); sauver(); ACT.ia(); };
    $('#oui').onclick = () => {
      const pris = p.propose.l.filter((l) => l.on);
      // Les lignes de départ jamais touchées laissent la place à la liste.
      if (pris.length) p.materiel = p.materiel.filter((l) => !(l.auto && l.auto === l.d && (l.pu == null || l.src) && l.qte === 1 && !l.client));
      const deja = new Set(p.materiel.map((l) => sansAccent(l.d)));
      const neuves = pris.filter((l) => !deja.has(sansAccent(l.d))).map((l) => ({ d: l.d, qte: l.qte, u: l.u, ...(l.pieces ? { pieces: l.pieces } : {}), pu: null, client: false, petit: l.petit })); reprendreAchats(neuves); p.materiel.push(...neuves);
      if (p.propose.c && !Calc.comprend(p)) p.phrase = p.propose.c;
      delete p.propose; fermer(); sauver(); rafraichir(); if (neuves.length) chercherTarifs(p, d, neuves.map((l) => p.materiel[p.materiel.indexOf(l)]));
    }; });
}

// Source d'un prix, autres tarifs trouvés, et prix d'achat pour voir la marge
function detailPrix(p, l) {
  const x = d, o = l.offres || [];
  feuille(`<h3>${esc(l.d || 'Article')}</h3>${o.length ? '<p id="moy"></p>' : ''}${o.map((z, i) => `<div class="of"><button class="ck" role="checkbox" aria-checked="${Calc.sources(l).includes(z.url)}" data-o="${i}"><i></i><span><b>${euros(z.prix)}${l.u ? ' / ' + esc(l.u) : ''}</b>, ${esc(z.site)}${z.exact ? '' : ' <span class="et att">Article proche</span>'}<br><span class="s">${esc(z.article)}. Affiché ${euros(z.affiche)}${z.taxe ? ' ' + z.taxe : ', HT ou TTC non précisé'}${z.contenance > 1 ? ' pour ' + court(z.contenance) : ''}.</span></span></button><button class="ln" data-p="${i}">Voir la page</button></div>`).join('')}
    <div class="duo"><label>Ton prix d’achat (facultatif)<input type="text" inputmode="decimal" id="ach" value="${l.achat == null ? '' : court(l.achat / TVA)}"></label><div class="pu" style="align-self:end"><button id="aHt" aria-pressed="true">HT</button><button id="aTtc" aria-pressed="false">TTC</button></div></div><p class="s" id="mg"></p><button class="b p" id="oui">Enregistrer</button>${Ia.relie() ? '<button class="b n" id="enc">Chercher à nouveau</button>' : ''}<button class="b n" data-a="fermer">Annuler</button>`, () => {
    let ttc = false, touche = false; const pris = () => o.filter((z, i) => coches[i]), coches = o.map((z) => Calc.sources(l).includes(z.url)), avant = coches.join();
    const pu = () => (pris().length ? (coches.join() === avant ? l.pu : Calc.moyenne(pris())) : l.pu), achat = () => { if (!touche) return l.achat == null ? null : l.achat; const v = nombre($('#ach').value); return v ? +(ttc ? v : v * TVA).toFixed(4) : null; };
    const voir = () => { $('#aHt').setAttribute('aria-pressed', !ttc); $('#aTtc').setAttribute('aria-pressed', ttc); const a = achat(), m = a == null || pu() == null ? null : Calc.r2((pu() - a) * l.qte);
      if ($('#moy')) $('#moy').textContent = pris().length ? 'Prix client : ' + euros(pu()) + (pris().length > 1 ? ', moyenne des ' + pris().length + ' tarifs cochés.' : ', un seul tarif coché.') : 'Aucun tarif coché : ton prix saisi est gardé.';
      $('#mg').textContent = m == null ? 'En franchise de TVA, ton coût est le prix TTC. Le client ne voit ni ton achat ni ta marge.' : 'Tu paies ' + euros(a) + ' TTC. ' + (m < 0 ? 'Tu perds ' : 'Ta marge : ') + euros(Math.abs(m)) + (l.qte !== 1 ? ' pour ' + court(l.qte) : '') + '.'; };
    $('#ach').oninput = () => { touche = true; voir(); }; $('#aHt').onclick = () => { ttc = false; touche = true; voir(); }; $('#aTtc').onclick = () => { ttc = true; touche = true; voir(); }; voir();
    document.querySelectorAll('[data-o]').forEach((b) => { b.onclick = () => { const k = +b.dataset.o; coches[k] = !coches[k]; b.setAttribute('aria-checked', coches[k]); voir(); }; });
    document.querySelectorAll('[data-p]').forEach((b) => { b.onclick = () => Ia.ouvrir(o[+b.dataset.p].url); });
    if ($('#enc')) $('#enc').onclick = () => { fermer(); if (l.pu != null && !l.src) l.pu = null; chercherTarifs(p, x, [l]); };
    $('#oui').onclick = () => { if (coches.join() !== avant) { if (pris().length) poserOffres(l, pris()); else delete l.src; } const a = achat(), k = cleArticle(l);
      if (a == null) { delete l.achat; if (touche) delete achats[k]; } else { l.achat = a; achats[k] = a; } if (touche) garder('achats.json', achats); fermer(); sauver(); rafraichir(); if (Ia.relie()) chercherPhoto(p, x); }; });
}

// ---------- Actions
const num2 = (v) => Number(v);
const ACT = {
  retour, fermer,
  onglet: (v) => racine(v),
  commencer() { if (!profil.taux) return toast('Indique ton taux journalier.'); profil.pret = true; garder('profil.json', profil); racine('accueil'); },
  nouveau() { nouveauDevis(); aller('client'); },
  ouvrir(v) { d = tous.find((x) => x.id === v); aller(d.statut === 'brouillon' && !d.prestations.length ? 'client' : 'devis'); },
  annee(v) { d.annee = d.annee === v ? '' : v; Reserves.accorder(d); sauver(); rafraichir(); },
  versTravaux() { if (vue.modif) return retour(); aller('travaux'); },
  versDevis() { aller('devis'); },
  choisir: () => aller('choisir'),
  metier: (v) => aller('choisir', { metier: v }),
  monMetier(v) { profil.metiers = profil.metiers.includes(v) ? profil.metiers.filter((x) => x !== v) : profil.metiers.concat(v); garder('profil.json', profil); rafraichir(); },
  relier() { feuille('<h3>Relier l’appli à ton site</h3><p>1. Ouvre ton espace Devis IA, page Téléphone, puis touche « Créer un code ».<br>2. Recopie ici les 8 chiffres.</p><button class="b" id="site">Ouvrir mon site</button><input type="text" inputmode="numeric" id="code" maxlength="10" placeholder="0000 0000" aria-label="Code à 8 chiffres" autocomplete="off"><div class="err" id="eCode" hidden></div><button class="b p" id="oui">Relier</button><button class="b n" data-a="fermer">Annuler</button>', () => {
    $('#site').onclick = () => Ia.site();
    $('#oui').onclick = async () => { const c = $('#code').value.replace(/\D/g, ''), b = $('#oui'), dire = (t) => { const z = $('#eCode'); if (z) { z.textContent = t; z.hidden = false; b.disabled = false; b.textContent = 'Relier'; } };
      if (c.length !== 8) return dire('Le code a 8 chiffres.'); b.disabled = true; b.textContent = 'Liaison en cours…';
      const r = await appelerIa({ action: 'relier', code: c });
      if (r.code === 200 && Ia.relie()) { fermer(); rafraichir(); toast('Appli reliée à ton site.'); logoDuSite(); } else dire(r.code === 403 ? 'Code faux ou expiré. Crée un nouveau code sur ton site.' : r.code === 404 ? 'Cette page n’existe pas encore sur ton site : la mise à jour du site reste à faire.' : erreurIa(r)); }; }); },
  delier() { confirmer('Couper la liaison ?', 'DeepSeek ne proposera plus de matériel. Tu pourras relier l’appli avec un nouveau code.', 'Couper', () => { Ia.oublier(); rafraichir(); }); },
  async ia() { const p = presta(), x = d;
    if (p.propose) return montrerListe(p);
    if (!Ia.relie()) return ACT.relier();
    if (!p.titre.trim()) return toast('Écris d’abord l’intitulé de la prestation.');
    Object.defineProperty(p, 'attente', { value: true, configurable: true, enumerable: false }); rafraichir();
    const r = await appelerIa(demandeMateriel(p, x)); delete p.attente;
    const ici = d === x && vue.nom === 'prestation' && vue.p === p.id;
    if (r.code === 200 && Array.isArray(r.j.materiel)) { p.propose = { l: r.j.materiel.map((m) => Calc.enLots({ d: String(m.designation || ''), qte: Number(m.qte) || 1, u: String(m.unite || ''), petit: !!m.petit, on: true })).filter((m) => m.d), h: (r.j.hypotheses || []).map(String), c: String(r.j.comprend || '') };
      x.modifie = Date.now(); if (tous.includes(x)) garder('devis-' + x.id + '.json', x);
      if (ici) { rafraichir(); if ($('#voile').hidden) montrerListe(p); } else toast('Liste de matériel prête : ' + p.titre + '.');
    } else { if (r.code === 401) { Ia.oublier(); toast('Ce téléphone n’est plus relié à ton site. Relie-le à nouveau.'); } else toast(erreurIa(r)); if (ici) rafraichir(); } },
  cocheM(v, b) { const l = presta().propose.l[+v]; l.on = !l.on; b.setAttribute('aria-checked', l.on); compterListe(presta()); },
  tarifs() { if (!Ia.relie()) return ACT.relier(); const p = presta(); chercherTarifs(p, d, aChercher(p)); },
  prixLigne(v) { const p = presta(); detailPrix(p, p.materiel[+v]); },
  ajouterCat(v) { const p = ajouterPrestation(Catalogue.C.find((m) => m.id === v)); ouvrirAjout(p); },
  ajouterModele(v) { const p = ajouterPrestation(modeles.find((m) => m.id === v)); ouvrirAjout(p); },
  ajouterLibre() { const t = $('#libre').value.trim(); if (!t) return toast('Écris d’abord la prestation.'); const p = ajouterPrestation(null, t); ouvrirAjout(p); },
  modifier: (v) => aller('prestation', { p: v }),
  modifClient: () => aller('client', { modif: 1 }),
  rep(v, b) { const q = presta().questions[b.dataset.i]; q.rep = q.rep === v ? '' : v; sauver(); rafraichir(); },
  repAutre(v, b) { const q = presta().questions[b.dataset.i]; demander(q.q, q.choix.includes(q.rep) ? '' : q.rep, 'Valider', (t) => { q.rep = t; sauver(); rafraichir(); }); },
  heures(v) { presta().heures = num2(v); sauver(); rafraichir(); },
  'h+'() { const p = presta(); p.heures = Calc.r2(p.heures + 0.5); sauver(); rafraichir(); },
  'h-'() { const p = presta(); p.heures = Math.max(0, Calc.r2(p.heures - 0.5)); sauver(); rafraichir(); },
  ajMat() { presta().materiel.push({ d: '', qte: 1, pu: null, client: false }); rafraichir(); const l = document.querySelectorAll('[data-m$=".d"]'); l[l.length - 1].focus(); },
  supMat(v) { presta().materiel.splice(+v, 1); sauver(); rafraichir(); },
  matClient(v) { const l = presta().materiel[+v]; l.client = !l.client; sauver(); rafraichir(); },
  ajTache() { presta().taches.push(''); rafraichir(); const l = document.querySelectorAll('[data-m^="o.taches"]'); l[l.length - 1].focus(); },
  supTache(v) { presta().taches.splice(+v, 1); sauver(); rafraichir(); },
  option() { const p = presta(); p.option = !p.option; sauver(); rafraichir(); },
  offert() { const p = presta(); p.offert = !p.offert; sauver(); rafraichir(); },
  percage() { const p = presta(); p.percage = !p.percage; Reserves.accorder(d); sauver(); rafraichir(); },
  async ajPhoto() {
    const p = presta();
    for (const f of await choisirFichier('image/*', true)) { try { const id = uid(); if (garder('photo-' + id + '.txt', await reduire(f, 1400, 'image/jpeg'))) p.photos.push({ id, legende: '', on: true }); } catch (e) { toast('Cette image n’a pas pu être lue.'); } }
    sauver(); rafraichir();
  },
  miniWeb() { const p = presta(); chercherPhoto(p, d, true); },
  async miniPerso() { const p = presta(), [f] = await choisirFichier('image/*'); if (!f) return; try { const id = uid(); if (garder('photo-' + id + '.txt', await reduire(f, 600, 'image/jpeg'))) poserMini(p, { id, perso: true }); } catch (e) { toast('Cette image n’a pas pu être lue.'); } sauver(); rafraichir(); },
  miniSup() { poserMini(presta(), null); sauver(); rafraichir(); },
  photo(v) { const p = presta(), x = p.photos.find((y) => y.id === v);
    feuille(`<img alt="" src="${Disque.lire('photo-' + v + '.txt') || ''}"><label>Légende<input type="text" id="leg" value="${esc(x.legende)}"></label><button class="b p" id="ok">Enregistrer</button><button class="b" id="pdf">${x.on === false ? 'Afficher' : 'Ne pas afficher'} sur le devis</button><button class="b d" id="sup">Supprimer la photo</button>`, () => {
      const fin = () => { x.legende = $('#leg').value.trim(); fermer(); sauver(); rafraichir(); };
      $('#ok').onclick = fin; $('#pdf').onclick = () => { x.on = x.on === false; fin(); };
      $('#sup').onclick = () => { p.photos = p.photos.filter((y) => y !== x); fermer(); sauver(); nettoyerPhotos([v]); rafraichir(); }; }); },
  modele() { const p = presta(); const m = { id: uid(), ic: p.ic, metier: p.metier, titre: p.titre, heures: p.heures, forfait: p.forfait, note: p.note, phrase: p.phrase, percage: p.percage, tableau: p.tableau, taches: p.taches.filter(Boolean), questions: p.questions.map((q) => ({ q: q.q, choix: q.choix })), materiel: copie(p.materiel), reserves: d.reserves.filter((r) => r.src === p.id && r.on).map((r) => r.txt) };
    const k = modeles.findIndex((x) => x.titre === m.titre); if (k >= 0) { m.id = modeles[k].id; modeles[k] = m; } else modeles.unshift(m); if (garder('modeles.json', modeles)) toast(k >= 0 ? 'Modèle mis à jour.' : 'Modèle enregistré.'); },
  supModele(v) { confirmer('Supprimer ce modèle ?', 'Les devis déjà faits ne changent pas.', 'Supprimer', () => { modeles = modeles.filter((m) => m.id !== v); garder('modeles.json', modeles); rafraichir(); }); },
  supPresta() { const p = presta(); confirmer('Supprimer « ' + p.titre + ' » ?', 'Ses photos et ses réserves partent avec elle.', 'Supprimer', () => { d.prestations = d.prestations.filter((x) => x !== p); Reserves.accorder(d); sauver(); nettoyerPhotos(idsPhotos(p)); retour(); }); },
  acompte(v) { d.acomptePct = num2(v); sauver(); rafraichir(); },
  deplacement(v) { d.deplacement = v; sauver(); rafraichir(); },
  validite(v) { d.validite = num2(v); sauver(); rafraichir(); },
  rib() { d.afficherRib = d.afficherRib === false; sauver(); rafraichir(); },
  reserves: () => aller('reserves'), prepare: () => aller('prepare'),
  cocheR(v) { const r = d.reserves.find((x) => x.id === v); r.on = !r.on; sauver(); rafraichir(); },
  cocheP(v) { const x = d.prepare[+v]; x.on = !x.on; sauver(); rafraichir(); },
  ajReserve() { const t = $('#ajout').value.trim(); if (!t) return toast('Écris d’abord la réserve.'); d.reserves.push({ id: uid(), txt: t, on: true }); sauver(); rafraichir(); },
  ajPrepare() { const t = $('#ajout').value.trim(); if (!t) return toast('Écris d’abord la ligne.'); d.prepare.push({ txt: t, on: true }); sauver(); rafraichir(); },
  statut(v) { d.statut = v; sauver(); rafraichir(); },
  version() { const a = d; d = Object.assign(copie(a), { id: uid(), version: a.version + 1, statut: 'brouillon', date: aujourdhui() }); a.statut = 'remplace'; garder('devis-' + a.id + '.json', a); sauver(); toast('Version ' + d.version + ' créée. La version ' + a.version + ' est conservée.'); rendre(); },
  dupliquer() { const a = d; nouveauDevis(); const b = copie(a); Object.assign(d, { titre: b.titre, annee: b.annee, prestations: b.prestations, reserves: b.reserves, prepare: b.prepare, acomptePct: b.acomptePct, deplacement: b.deplacement, deplacementTarif: b.deplacementTarif });
    d.prestations.forEach((p) => { p.photos = []; if (p.mini && p.mini.perso) delete p.mini; p.questions.forEach((q) => { q.rep = ''; }); delete p.propose; }); sauver(); pile = [{ nom: 'accueil' }]; vue = { nom: 'client' }; rendre(); toast('Copie créée au taux de ' + euros(d.taux) + '. Indique le nouveau client.'); },
  supDevis() { confirmer('Supprimer ce devis ?', 'Le devis ' + d.numero + ' et ses photos seront effacés de ce téléphone.', 'Supprimer', () => { const a = d; clearTimeout(minuterie); minuterie = null; Disque.supprimer('devis-' + a.id + '.json'); tous = tous.filter((x) => x !== a); nettoyerPhotos(a.prestations.flatMap(idsPhotos)); racine('accueil'); }); },
  apercu: () => aller('apercu'),
  partager() { if (!pdfPret) return toast('Le PDF n’est pas prêt.');
    if (window.Natif) Natif.partager(pdfPret.b64, pdfPret.fichier, profil.message, d.client.email || ''); else pdfPret.doc.save(pdfPret.fichier);
    if (d.statut === 'brouillon') setTimeout(() => feuille('<h3>As-tu envoyé ce devis ?</h3><p>S’il est parti, il passe dans « Envoyés » et cette version ne bouge plus.</p><button class="b p" id="oui">Oui, il est envoyé</button><button class="b n" data-a="fermer">Pas encore</button>', () => { $('#oui').onclick = () => { fermer(); d.statut = 'envoye'; sauver(); racine('accueil'); toast('Devis classé dans Envoyés.'); }; }), 600); },
  enregistrerPdf() { if (!pdfPret) return toast('Le PDF n’est pas prêt.'); if (window.Natif) Natif.enregistrer(pdfPret.b64, pdfPret.fichier, 'application/pdf'); else pdfPret.doc.save(pdfPret.fichier); },
  rDep(v) { profil.deplacement = v; garder('profil.json', profil); rafraichir(); },
  async logo() { const [f] = await choisirFichier('image/*'); if (!f) return; try { profil.logo = await reduire(f, 500, 'image/png'); garder('profil.json', profil); } catch (e) { toast('Cette image n’a pas pu être lue.'); } rafraichir(); },
  logoSite: () => logoDuSite(true),
  supLogo() { profil.logo = ''; profil.sansLogo = true; garder('profil.json', profil); rafraichir(); },
  sauvegarde() { const f = {}; for (const n of Disque.lister()) if (NOM_OK.test(n)) f[n] = Disque.lire(n);
    const b = new TextEncoder().encode(JSON.stringify({ appli: 'devis-bc-elec', format: 1, date: aujourdhui(), fichiers: f })); let s = ''; for (let i = 0; i < b.length; i += 32768) s += String.fromCharCode.apply(null, b.subarray(i, i + 32768));
    const nom = 'Sauvegarde devis ' + aujourdhui() + '.json';
    if (window.Natif) Natif.enregistrer(btoa(s), nom, 'application/json'); else { const a = document.createElement('a'); a.href = 'data:application/json;base64,' + btoa(s); a.download = nom; a.click(); } },
  async restaurer() { const [f] = await choisirFichier('*/*'); if (!f) return; let s; try { s = JSON.parse(await f.text()); } catch (e) { s = null; }
    if (!s || s.appli !== 'devis-bc-elec' || !s.fichiers) return toast('Ce fichier n’est pas une sauvegarde de l’appli.');
    const noms = Object.keys(s.fichiers).filter((n) => NOM_OK.test(n) && typeof s.fichiers[n] === 'string'), n = noms.filter((x) => x.startsWith('devis-')).length;
    confirmer('Restaurer la sauvegarde du ' + Calc.dateFr(s.date) + ' ?', pluriel(n, 'devis').replace(/devis+$/, 'devis') + ' à reprendre. Les réglages, les modèles et les devis identiques de ce téléphone seront remplacés. Les autres devis restent.', 'Restaurer', () => {
      const avant = profil.prochain; if (!noms.every((x) => garder(x, s.fichiers[x]))) return;
      profil = Object.assign({}, PROFIL, lireJson('profil.json', {})); profil.prochain = Math.max(avant, profil.prochain); garder('profil.json', profil); modeles = lireJson('modeles.json', []); achats = lireJson('achats.json', {}); charger(); racine('accueil'); toast('Sauvegarde restaurée.'); }); }
};
const NOM_OK = /^(profil|modeles|achats|devis-[a-z0-9]+)\.json$|^photo-[a-z0-9]+\.txt$/;

document.addEventListener('click', (e) => { const b = e.target.closest('[data-a]'); if (!b || b.disabled) return; ACT[b.dataset.a](b.dataset.v, b); });
$('#voile').addEventListener('click', (e) => { if (e.target.id === 'voile') fermer(); });
document.addEventListener('input', (e) => {
  const t = e.target;
  if (t.id === 'libre') { vue.cherche = t.value; $('#resultats').innerHTML = VUES.resultats(); return; }
  if (t.id === 'cherche') { vue.cherche = t.value; const x = document.createElement('div'); x.innerHTML = VUES.accueil(); $('#liste').innerHTML = $('#liste', x).innerHTML; return; }
  if (!t.dataset.m) return;
  const c = t.dataset.m.split('.'), base = { o: () => presta(), d: () => d, r: () => profil }[c.shift()](), fin = c.pop();
  let o = base; for (const k of c) o = o[k];
  if (t.dataset.n) { const n = nombre(t.value); t.style.borderColor = t.value.trim() && n === null ? 'var(--rouge)' : ''; o[fin] = n === null ? (t.dataset.n === 'nul' ? null : 0) : n; } else o[fin] = t.value;
  // Un prix ou un article changé à la main n'a plus la source trouvée.
  if ((fin === 'pu' || fin === 'd') && (o.src || o.offres)) { delete o.src; delete o.offres; if (fin === 'd') delete o.achat; }
  const bas = t.closest('.li') && t.closest('.li').querySelector('[data-b]'); if (bas) bas.innerHTML = basLigne(o, +bas.dataset.b, presta().attente === 'tarifs');
  if (fin === 'd' && o.auto && o.d !== o.auto) delete o.auto;
  if (t.dataset.m[0] === 'r') { garder('profil.json', profil);
    if (fin === 'siret') $('#eSiret').hidden = !t.value || Calc.siretValide(t.value); if (fin === 'iban') $('#eIban').hidden = !t.value || Calc.ibanValide(t.value); }
  else bientot();
  if (vue.nom === 'prestation') { const p = presta(), r = Calc.prestation(p, d.taux, d.marge); $('#prix').textContent = euros(r.prix); $('#detail').innerHTML = detail(p, r); }
});
// Le total du devis se met à jour quand on quitte le champ (pas pendant la frappe).
document.addEventListener('change', (e) => { if (e.target.dataset.m && vue.nom === 'devis') { sauver(); setTimeout(() => { if (vue.nom === 'devis') rafraichir(); }, 250); } });
rendre();
logoDuSite();
