// Écrans de l'appli. Tout reste sur le téléphone : aucune requête réseau.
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

const PROFIL = { raison: 'BC Elec & Domotique', nom: '', metier: 'Électricité et domotique', adresse: '', tel: '', email: '', siret: '', assurance: '', titulaire: '', iban: '', bic: '', mentions: '', logo: '',
  taux: 320, deplacement: 'offert', deplacementTarif: 50, acomptePct: 50, validite: 30, prochain: 1, pret: false,
  message: 'Bonjour,\n\nVoici votre devis. Les options sont à affiner ensemble, et je reste disponible pour en parler.\n\nBonne journée,' };
let profil = Object.assign({}, PROFIL, lireJson('profil.json', {}));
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
    auto('tableau', Catalogue.RESERVE_TABLEAU, x.prestations.length > 0 && !x.prestations.some((p) => p.tableau));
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
function ajouterPrestation(src, titre) {
  const m = src || {};
  const p = { id: uid(), ic: m.ic || '🛠️', titre: titre || m.titre || '', heures: m.heures || 0, forfait: m.forfait || 0, note: m.note || '', offert: false, option: false, valeurOfferte: 0,
    percage: src ? !!m.percage : true, tableau: !!m.tableau, taches: (m.taches || []).slice(), photos: [],
    questions: (m.questions || []).map((q) => ({ q: q.q, choix: q.choix.slice(), rep: '' })),
    materiel: (m.materiel || []).map((l) => (typeof l === 'string' ? { d: l, qte: 1, pu: null, client: false } : copie(l))) };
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
  bienvenue: () => tete('Bienvenue', 'Trois choses à vérifier, puis ton premier devis.') + `<main>
    <div class="c">${champ('Nom de ton entreprise', 'r.raison', profil.raison)}${champ('Taux journalier (7 h), en €', 'r.taux', profil.taux, { num: 1 })}${champ('Numéro de ton prochain devis', 'r.prochain', profil.prochain, { num: 1 })}
    <p class="s">Reprends la suite de tes devis actuels pour ne pas avoir deux fois le même numéro.</p></div>
    <p class="s">SIRET, assurance, IBAN et logo se remplissent dans Réglages. Tes devis et tes clients restent sur ce téléphone.</p></main>
    <footer><button class="b p" data-a="commencer">Commencer</button></footer>`,

  accueil: () => {
    const f = (vue.cherche || '').toLowerCase();
    const l = tous.filter((x) => !f || (nomClient(x) + ' ' + x.numero + ' ' + x.client.adresse + ' ' + x.titre).toLowerCase().includes(f));
    const carte = (x) => { const c = calcul(x); return `<button class="c" data-a="ouvrir" data-v="${x.id}"><div class="r b0"><b>${esc(nomClient(x))}</b><span class="et ${x.statut}">${STATUTS[x.statut]}</span></div><div class="r b0 s" style="margin-top:4px"><span>${esc(x.numero)}${x.version > 1 ? ' v' + x.version : ''} · ${pluriel(x.prestations.length, 'prestation')}</span><span class="px" style="color:var(--encre)">${euros(c.total)}</span></div></button>`; };
    const bloc = (t, s) => { const g = l.filter((x) => s.includes(x.statut)); return g.length ? `<h2>${t}</h2>` + g.map(carte).join('') : ''; };
    const manque = !profil.siret || !profil.assurance;
    return tete('Devis', profil.raison) + `<main><button class="b p" data-a="nouveau">Nouveau devis</button>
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

  choisir: () => { const f = (vue.cherche || '').toLowerCase(), ok = (m) => m.titre.toLowerCase().includes(f);
    const bout = (m, a) => `<button data-a="${a}" data-v="${m.id}"><span aria-hidden="true">${m.ic}</span>${esc(m.titre)}</button>`;
    return tete('Quelle prestation ?', nomClient(d)) + `<main><label>Décris-la avec tes mots, ou choisis plus bas<input type="text" id="libre" placeholder="Remplacer 3 prises dans le salon" autocomplete="off"></label><button class="b" data-a="ajouterLibre">Ajouter cette prestation</button>
      ${modeles.length ? '<h2>Mes modèles</h2><div class="gr">' + modeles.filter(ok).map((m) => bout(m, 'ajouterModele')).join('') + '</div>' : ''}
      <h2>Prestations courantes</h2><div class="gr">${Catalogue.C.map((m) => bout(m, 'ajouterCat')).join('')}</div></main>`; },

  prestation: () => { const p = presta(), c = Calc.prestation(p, d.taux, d.marge);
    return tete(p.titre || 'Prestation', nomClient(d)) + `<main>
      <div class="c">${champ('Intitulé sur le devis', 'o.titre', p.titre)}</div>
      ${p.questions.length ? `<div class="c"><b>À voir avec le client</b>${p.questions.map((q, i) => `<div><span class="s">${esc(q.q)}</span><div class="pu">${q.choix.map((x) => `<button data-a="rep" data-i="${i}" data-v="${esc(x)}" aria-pressed="${q.rep === x}">${esc(x)}</button>`).join('')}<button data-a="repAutre" data-i="${i}" aria-pressed="${!!q.rep && !q.choix.includes(q.rep)}">${q.rep && !q.choix.includes(q.rep) ? esc(q.rep) : 'Autre'}</button></div></div>`).join('')}</div>` : ''}
      <div class="c"><div class="r"><b>Durée</b><div class="pas"><button data-a="h-" aria-label="Retirer une demi-heure">−</button><input type="text" inputmode="decimal" data-n="1" data-m="o.heures" id="heures" value="${p.heures ? court(p.heures) : ''}" placeholder="0" aria-label="Durée en heures"><span>h</span><button data-a="h+" aria-label="Ajouter une demi-heure">+</button></div></div>${puces('heures', [[1, '1 h'], [3.5, '½ jour'], [7, '1 jour'], [10.5, '1,5 jour'], [14, '2 jours'], [21, '3 jours']], p.heures)}</div>
      <div class="c"><b>Matériel</b>${champ('Montant global payé en magasin, en €', 'o.forfait', p.forfait, { num: 1, ex: '0' })}<p class="s">Ou détaille ligne par ligne. Le client ne voit que le prix de la prestation.</p>
        ${p.materiel.map((l, i) => `<div class="li"><input type="text" data-m="o.materiel.${i}.d" value="${esc(l.d)}" aria-label="Désignation" placeholder="Désignation"><button class="x" data-a="supMat" data-v="${i}" aria-label="Retirer ${esc(l.d)}">✕</button><div class="qp"><input type="text" inputmode="decimal" data-n="1" data-m="o.materiel.${i}.qte" value="${court(l.qte)}" aria-label="Quantité"><input type="text" inputmode="decimal" data-n="nul" data-m="o.materiel.${i}.pu" value="${l.pu == null ? '' : court(l.pu)}" placeholder="Prix unitaire €" aria-label="Prix unitaire"${l.client ? ' disabled' : ''}><button class="et ${l.client ? 'att' : ''}" style="border:0;min-height:44px" data-a="matClient" data-v="${i}">${l.client ? 'Client fournit' : 'Je fournis'}</button></div></div>`).join('')}
        <button class="b t" data-a="ajMat">Ajouter une ligne</button></div>
      <div class="c"><b>Ce qui sera réalisé</b>${p.taches.map((t, i) => `<div class="li"><input type="text" data-m="o.taches.${i}" value="${esc(t)}" aria-label="Étape ${i + 1}"><button class="x" data-a="supTache" data-v="${i}" aria-label="Retirer cette étape">✕</button></div>`).join('')}<button class="b t" data-a="ajTache">Ajouter une étape</button>${champ('Précision écrite sur le devis (facultatif)', 'o.note', p.note, { long: 1 })}</div>
      <div class="c"><b>Photos</b><div class="ph">${p.photos.map((x) => `<button data-a="photo" data-v="${x.id}"><img alt="${esc(x.legende || 'Photo')}" src="${Disque.lire('photo-' + x.id + '.txt') || ''}"></button>`).join('')}</div><button class="b t" data-a="ajPhoto">Ajouter une photo</button></div>
      <div class="c">${bascule('option', 'Option, hors total', p.option)}${bascule('offert', 'Offerte au client', p.offert)}${p.offert ? champ('Valeur affichée barrée, en €', 'o.valeurOfferte', p.valeurOfferte, { num: 1 }) : ''}${bascule('percage', 'Je perce ou je dépose', p.percage)}</div>
      <button class="b n" data-a="modele">Enregistrer dans mes modèles</button><button class="b d" data-a="supPresta">Supprimer cette prestation</button></main>
      <footer><div class="r b0"><span class="s" id="detail">${detail(p, c)}</span><span class="px" id="prix" style="font-size:22px">${euros(c.prix)}</span></div><button class="b p" data-a="retour">Terminé</button></footer>`; },

  devis: () => { const c = calcul(d), fige = d.statut !== 'brouillon', nr = d.reserves.filter((r) => r.on).length, np = d.prepare.filter((x) => x.on).length;
    return tete(nomClient(d), 'Devis ' + d.numero + ', version ' + d.version, 3) + `<main>
      ${fige ? `<div class="c"><div class="r"><b>Devis ${STATUTS[d.statut].toLowerCase()}</b><span class="et ${d.statut}">${STATUTS[d.statut]}</span></div>${d.statut === 'remplace' ? '<p class="s">Une version plus récente existe.</p>' : `${puces('statut', [['envoye', 'Envoyé'], ['accepte', 'Accepté'], ['refuse', 'Refusé']], d.statut)}<button class="b" data-a="version">Modifier : créer la version ${d.version + 1}</button>`}</div>` : ''}
      ${d.prestations.map((p, i) => cartePresta(p, i, c, fige)).join('')}
      ${fige ? '' : '<button class="b t" data-a="choisir">Ajouter une prestation</button>'}
      <div class="c"><div class="r b0"><b>Total</b><span class="px" style="font-size:24px">${euros(c.total)}</span></div><div class="r b0 s"><span>Matériel compris</span><span>${euros(c.materiel)}, ${c.partMateriel} %</span></div><div class="r b0 s"><span>À la validation</span><span>${euros(c.acompte)}</span></div><div class="r b0 s"><span>À la livraison</span><span>${euros(c.solde)}</span></div>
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
      <h2>Mon entreprise</h2><div class="c">${champ('Nom de l’entreprise', 'r.raison', profil.raison)}${champ('Ton nom', 'r.nom', profil.nom)}${champ('Activité', 'r.metier', profil.metier)}${champ('Adresse', 'r.adresse', profil.adresse)}<div class="duo">${champ('Téléphone', 'r.tel', profil.tel, { type: 'tel' })}${champ('E-mail', 'r.email', profil.email, { type: 'email' })}</div>${champ('SIREN ou SIRET', 'r.siret', profil.siret, { type: 'tel' })}<div class="err" id="eSiret"${e1 ? '' : ' hidden'}>Ce numéro ne passe pas le contrôle : vérifie la saisie.</div>${champ('Assurance : assureur, contrat, zone couverte', 'r.assurance', profil.assurance, { long: 1 })}
        ${profil.logo ? `<div class="r"><img src="${profil.logo}" alt="Logo" style="height:64px;max-width:160px;object-fit:contain"><button class="b d" style="width:auto" data-a="supLogo">Retirer</button></div>` : '<button class="b t" data-a="logo">Ajouter mon logo</button>'}</div>
      <h2>Mes prix</h2><div class="c">${champ('Taux journalier (7 h), en €', 'r.taux', profil.taux, { num: 1 })}<div><b>Déplacement</b>${puces('rDep', [['offert', 'Offert'], ['facture', 'Facturé'], ['aucun', 'Ne pas afficher']], profil.deplacement)}</div>${champ('Déplacement par jour de chantier, en €', 'r.deplacementTarif', profil.deplacementTarif, { num: 1 })}${champ('Numéro du prochain devis', 'r.prochain', profil.prochain, { num: 1 })}</div>
      <h2>Virement</h2><div class="c">${champ('Titulaire du compte', 'r.titulaire', profil.titulaire)}${champ('IBAN', 'r.iban', profil.iban)}<div class="err" id="eIban"${e2 ? '' : ' hidden'}>Cet IBAN ne passe pas le contrôle : vérifie la saisie.</div>${champ('BIC', 'r.bic', profil.bic)}</div>
      <h2>Textes</h2><div class="c">${champ('Message envoyé avec le devis', 'r.message', profil.message, { long: 1 })}${champ('Mentions ajoutées en fin de devis', 'r.mentions', profil.mentions, { long: 1 })}</div>
      <h2>Sauvegarde</h2><div class="c"><p class="s">Tes devis sont seulement sur ce téléphone. Fais une sauvegarde de temps en temps et range-la ailleurs, par exemple sur ton Drive.</p><button class="b" data-a="sauvegarde">Sauvegarder mes données</button><button class="b n" data-a="restaurer">Restaurer une sauvegarde</button></div></main>` + onglets('reglages'); }
};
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
  if (!d.client.nom) a.push('Le nom du client est vide.');
  if (!d.taux) a.push('Le taux journalier est à zéro.');
  if (nz.length) a.push('Durée à saisir : ' + nz.join(', ') + '.');
  if (c.sansPrix) a.push(pluriel(c.sansPrix, 'ligne') + ' de matériel sans prix : le total est trop bas.');
  if (!profil.siret || !Calc.siretValide(profil.siret)) a.push('SIREN ou SIRET absent ou incorrect dans Réglages.');
  if (!profil.adresse) a.push('Ton adresse manque dans Réglages.');
  if (!profil.assurance) a.push('Ton assurance manque dans Réglages.');
  if (profil.iban && !Calc.ibanValide(profil.iban)) a.push('Ton IBAN ne passe pas le contrôle.');
  return a.length ? `<div class="c"><span class="et att">À vérifier avant l’envoi</span>${a.map((x) => `<div>${esc(x)}</div>`).join('')}</div>` : '';
}

// ---------- PDF
let pdfPret = null;
function fabriquer() {
  const photos = {};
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
  return new Promise((ok, non) => { const l = new FileReader(); l.onerror = non; l.onload = () => { const i = new Image(); i.onerror = non; i.onload = () => {
    const k = Math.min(1, cote / Math.max(i.width, i.height)), c = document.createElement('canvas'); c.width = Math.max(1, Math.round(i.width * k)); c.height = Math.max(1, Math.round(i.height * k));
    const x = c.getContext('2d'); if (type === 'image/jpeg') { x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); } x.drawImage(i, 0, 0, c.width, c.height); ok(c.toDataURL(type, 0.8)); }; i.src = l.result; }; l.readAsDataURL(f); });
}
function choisirFichier(accept, multiple) {
  return new Promise((ok) => { const f = $('#fichier'); f.value = ''; f.accept = accept; f.multiple = !!multiple; f.onchange = () => ok([...f.files]); f.click(); });
}
// Une photo peut servir à deux versions d'un devis : le fichier n'est effacé que s'il n'est plus utilisé.
function nettoyerPhotos(ids) { for (const id of ids) if (!tous.some((x) => x.prestations.some((p) => p.photos.some((f) => f.id === id)))) Disque.supprimer('photo-' + id + '.txt'); }

// ---------- Fenêtres
function feuille(html, brancher) { const v = $('#voile'); v.innerHTML = `<div role="dialog" aria-modal="true">${html}</div>`; v.hidden = false; brancher && brancher(v); }
function fermer() { $('#voile').hidden = true; $('#voile').innerHTML = ''; }
function confirmer(titre, texte, bouton, suite) { feuille(`<h3>${esc(titre)}</h3><p>${esc(texte)}</p><button class="b d" id="oui">${esc(bouton)}</button><button class="b n" data-a="fermer">Annuler</button>`, () => { $('#oui').onclick = () => { fermer(); suite(); }; }); }
function demander(titre, val, bouton, suite) { feuille(`<h3>${esc(titre)}</h3><input type="text" id="rep" value="${esc(val)}" aria-label="${esc(titre)}"><button class="b p" id="oui">${esc(bouton)}</button><button class="b n" data-a="fermer">Annuler</button>`, () => { $('#rep').focus(); $('#oui').onclick = () => { const t = $('#rep').value.trim(); fermer(); suite(t); }; }); }
let tt; function toast(s) { const t = $('#toast'); t.textContent = s; t.classList.add('on'); clearTimeout(tt); tt = setTimeout(() => t.classList.remove('on'), 3200); }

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
  ajouterCat(v) { const p = ajouterPrestation(Catalogue.C.find((m) => m.id === v)); aller('prestation', { p: p.id }, true); },
  ajouterModele(v) { const p = ajouterPrestation(modeles.find((m) => m.id === v)); aller('prestation', { p: p.id }, true); },
  ajouterLibre() { const t = $('#libre').value.trim(); if (!t) return toast('Écris d’abord la prestation.'); const p = ajouterPrestation(null, t); aller('prestation', { p: p.id }, true); },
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
  photo(v) { const p = presta(), x = p.photos.find((y) => y.id === v);
    feuille(`<img alt="" src="${Disque.lire('photo-' + v + '.txt') || ''}"><label>Légende<input type="text" id="leg" value="${esc(x.legende)}"></label><button class="b p" id="ok">Enregistrer</button><button class="b" id="pdf">${x.on === false ? 'Afficher' : 'Ne pas afficher'} sur le devis</button><button class="b d" id="sup">Supprimer la photo</button>`, () => {
      const fin = () => { x.legende = $('#leg').value.trim(); fermer(); sauver(); rafraichir(); };
      $('#ok').onclick = fin; $('#pdf').onclick = () => { x.on = x.on === false; fin(); };
      $('#sup').onclick = () => { p.photos = p.photos.filter((y) => y !== x); fermer(); sauver(); nettoyerPhotos([v]); rafraichir(); }; }); },
  modele() { const p = presta(); const m = { id: uid(), ic: p.ic, titre: p.titre, heures: p.heures, forfait: p.forfait, note: p.note, percage: p.percage, tableau: p.tableau, taches: p.taches.filter(Boolean), questions: p.questions.map((q) => ({ q: q.q, choix: q.choix })), materiel: copie(p.materiel), reserves: d.reserves.filter((r) => r.src === p.id && r.on).map((r) => r.txt) };
    const k = modeles.findIndex((x) => x.titre === m.titre); if (k >= 0) { m.id = modeles[k].id; modeles[k] = m; } else modeles.unshift(m); if (garder('modeles.json', modeles)) toast(k >= 0 ? 'Modèle mis à jour.' : 'Modèle enregistré.'); },
  supModele(v) { confirmer('Supprimer ce modèle ?', 'Les devis déjà faits ne changent pas.', 'Supprimer', () => { modeles = modeles.filter((m) => m.id !== v); garder('modeles.json', modeles); rafraichir(); }); },
  supPresta() { const p = presta(); confirmer('Supprimer « ' + p.titre + ' » ?', 'Ses photos et ses réserves partent avec elle.', 'Supprimer', () => { d.prestations = d.prestations.filter((x) => x !== p); Reserves.accorder(d); sauver(); nettoyerPhotos(p.photos.map((x) => x.id)); retour(); }); },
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
    d.prestations.forEach((p) => { p.photos = []; p.questions.forEach((q) => { q.rep = ''; }); }); sauver(); pile = [{ nom: 'accueil' }]; vue = { nom: 'client' }; rendre(); toast('Copie créée au taux de ' + euros(d.taux) + '. Indique le nouveau client.'); },
  supDevis() { confirmer('Supprimer ce devis ?', 'Le devis ' + d.numero + ' et ses photos seront effacés de ce téléphone.', 'Supprimer', () => { const a = d; clearTimeout(minuterie); minuterie = null; Disque.supprimer('devis-' + a.id + '.json'); tous = tous.filter((x) => x !== a); nettoyerPhotos(a.prestations.flatMap((p) => p.photos.map((x) => x.id))); racine('accueil'); }); },
  apercu: () => aller('apercu'),
  partager() { if (!pdfPret) return toast('Le PDF n’est pas prêt.');
    if (window.Natif) Natif.partager(pdfPret.b64, pdfPret.fichier, profil.message, d.client.email || ''); else pdfPret.doc.save(pdfPret.fichier);
    if (d.statut === 'brouillon') setTimeout(() => feuille('<h3>As-tu envoyé ce devis ?</h3><p>S’il est parti, il passe dans « Envoyés » et cette version ne bouge plus.</p><button class="b p" id="oui">Oui, il est envoyé</button><button class="b n" data-a="fermer">Pas encore</button>', () => { $('#oui').onclick = () => { fermer(); d.statut = 'envoye'; sauver(); racine('accueil'); toast('Devis classé dans Envoyés.'); }; }), 600); },
  enregistrerPdf() { if (!pdfPret) return toast('Le PDF n’est pas prêt.'); if (window.Natif) Natif.enregistrer(pdfPret.b64, pdfPret.fichier, 'application/pdf'); else pdfPret.doc.save(pdfPret.fichier); },
  rDep(v) { profil.deplacement = v; garder('profil.json', profil); rafraichir(); },
  async logo() { const [f] = await choisirFichier('image/*'); if (!f) return; try { profil.logo = await reduire(f, 500, 'image/png'); garder('profil.json', profil); } catch (e) { toast('Cette image n’a pas pu être lue.'); } rafraichir(); },
  supLogo() { profil.logo = ''; garder('profil.json', profil); rafraichir(); },
  sauvegarde() { const f = {}; for (const n of Disque.lister()) if (NOM_OK.test(n)) f[n] = Disque.lire(n);
    const b = new TextEncoder().encode(JSON.stringify({ appli: 'devis-bc-elec', format: 1, date: aujourdhui(), fichiers: f })); let s = ''; for (let i = 0; i < b.length; i += 32768) s += String.fromCharCode.apply(null, b.subarray(i, i + 32768));
    const nom = 'Sauvegarde devis ' + aujourdhui() + '.json';
    if (window.Natif) Natif.enregistrer(btoa(s), nom, 'application/json'); else { const a = document.createElement('a'); a.href = 'data:application/json;base64,' + btoa(s); a.download = nom; a.click(); } },
  async restaurer() { const [f] = await choisirFichier('*/*'); if (!f) return; let s; try { s = JSON.parse(await f.text()); } catch (e) { s = null; }
    if (!s || s.appli !== 'devis-bc-elec' || !s.fichiers) return toast('Ce fichier n’est pas une sauvegarde de l’appli.');
    const noms = Object.keys(s.fichiers).filter((n) => NOM_OK.test(n) && typeof s.fichiers[n] === 'string'), n = noms.filter((x) => x.startsWith('devis-')).length;
    confirmer('Restaurer la sauvegarde du ' + Calc.dateFr(s.date) + ' ?', pluriel(n, 'devis').replace(/devis+$/, 'devis') + ' à reprendre. Les réglages, les modèles et les devis identiques de ce téléphone seront remplacés. Les autres devis restent.', 'Restaurer', () => {
      const avant = profil.prochain; if (!noms.every((x) => garder(x, s.fichiers[x]))) return;
      profil = Object.assign({}, PROFIL, lireJson('profil.json', {})); profil.prochain = Math.max(avant, profil.prochain); garder('profil.json', profil); modeles = lireJson('modeles.json', []); charger(); racine('accueil'); toast('Sauvegarde restaurée.'); }); }
};
const NOM_OK = /^(profil|modeles|devis-[a-z0-9]+)\.json$|^photo-[a-z0-9]+\.txt$/;

document.addEventListener('click', (e) => { const b = e.target.closest('[data-a]'); if (!b || b.disabled) return; ACT[b.dataset.a](b.dataset.v, b); });
$('#voile').addEventListener('click', (e) => { if (e.target.id === 'voile') fermer(); });
document.addEventListener('input', (e) => {
  const t = e.target;
  if (t.id === 'cherche') { vue.cherche = t.value; const x = document.createElement('div'); x.innerHTML = VUES.accueil(); $('#liste').innerHTML = $('#liste', x).innerHTML; return; }
  if (!t.dataset.m) return;
  const c = t.dataset.m.split('.'), base = { o: () => presta(), d: () => d, r: () => profil }[c.shift()](), fin = c.pop();
  let o = base; for (const k of c) o = o[k];
  if (t.dataset.n) { const n = nombre(t.value); t.style.borderColor = t.value.trim() && n === null ? 'var(--rouge)' : ''; o[fin] = n === null ? (t.dataset.n === 'nul' ? null : 0) : n; } else o[fin] = t.value;
  if (t.dataset.m[0] === 'r') { garder('profil.json', profil);
    if (fin === 'siret') $('#eSiret').hidden = !t.value || Calc.siretValide(t.value); if (fin === 'iban') $('#eIban').hidden = !t.value || Calc.ibanValide(t.value); }
  else bientot();
  if (vue.nom === 'prestation') { const p = presta(), r = Calc.prestation(p, d.taux, d.marge); $('#prix').textContent = euros(r.prix); $('#detail').innerHTML = detail(p, r); }
});
// Le total du devis se met à jour quand on quitte le champ (pas pendant la frappe).
document.addEventListener('change', (e) => { if (e.target.dataset.m && vue.nom === 'devis') { sauver(); setTimeout(() => { if (vue.nom === 'devis') rafraichir(); }, 250); } });
rendre();
