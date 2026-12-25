// node android/tests/parcours.test.js [dossier de sortie] : parcours complet dans Chromium au format téléphone.
const { chromium } = require('playwright'), path = require('path'), fs = require('fs'), cp = require('child_process'), http = require('http');
const sortie = process.argv[2] || fs.mkdtempSync(path.join(require('os').tmpdir(), 'parcours-'));
let ko = 0, base = ''; const t = (n, ok, i) => { if (!ok) ko++; console.log((ok ? 'ok   ' : 'ÉCHEC ') + n + (ok ? '' : ' : ' + JSON.stringify(i))); };
(async () => {
  const nav = await chromium.launch(), ctx = await nav.newContext({ viewport: { width: 390, height: 800 }, deviceScaleFactor: 1.5, hasTouch: true, isMobile: true, acceptDownloads: true, locale: 'fr-FR' });
  const p = await ctx.newPage(), erreurs = [], reseau = [];
  p.on('pageerror', (e) => erreurs.push(e.message)); p.on('console', (m) => m.type() === 'error' && erreurs.push(m.text()));
  p.on('request', (r) => { if (/^https?:/.test(r.url()) && !r.url().startsWith(base)) reseau.push(r.url()); });
  p.setDefaultTimeout(5000);
  // Faux site : la vraie liaison passe par Android (MainActivity.demanderAuSite), jamais par la page.
  await p.addInitScript(() => { window.envois = []; window.repIa = null; let lie = localStorage.getItem('lie') === '1';
    window.IaEssai = { relie: () => lie, site() {}, ouvrir(u) { window.ouvert = u; }, oublier() { lie = false; localStorage.removeItem('lie'); },
      appeler(id, q) { envois.push(q); const rep = (c, j) => setTimeout(() => reponseIa(id, c, typeof j === 'string' ? j : JSON.stringify(j)), 60);
        if (q.action === 'relier') { if (q.code !== '12345678') return rep(403, { err: 'code' }); lie = true; localStorage.setItem('lie', '1'); return rep(200, {}); }
        if (repIa) return rep(...repIa);
        if (q.action === 'logo') return rep(200, { svg: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 100"><rect x="5" y="20" width="60" height="60" fill="#f5b301"/><text x="80" y="65" font-size="40" font-weight="bold" fill="#ffffff">ESSAI</text><rect x="80" y="75" width="200" height="20" fill="#fff"/></svg>' });
        if (q.action === 'photo') { const c = document.createElement('canvas'); c.width = 400; c.height = 300; const x = c.getContext('2d'); x.fillStyle = '#eef3f7'; x.fillRect(0, 0, 400, 300); x.fillStyle = '#5b8db8'; x.fillRect(60, 90, 280, 130); return rep(200, { image: c.toDataURL('image/jpeg').split(',')[1] }); }
        if (q.action === 'tarifs') return rep(200, { tarifs: q.articles.map((a) => (/baignoire/i.test(a.d) ? [{ prix: 480, affiche: 480, contenance: 1, taxe: 'TTC', exact: true, article: 'Baignoire droite 170 × 70', site: 'exemple-a.fr', url: 'https://exemple-a.fr/1' }, { prix: 520, affiche: 520, contenance: 1, taxe: 'TTC', exact: true, article: 'Baignoire 170 × 70', site: 'exemple-c.fr', url: 'https://exemple-c.fr/3' }, { prix: 390, affiche: 325, contenance: 1, taxe: 'HT', exact: false, article: 'Baignoire 160 × 70', site: 'exemple-b.fr', url: 'https://exemple-b.fr/2' }] : /wago/i.test(a.d) ? [[14, 50, 'TTC', 'd'], [0.4, 1, 'TTC', 'e'], [10, 50, 'HT', 'f'], [30, 100, 'TTC', 'g']].map(([affiche, contenance, taxe, s]) => ({ prix: affiche / contenance, affiche, contenance, taxe, exact: true, article: 'Wago', site: 'exemple-' + s + '.fr', url: 'https://exemple-' + s + '.fr/1' })) : [])) });
        rep(200, { materiel: [{ designation: 'Baignoire acrylique 170 × 70 cm', qte: 1, unite: 'u', petit: false }, { designation: 'Tube PVC Ø 40', qte: 2.5, unite: 'm', petit: false }, { designation: 'Mastic silicone sanitaire', qte: 1, unite: 'cartouche', petit: true }], hypotheses: ['Évacuation existante réutilisable'], comprend: 'Cette prestation comprend le remplacement de la baignoire.' }); } }; });
  const vue = async (n) => {
    await p.screenshot({ path: path.join(sortie, n + '.png') });
    const x = await p.evaluate(() => ({ deb: document.documentElement.scrollWidth > innerWidth || document.querySelector('main').scrollWidth > document.querySelector('main').clientWidth,
      petits: [...document.querySelectorAll('button')].filter((b) => b.offsetParent && b.getBoundingClientRect().height < 43).map((b) => b.textContent) }));
    t(n + ' : rien ne déborde, boutons assez grands', !x.deb && !x.petits.length, x);
  };
  const tap = (s) => p.locator(s).first().tap(), act = (a, v) => tap(`[data-a="${a}"]` + (v == null ? '' : `[data-v="${v}"]`));
  const met = (m, v) => p.locator(`[data-m="${m}"]`).fill(v);
  const total = async (s) => (await p.locator(s).first().innerText()).replace(/\s/g, ' ');

  // Écrans servis en local : en file://, Chromium perd parfois le localStorage au rechargement (l'appli, elle, écrit des fichiers).
  const serveur = http.createServer((q, r) => { const f = path.join(__dirname, '../assets', path.basename(q.url)), ok = fs.existsSync(f); r.writeHead(ok ? 200 : 404, { 'Content-Type': { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript' }[path.extname(f)] || 'text/plain' }); r.end(ok ? fs.readFileSync(f) : ''); });
  await new Promise((ok) => serveur.listen(0, '127.0.0.1', ok)); base = 'http://127.0.0.1:' + serveur.address().port + '/';
  await p.goto(base + 'index.html'); await vue('01-bienvenue');
  t('neutre au départ : aucun métier imposé', await p.evaluate(() => profil.metier === '' && !profil.metiers.length)); await met('r.raison', 'Entreprise Essai'); await met('r.prochain', '14'); await act('monMetier', 'elec'); await act('commencer'); await vue('02-accueil-vide');
  await act('onglet', 'reglages'); for (const [k, v] of Object.entries({ nom: 'Jean Essai', adresse: '1 rue de l’Exemple, 13000 Ville', tel: '06 00 00 00 00', email: 'essai@example.com', siret: '732 829 321', assurance: 'Assureur Exemple, contrat 000, France', titulaire: 'Jean Essai', iban: 'FR14 2004 1010 0505 0001 3M02 606' })) await met('r.' + k, v);
  t('SIRET faux signalé', await p.locator('#eSiret').isVisible()); await met('r.siret', '732829320'); t('SIRET juste accepté', await p.locator('#eSiret').isHidden()); await vue('03-reglages');
  await act('onglet', 'accueil'); await act('nouveau'); await met('d.client.nom', 'DURAND Élodie'); await met('d.client.adresse', '12 chemin des Pins, 13105 Mimet'); await met('d.client.email', 'client@example.com'); await act('annee', 'Avant 1997'); await met('d.titre', 'Éclairage du jardin et mise en sécurité'); await vue('04-client');
  await act('versTravaux'); await act('choisir'); await vue('05-choisir'); await act('metier', 'elec'); await vue('05b-metier'); await act('ajouterCat', 'cable');
  await act('rep', 'Le client'); await act('repAutre'); await p.fill('#rep', '70 m environ'); await tap('#oui'); await act('heures', '14'); await act('h+'); await act('h-');
  await met('o.materiel.0.qte', '70'); await met('o.materiel.0.pu', '2,40'); await met('o.materiel.1.pu', '56'); await met('o.materiel.2.pu', '28'); await act('supMat', '3');
  t('prix en direct : 2 j × 320 + 252 = 892,00 €', (await total('#prix')) === '892,00 €', await total('#prix')); await vue('06-prestation');
  // Photo réduite puis placée dans le PDF
  const img = path.join(sortie, 'photo.png'); await p.evaluate(() => { const c = document.createElement('canvas'); c.width = 3000; c.height = 2000; const x = c.getContext('2d'); x.fillStyle = '#6a8f5a'; x.fillRect(0, 0, 3000, 2000); x.fillStyle = '#d9b36c'; x.fillRect(0, 1200, 3000, 300); return c.toDataURL(); }).then((s) => fs.writeFileSync(img, Buffer.from(s.split(',')[1], 'base64')));
  const [ch] = await Promise.all([p.waitForEvent('filechooser'), act('ajPhoto')]); await ch.setFiles(img); await tap('[data-a="photo"]'); await p.fill('#leg', 'Allée où passe le câble'); await tap('#ok');
  t('photo réduite à 1 400 px', await p.evaluate(async () => { const i = new Image(); i.src = Disque.lire(Disque.lister().find((n) => n.startsWith('photo-'))); await i.decode(); return i.width === 1400; }));
  await act('modele'); await tap('footer [data-a="retour"]');
  await act('choisir'); await p.fill('#libre', 'Remplacer 3 prises <salon> & couloir'); await act('ajouterLibre'); await act('heures', '3.5'); await met('o.forfait', '2,5944'); await tap('footer [data-a="retour"]');
  await act('choisir'); await act('metier', 'elec'); await act('ajouterCat', 'terre'); await act('offert'); await met('o.valeurOfferte', '150'); await tap('footer [data-a="retour"]');
  await act('choisir'); await p.fill('#libre', 'portail'); await act('ajouterCat', 'portail'); await act('option'); await act('heures', '7'); await tap('footer [data-a="retour"]'); await vue('07-travaux');
  await act('versDevis'); const attendu = '1 054,59 €'; t('total = 892,00 + 162,59, offert et option exclus', (await total('main .c .px[style]')) === attendu, await total('main .c .px[style]')); await vue('08-devis');
  await act('deplacement', 'facture'); t('déplacement facturé : 3 jours entamés = 150 €', (await total('main .c .px[style]')) === '1 204,59 €', await total('main .c .px[style]')); await act('deplacement', 'offert');
  await act('reserves'); const res = await p.locator('main').innerText(); t('réserves amiante et tableau proposées', res.includes('amiante') && res.includes('Aucune intervention sur le tableau')); await p.fill('#ajout', 'Réserve ajoutée à la main.'); await act('ajReserve'); await vue('09-reserves'); await tap('footer [data-a="retour"]');
  await act('apercu'); await p.waitForFunction(() => document.querySelector('#pages').textContent.includes('page')); await vue('10-pdf');
  t('ligne d’option sans prix : pas d’alerte sur le total', !(await p.locator('#alertes').innerText()).includes('sans prix'));
  const [dl] = await Promise.all([p.waitForEvent('download'), act('partager')]); const pdf = path.join(sortie, 'devis.pdf'); await dl.saveAs(pdf);
  t('nom du fichier', /^Devis DURAND Élodie \d\d-\d\d-\d{4} v1\.pdf$/.test(await p.evaluate(() => pdfPret.fichier)));
  const txt = cp.execFileSync('pdftotext', ['-layout', pdf, '-']).toString().replace(/\u00a0/g, ' '), plat = txt.replace(/\s+/g, ' ');
  for (const s of ['1 054,59 €', '892,00 €', '162,59 €', 'DURAND Élodie', 'Devis n° ' + new Date().getFullYear() + '-014', 'Remplacer 3 prises <salon> & couloir', 'article 293 B', 'Options facultatives', 'À chiffrer', 'Offert', 'Bon pour accord', 'FR14 2004 1010 0505 0001 3M02 606', 'Réserve ajoutée à la main', 'Page 1 / ', 'Allée où passe le câble', 'Longueur : 70 m environ']) t('PDF contient « ' + s + ' »', plat.includes(s), plat.slice(0, 600));
  t('PDF : pas de HT ni de TTC', !/\b(HT|TTC)\b/.test(txt));
  await tap('#oui'); t('classé dans Envoyés', (await p.locator('main').innerText()).includes('Envoyés')); await vue('11-accueil');
  await act('ouvrir'); await act('version'); t('version 2 créée, version 1 gardée', await p.evaluate(() => tous.length === 2 && d.version === 2 && d.numero === tous.find((x) => x.version === 1).numero && tous.find((x) => x.version === 1).statut === 'remplace'));
  await act('supDevis'); await tap('#oui'); t('supprimer la v2 garde la photo de la v1', await p.evaluate(() => Disque.lister().filter((n) => n.startsWith('photo-')).length === 1));
  await act('onglet', 'modeles'); t('modèle gardé avec durée et prix', (await total('main .c')).includes('252,00 €')); await vue('12-modeles');
  await act('onglet', 'reglages'); const [dl2] = await Promise.all([p.waitForEvent('download'), act('sauvegarde')]); const sv = path.join(sortie, 'sauvegarde.json'); await dl2.saveAs(sv);
  await p.evaluate(() => localStorage.clear()); await p.reload(); await act('commencer'); await act('onglet', 'reglages'); const [c2] = await Promise.all([p.waitForEvent('filechooser'), act('restaurer')]); await c2.setFiles(sv); await tap('#oui');
  t('sauvegarde restaurée à l’identique', await p.evaluate(() => tous.length === 1 && modeles.length === 1 && profil.prochain === 15 && tous[0].client.nom === 'DURAND Élodie' && Disque.lister().some((n) => n.startsWith('photo-'))));
  // Tous corps de métier et matériel demandé à DeepSeek
  await p.evaluate(() => { nouveauDevis({ nom: 'MARTIN Paul', adresse: '8 rue des Lilas, 13120 Gardanne' }); aller('travaux'); });
  await act('choisir'); t('14 métiers proposés', (await p.locator('[data-a="metier"]').count()) === 14); await p.fill('#libre', 'remplacer la baignoire'); await vue('13-recherche');
  t('recherche dans tous les métiers', /baignoire/i.test(await p.locator('[data-a="ajouterCat"]').first().innerText()), await p.locator('#resultats').innerText());
  await tap('[data-a="ajouterCat"]'); await met('o.titre', 'Remplacer la baignoire de M. Martin, 8 rue des Lilas, 06 12 34 56 78');
  await act('ia'); await vue('14-relier'); await p.fill('#code', '0000 0000'); await tap('#oui'); await p.waitForSelector('#eCode:not([hidden])'); t('mauvais code expliqué', (await p.innerText('#eCode')).includes('Code faux'));
  await p.fill('#code', '1234 5678'); await tap('#oui'); await p.waitForFunction(() => document.querySelector('#voile').hidden);
  await p.waitForFunction(() => profil.logo.startsWith('data:image/png')); t('logo du site repris, lisible sur fond clair', await p.evaluate(async () => { const i = new Image(); i.src = profil.logo; await i.decode(); const c = document.createElement('canvas'); c.width = i.width; c.height = i.height; const x = c.getContext('2d'); x.drawImage(i, 0, 0); return i.width > 900 && [...x.getImageData(2, 2, 1, 1).data].join() === '15,42,67,255'; }));
  await act('ia'); await p.waitForSelector('#voile .ck'); await p.waitForTimeout(300); await vue('15-materiel');
  const env = await p.evaluate(() => envois[envois.length - 1]); t('rien sur le client dans la demande', env.metier === 'Plomberie, sanitaire' && !/martin|lilas|gardanne|13120|06 12/i.test(JSON.stringify(env)) && Object.keys(env).join() === 'action,metier,prestation,precisions', env);
  t('ni lien ni prix dans la liste', !/https?:|www\.|€/.test(await p.innerText('#voile'))); await tap('#voile [data-a="cocheM"][data-v="1"]'); await tap('#oui');
  await p.waitForFunction(() => document.querySelector('#toast').textContent.includes('sur 2') && !presta().attente);
  t('demande de tarifs : articles seulement', await p.evaluate(() => { const e = envois.filter((z) => z.action === 'tarifs').pop(); return e.action === 'tarifs' && Object.keys(e).join() === 'action,metier,articles' && e.articles.length === 2 && Object.keys(e.articles[0]).join() === 'd,u'; }));
  t('prix moyen des 2 tarifs exacts posé avec ses sources, article introuvable laissé vide', await p.evaluate(() => { const m = presta().materiel; return m.length === 2 && m[0].d.startsWith('Baignoire') && m[0].pu === 500 && m[0].src.sites.join() === 'exemple-a.fr,exemple-c.fr' && m[1].pu === null; }), await p.evaluate(() => presta().materiel)); await p.waitForTimeout(3400); await p.locator('.sp').first().scrollIntoViewIfNeeded(); await vue('16-materiel-ajoute');
  await p.waitForFunction(() => !!presta().mini && !presta().attentePhoto); t('photo de l’article chiffré posée seule', await p.evaluate(() => Calc.miniature(presta()).url === 'https://exemple-a.fr/1' && Disque.lire('photo-' + presta().mini.id + '.txt').startsWith('data:image/jpeg') && envois.filter((e) => e.action === 'photo').length === 1));
  await p.locator('.mini').scrollIntoViewIfNeeded(); await vue('16b-miniature');
  await p.evaluate(() => { ACT.apercu(); }); await p.waitForFunction(() => !!pdfPret); const [dlm] = await Promise.all([p.waitForEvent('download'), p.evaluate(() => pdfPret.doc.save('m.pdf'))]); const pm = path.join(sortie, 'miniature.pdf'); await dlm.saveAs(pm); await p.evaluate(() => { fermer(); retour(); });
  const tm = cp.execFileSync('pdftotext', ['-layout', pm, '-']).toString().replace(/\s+/g, ' '); t('PDF : phrase, articles principaux et miniature', tm.includes('Cette prestation comprend') && tm.includes('Articles principaux :') && tm.includes('Baignoire acrylique 170') && !tm.includes('exemple-a') && cp.execFileSync('pdfimages', ['-list', pm]).toString().trim().split('\n').length >= 4, tm);
  t('ligne sans prix : alerte rouge ; ligne chiffrée : total', await p.evaluate(() => { const b = [...document.querySelectorAll('[data-b]')], a = b[1].querySelector('.et.refuse'); return b[0].innerText.replace(/\s/g, ' ').includes('Total : 500,00 €') && !b[0].querySelector('.refuse') && a.textContent === 'Aucun tarif public trouvé' && getComputedStyle(a).color === 'rgb(161, 35, 21)'; }), await p.evaluate(() => [...document.querySelectorAll('[data-b]')].map((b) => b.innerText)));
  await met('o.materiel.0.qte', '3'); t('total de ligne suivi pendant la saisie', (await total('[data-b="0"] .tl')) === 'Total : 1 500,00 €', await total('[data-b="0"]')); await met('o.materiel.0.qte', '1');
  await p.evaluate(async () => { presta().materiel.push({ d: 'Connecteurs Wago 3 entrées', qte: 60, u: 'pièce', pu: 0.4, client: false, petit: true, src: { urls: ['x'], sites: ['x'], exact: true, taxe: 'TTC', t: aujourdhui() } }); window.lotVu = aChercher(presta()).length; await chercherTarifs(presta(), d, aChercher(presta()).slice(-1)); });
  t('wago : ancien prix à l’unité repris en lot de 100, prix du lot', await p.evaluate(() => { const l = presta().materiel[2], e = envois.filter((z) => z.action === 'tarifs').pop().articles[0]; return lotVu === 2 && l.u === 'lot de 100' && l.qte === 1 && l.pu === 30 && e.u === 'pièce' && e.d.endsWith('(boîte de 50 ou 100)'); }), await p.evaluate(() => presta().materiel[2]));
  await p.evaluate(async () => { const l = presta().materiel[2]; Object.assign(l, { qte: 12, u: '', pu: null }); delete l.src; await chercherTarifs(presta(), d, [l]); }); t('wago : 12 pièces = 1 lot de 50, moyenne des lots de 50 seulement', await p.evaluate(() => { const l = presta().materiel[2]; return l.qte === 1 && l.pu === 13; })); await p.waitForTimeout(3400); await p.locator('.li .sp').last().scrollIntoViewIfNeeded(); await vue('16c-lots');
  await act('prixLigne', '2'); await vue('16d-lot-prix'); await p.evaluate(() => { fermer(); presta().materiel.pop(); sauver(); rafraichir(); });
  await act('prixLigne', '0'); await p.fill('#ach', '200'); await vue('17-marge'); t('marge : achat HT compté TTC', (await total('#mg')).includes('240,00 € TTC. Ta marge : 260,00 €'), await total('#mg'));
  await tap('[data-p="0"]'); t('page source ouverte', await p.evaluate(() => ouvert === 'https://exemple-a.fr/1')); await tap('[data-o="1"]'); t('tarif décoché : moyenne et marge recalculées', (await total('#mg')).includes('Ta marge : 240,00 €') && (await total('#moy')).includes('480,00 €, un seul tarif'), await total('#moy')); await tap('[data-o="1"]'); await tap('#oui');
  t('PDF : ni achat, ni marge, ni source', await p.evaluate(() => { const s = JSON.stringify(Pdf.genere.toString()); return !/achat|margeMateriel|\.src|offres/.test(s) && calcul(d).margeMateriel === 260; }));
  t('prix d’achat retenu pour le prochain devis', await p.evaluate(() => { const l = [{ d: presta().materiel[0].d, u: presta().materiel[0].u, pu: null }]; reprendreAchats(l); return l[0].achat === 240; }));
  await p.evaluate(() => { presta().materiel[0].src.t = '2026-01-01'; rafraichir(); }); t('vieux tarif : signalé et recherche proposée', await p.evaluate(() => aChercher(presta()).length === 2 && alertes().includes('plus de 30 jours')));
  await met('o.materiel.0.pu', '200'); t('prix corrigé à la main : source retirée, perte signalée', await p.evaluate(() => !presta().materiel[0].src && alertes().includes('moins cher que ton achat')) && (await p.locator('.or').first().innerText()).includes('Perte'));
  for (const [c, j, mot] of [[429, { err: 'quota' }, 'limite'], [502, { err: 'solde' }, 'crédit'], [0, '', 'connexion'], [500, '<html>', '500'], [401, { err: 'jeton' }, 'plus relié']]) { await p.evaluate((x) => { repIa = x; }, [c, j]); await act('ia'); await p.waitForFunction((x) => document.querySelector('#toast').textContent.includes(x) && !presta().attente, mot).then(() => t('erreur ' + c + ' expliquée', true), async () => t('erreur ' + c + ' expliquée', false, await p.innerText('#toast'))); }
  await p.evaluate(() => { repIa = null; Ia.appeler('x', { action: 'relier', code: '12345678' }); }); await p.waitForTimeout(150);
  const bornes = await p.evaluate(async () => { const q = { materiel: Array.from({ length: 20 }, (_, i) => ({ d: 'Pièce ' + i, qte: 1, pu: null })) }, compte = () => envois.filter((e) => e.action === 'tarifs').length, a = compte(), r = [];
    const un = chercherTarifs(q, d, aChercher(q)), deux = chercherTarifs(q, d, aChercher(q)); await un; await deux; r.push(compte() - a);
    repIa = [502, { err: 'recherche' }]; const b = compte(); await chercherTarifs(q, d, aChercher(q)); r.push(compte() - b); await new Promise((ok) => setTimeout(ok, 700)); r.push(compte() - b); repIa = null; Ia.oublier(); return r; });
  t('recherche bornée : 20 articles = 3 demandes, double appui ignoré, arrêt à la première panne, aucune relance', bornes.join() === '3,1,1', bornes);
  t('téléphone retiré du site : liaison coupée', await p.evaluate(() => !Ia.relie()));
  await tap('footer [data-a="retour"]'); await act('versDevis'); t('hors métiers : assurance à vérifier', (await p.evaluate(() => String(alertes()))).includes('assurance')); t('pas de réserve « tableau » sans électricité', await p.evaluate(() => !JSON.stringify(d.reserves).includes('tableau électrique') && !JSON.stringify(d.reserves).includes('sur le tableau')), await p.evaluate(() => d.reserves));
  t('sauvegarde sans secret de liaison', await p.evaluate(() => !Disque.lister().some((n) => /jeton|liaison/.test(n))));
  await p.evaluate(() => { tous.filter((x) => x.client.nom.startsWith('MARTIN')).forEach((x) => Disque.supprimer('devis-' + x.id + '.json')); });
  await p.reload(); t('données retrouvées après redémarrage', (await p.locator('main').innerText()).includes('DURAND'));
  await act('ouvrir'); t('retour Android : écran précédent, puis sortie', await p.evaluate(() => retour() === true && vue.nom === 'accueil' && retour() === false));
  // Très long devis : pagination
  const n = await p.evaluate(() => { nouveauDevis({ nom: 'LONG' }); for (let i = 0; i < 3; i++) Catalogue.C.forEach((m) => { const q = ajouterPrestation(m); q.heures = 7; q.photos = tous.find((x) => x.client.nom.startsWith('DURAND')).prestations[0].photos; }); const r = fabriquer(); const a = document.createElement('a'); a.href = r.doc.output('datauristring'); a.download = 'long.pdf'; a.click(); return r.pages; });
  const dl3 = await p.waitForEvent('download').catch(() => null); t('très long devis paginé', n > 8, n);
  t('aucune erreur JavaScript', !erreurs.length, erreurs); t('aucune requête réseau', !reseau.length, reseau);
  await nav.close(); console.log('Captures : ' + sortie); process.exit(ko ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
