// Calculs du devis : fonctions pures, portage fidèle de gestion-bc/devis-app/_dv_calc.php.
// tests/calc.test.js compare les deux versions : modifier l'une oblige à modifier l'autre.
(function (racine) {
  'use strict';
  const HEURES_JOUR = 7;
  // Arrondi au centime insensible aux erreurs binaires (1.005 → 1,01), comme round() de PHP.
  const r2 = (x) => Math.round(Number((x * 100).toPrecision(14))) / 100;
  const pos = (x) => { const n = Number(x); return Number.isFinite(n) && n > 0 ? n : 0; };

  // « 1 234,5 » → 1234.5 ; null si ce n'est pas un nombre positif.
  function nombre(s) {
    const t = String(s == null ? '' : s).replace(/[\s\u00a0\u202f€]/g, '').replace(',', '.');
    if (!/^\d*\.?\d+$|^\d+\.$/.test(t)) return null;
    const v = parseFloat(t);
    return v < 1000000 ? v : null;
  }
  const milliers = (s) => s.replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0');
  function euros(v) { const [e, c] = r2(v).toFixed(2).split('.'); return milliers(e) + ',' + c + '\u00a0€'; }
  function court(v) { return String(r2(v)).replace('.', ','); }
  function duree(h) {
    if (!pos(h)) return 'durée à saisir';
    const j = r2(h / HEURES_JOUR);
    return h < HEURES_JOUR ? court(h) + ' h' : court(j) + ' j';
  }

  function materiel(p) {
    let t = 0;
    for (const l of p.materiel || []) if (!l.client) t += pos(l.qte) * pos(l.pu);
    return t + pos(p.forfait);
  }
  // Ce que l'artisan dépense : son prix d'achat TTC quand il l'a indiqué (l.achat), sinon le prix client.
  function depense(p) {
    let t = 0;
    for (const l of p.materiel || []) if (!l.client) t += pos(l.qte) * pos(l.achat == null || l.pu == null ? l.pu : l.achat);
    return t + pos(p.forfait);
  }
  const sansPrix = (p) => (p.materiel || []).filter((l) => !l.client && l.pu == null).length;

  function prestation(p, taux, marge) {
    const jours = pos(p.heures) / HEURES_JOUR, mat = materiel(p), mo = jours * taux;
    return { jours, materiel: mat, depense: depense(p), mo, offert: !!p.offert, sansPrix: sansPrix(p),
      prix: p.offert ? 0 : r2(mat * (1 + pos(marge) / 100) + mo) };
  }

  // reglages : { taux, deplacement: 'offert' | 'facture' | 'aucun', deplacementTarif }
  function devis(d, reglages) {
    const taux = pos(reglages.taux), marge = pos(d.marge);
    let pct = d.acomptePct == null ? 50 : Number(d.acomptePct);
    if (!(pct >= 0 && pct <= 100)) pct = 50;
    const lignes = [], options = [];
    let total = 0, mat = 0, dep0 = 0, jours = 0, manque = 0;
    (d.prestations || []).forEach((p, i) => {
      const c = prestation(p, taux, marge); c.i = i;
      if (p.option) { c.statut = c.prix > 0 ? 'Prix estimatif' : 'À chiffrer'; options.push(c); return; }
      lignes.push(c); total += c.prix; jours += c.jours; manque += c.sansPrix;
      if (!c.offert) { mat += c.materiel * (1 + marge / 100); dep0 += c.depense === c.materiel ? c.materiel * (1 + marge / 100) : c.depense; }
    });
    const mode = ['facture', 'aucun'].includes(reglages.deplacement) ? reglages.deplacement : 'offert';
    const dep = { mode, valeur: mode === 'aucun' ? 0 : r2(pos(reglages.deplacementTarif) * Math.ceil(jours - 1e-9)), prix: 0 };
    if (mode === 'facture') { dep.prix = dep.valeur; total += dep.prix; }
    total = r2(total); mat = r2(mat); dep0 = r2(dep0);
    // L'acompte couvre au moins le matériel à acquérir : l'artisan n'avance pas d'argent.
    const demande = r2(total * pct / 100);
    // Avec un prix d'achat connu, le minimum est arrondi aux 5 % supérieurs : le client ne peut pas lire l'achat dans l'acompte.
    const mini = dep0 === mat ? mat : total * Math.ceil(dep0 / (total || 1) * 20 - 1e-9) / 20;
    const acompte = total > 0 ? r2(Math.min(total, Math.max(demande, mini))) : 0;
    return { lignes, options, deplacement: dep, total, jours, materiel: mat, margeMateriel: r2(mat - dep0), acompte, solde: r2(total - acompte),
      sansPrix: manque, acompteReleve: total > 0 && acompte > demande, partMateriel: total > 0 ? Math.round(mat / total * 100) : 0 };
  }

  // Clé de contrôle SIREN (9 chiffres) ou SIRET (14 chiffres).
  function siretValide(s) {
    const t = String(s || '').replace(/\D/g, '');
    if (t.length !== 9 && t.length !== 14) return false;
    let somme = 0;
    for (let i = 0; i < t.length; i++) { let n = +t[t.length - 1 - i]; if (i % 2) { n *= 2; if (n > 9) n -= 9; } somme += n; }
    return somme % 10 === 0;
  }
  function ibanValide(s) {
    const t = String(s || '').replace(/\s/g, '').toUpperCase();
    if (!/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/.test(t) || (t.startsWith('FR') && t.length !== 27)) return false;
    let reste = 0;
    for (const c of t.slice(4) + t.slice(0, 4)) for (const x of String(parseInt(c, 36))) reste = (reste * 10 + +x) % 97;
    return reste === 1;
  }
  const dateFr = (iso) => { const [a, m, j] = String(iso).slice(0, 10).split('-'); return j + '/' + m + '/' + a; };
  // « Devis NOM Prénom JJ-MM-AAAA v1.pdf » : lettres, chiffres, espaces, point, tiret, tiret bas.
  function nomFichier(d) {
    const client = String(d.client.nom || 'Client').replace(/[^\p{L}\p{N} ._-]/gu, ' ').replace(/\s+/g, ' ').trim() || 'Client';
    return 'Devis ' + client + ' ' + dateFr(d.date).replace(/\//g, '-') + ' v' + (d.version || 1) + '.pdf';
  }
  // Les 3 articles principaux fournis par l'artisan : petites fournitures en dernier, puis du plus cher au moins cher.
  function principaux(p) {
    return (p.materiel || []).map((l, i) => ({ l, i })).filter(({ l }) => !l.client && String(l.d || '').trim())
      .sort((a, b) => !!a.l.petit - !!b.l.petit || pos(b.l.qte) * pos(b.l.pu) - pos(a.l.qte) * pos(a.l.pu) || a.i - b.i).slice(0, 3).map(({ l }) => l);
  }
  // Ce que comprend la prestation, en une phrase : celle de l'artisan, sinon ses étapes mises bout à bout.
  function comprendAuto(p) {
    const t = (p.taches || []).map((s) => String(s).trim().replace(/[.;,\s]+$/, '')).filter(Boolean).map((s) => (/^.[\p{Lu}\d]/u.test(s) ? s : s.charAt(0).toLowerCase() + s.slice(1)));
    if (!t.length) return '';
    const sep = t.some((s) => s.includes(',')) ? ' ; ' : ', ';
    return 'Cette prestation comprend : ' + (t.length > 1 ? t.slice(0, -1).join(sep) + (sep === ', ' ? ' et ' : ' ; ') + t[t.length - 1] : t[0]) + '.';
  }
  const comprend = (p) => String(p.phrase || '').trim().replace(/([^.!?…])$/, '$1.') || comprendAuto(p);
  // Miniature : la photo de l'artisan, sinon celle d'un article toujours chiffré au tarif de la page d'où elle vient.
  function miniature(p) {
    const m = p.mini; if (!m) return null;
    return m.perso || principaux(p).some((l) => l.src && l.src.exact && sources(l).includes(m.url)) ? m : null;
  }
  // Petits consommables : vendus par lots de 50 ou 100, jamais à l'unité.
  const LOTS = [50, 100], BOITE = '(?:lot|bo[iî]te|sachet|paquet|sac)s?';
  const PETIT = /^(?:connecteurs?|wagos?|bornes? (?:wago|automatiques?|de connexion|de raccordement|a levier|rapides?)|vis|visserie|tirefonds?|boulons?|goujons?|ecrous?|rondelles?|chevilles?|colliers?|serre-?cables?|attaches?|cavaliers?|clous?|pointes?|agrafes?|rivets?|croisillons?|cales|cosses?|embouts? de cablage|pontets?|clips?|crampons?)(?![a-z])/;
  // Mêmes mots, mais articles vendus à la pièce, par paire ou en kit.
  const PAS_PETIT = /rj ?45|mc4|coax|hdmi|fibre|solaire|photovolt|charpente|connecteurs? metalli|chimique|prise en charge|etanche|de terre|gaz|frigo|conduit|fumee|poele|tubage|evacuation|descente|gouttiere|chauffe-eau|\bwc\b|lavabo|vasque|evier|radiateur/;
  const tailleLot = (l) => { const m = /^lot de (\d+)$/.exec(l.u || ''); return m && LOTS.includes(+m[1]) ? +m[1] : 0; };
  // Rend le nom sans conditionnement et le nombre de pièces, ou null si la ligne n'est pas un petit consommable compté autrement qu'en lots.
  function pieces(l) {
    if (tailleLot(l)) return null;
    const brut = String(l.d || '').trim(), u = String(l.u || '').trim();
    const dansNom = new RegExp('^' + BOITE + ' de (\\d+) |[\\s,(]+(?:en |par )?' + BOITE + ' de (\\d+)(?: pi[eè]ces)?\\)?', 'i').exec(brut), dansUnite = new RegExp('^' + BOITE + '(?: de (\\d+))?$', 'i').exec(u);
    if (u && !dansUnite && !/^(?:u|pcs?|pces?|pi[eè]ces?|unit[eé]s?)\.?$/i.test(u)) return null;
    const nom = (dansNom ? brut.replace(dansNom[0], '') : brut).trim(), n = nom.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(new RegExp('^' + BOITE + ' de '), '');
    if (!PETIT.test(n) || PAS_PETIT.test(n)) return null;
    const par = +((dansUnite && dansUnite[1]) || (dansNom && (dansNom[1] || dansNom[2])) || (dansUnite ? 100 : 1)) || 1, q = pos(l.qte) || 1;
    return { nom, n: Math.ceil(!dansUnite && par > 1 && q >= par ? q : q * par) }; // « 100 pièces, boîte de 100 » : 100, pas 10 000
  }
  const poserLots = (l, n, taille) => { l.pieces = n; l.u = 'lot de ' + taille; l.qte = Math.ceil(n / taille); };
  // Passe une ligne en lots, arrondie au lot supérieur. Un prix à l'unité ne vaut plus : il est retiré.
  function enLots(l) {
    const p = pieces(l); if (!p) return l;
    if (l.auto === l.d) l.auto = p.nom;
    l.d = p.nom; poserLots(l, p.n, p.n <= 50 ? 50 : 100); l.pu = null; delete l.src; delete l.offres; delete l.achat;
    return l;
  }
  // Tarifs d'une ligne en lots : une seule taille de lot, prix du lot entier. L'autre taille sert si la première n'a pas de tarif aussi fidèle.
  function offresLot(l, offres) {
    const t = tailleLot(l); if (!t) return offres;
    const c = comparables(offres.filter((o) => LOTS.includes(Number(o.contenance)))), n = c.some((o) => Number(o.contenance) === t) || !c.length ? t : Number(c[0].contenance);
    if (n !== t) { poserLots(l, l.pieces && Math.ceil(l.pieces / t) === l.qte ? l.pieces : Math.ceil(pos(l.qte) * t), n); if (l.achat != null) l.achat = +(l.achat * n / t).toFixed(4); }
    return offres.filter((o) => Number(o.contenance) === n).map((o) => ({ ...o, prix: r2(pos(o.affiche) * (o.taxe === 'HT' ? 1.2 : 1)) }));
  }
  const quantite = (l) => court(l.qte) + (l.u ? ' ' + (tailleLot(l) && l.qte > 1 ? l.u.replace('lot', 'lots') : l.u) : '');
  // Prix moyen d'offres déjà ramenées en TTC par unité.
  function moyenne(offres) { const m = offres.reduce((s, o) => s + pos(o.prix), 0) / offres.length; return m >= 1 ? r2(m) : +m.toFixed(4); }
  // Offres comparables : même article et taxe connue si possible, sinon même article, sinon les articles proches.
  function comparables(offres) {
    const ex = offres.filter((o) => o.exact), sur = ex.filter((o) => o.taxe);
    return sur.length ? sur : ex.length ? ex : offres;
  }
  // Pages dont vient le prix d'une ligne (la version 1.2 n'en gardait qu'une).
  const sources = (l) => (l.src ? l.src.urls || [l.src.url] : []);
  const api = { HEURES_JOUR, r2, nombre, euros, court, duree, materiel, depense, prestation, devis, siretValide, ibanValide, dateFr, nomFichier, principaux, comprendAuto, comprend, miniature, moyenne, comparables, sources, tailleLot, pieces, enLots, offresLot, quantite };
  if (typeof module !== 'undefined' && module.exports) module.exports = api; else racine.Calc = api;
})(typeof self !== 'undefined' ? self : this);
