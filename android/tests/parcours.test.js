// node android/tests/parcours.test.js [dossier de sortie] : parcours complet dans Chromium au format téléphone.
const { chromium } = require('playwright'), path = require('path'), fs = require('fs'), cp = require('child_process');
const sortie = process.argv[2] || fs.mkdtempSync(path.join(require('os').tmpdir(), 'parcours-'));
let ko = 0; const t = (n, ok, i) => { if (!ok) ko++; console.log((ok ? 'ok   ' : 'ÉCHEC ') + n + (ok ? '' : ' : ' + JSON.stringify(i))); };
(async () => {
  const nav = await chromium.launch(), ctx = await nav.newContext({ viewport: { width: 390, height: 800 }, deviceScaleFactor: 1.5, hasTouch: true, isMobile: true, acceptDownloads: true, locale: 'fr-FR' });
  const p = await ctx.newPage(), erreurs = [], reseau = [];
  p.on('pageerror', (e) => erreurs.push(e.message)); p.on('console', (m) => m.type() === 'error' && erreurs.push(m.text()));
  p.on('request', (r) => { if (/^https?:/.test(r.url())) reseau.push(r.url()); });
  p.setDefaultTimeout(5000);
  const vue = async (n) => {
    await p.screenshot({ path: path.join(sortie, n + '.png') });
    const x = await p.evaluate(() => ({ deb: document.documentElement.scrollWidth > innerWidth || document.querySelector('main').scrollWidth > document.querySelector('main').clientWidth,
      petits: [...document.querySelectorAll('button')].filter((b) => b.offsetParent && b.getBoundingClientRect().height < 43).map((b) => b.textContent) }));
    t(n + ' : rien ne déborde, boutons assez grands', !x.deb && !x.petits.length, x);
  };
  const tap = (s) => p.locator(s).first().tap(), act = (a, v) => tap(`[data-a="${a}"]` + (v == null ? '' : `[data-v="${v}"]`));
  const met = (m, v) => p.locator(`[data-m="${m}"]`).fill(v);
  const total = async (s) => (await p.locator(s).first().innerText()).replace(/\s/g, ' ');

  await p.goto('file://' + path.join(__dirname, '../assets/index.html')); await vue('01-bienvenue');
  await met('r.prochain', '14'); await act('commencer'); await vue('02-accueil-vide');
  await act('onglet', 'reglages'); for (const [k, v] of Object.entries({ nom: 'Jean Essai', adresse: '1 rue de l’Exemple, 13000 Ville', tel: '06 00 00 00 00', email: 'essai@example.com', siret: '732 829 321', assurance: 'Assureur Exemple, contrat 000, France', titulaire: 'Jean Essai', iban: 'FR14 2004 1010 0505 0001 3M02 606' })) await met('r.' + k, v);
  t('SIRET faux signalé', await p.locator('#eSiret').isVisible()); await met('r.siret', '732829320'); t('SIRET juste accepté', await p.locator('#eSiret').isHidden()); await vue('03-reglages');
  await act('onglet', 'accueil'); await act('nouveau'); await met('d.client.nom', 'DURAND Élodie'); await met('d.client.adresse', '12 chemin des Pins, 13105 Mimet'); await met('d.client.email', 'client@example.com'); await act('annee', 'Avant 1997'); await met('d.titre', 'Éclairage du jardin et mise en sécurité'); await vue('04-client');
  await act('versTravaux'); await act('choisir'); await vue('05-choisir'); await act('ajouterCat', 'cable');
  await act('rep', 'Le client'); await act('repAutre'); await p.fill('#rep', '70 m environ'); await tap('#oui'); await act('heures', '14'); await act('h+'); await act('h-');
  await met('o.materiel.0.qte', '70'); await met('o.materiel.0.pu', '2,40'); await met('o.materiel.1.pu', '56'); await met('o.materiel.2.pu', '28'); await act('supMat', '3');
  t('prix en direct : 2 j × 320 + 252 = 892,00 €', (await total('#prix')) === '892,00 €', await total('#prix')); await vue('06-prestation');
  // Photo réduite puis placée dans le PDF
  const img = path.join(sortie, 'photo.png'); await p.evaluate(() => { const c = document.createElement('canvas'); c.width = 3000; c.height = 2000; const x = c.getContext('2d'); x.fillStyle = '#6a8f5a'; x.fillRect(0, 0, 3000, 2000); x.fillStyle = '#d9b36c'; x.fillRect(0, 1200, 3000, 300); return c.toDataURL(); }).then((s) => fs.writeFileSync(img, Buffer.from(s.split(',')[1], 'base64')));
  const [ch] = await Promise.all([p.waitForEvent('filechooser'), act('ajPhoto')]); await ch.setFiles(img); await tap('[data-a="photo"]'); await p.fill('#leg', 'Allée où passe le câble'); await tap('#ok');
  t('photo réduite à 1 400 px', await p.evaluate(async () => { const i = new Image(); i.src = Disque.lire(Disque.lister().find((n) => n.startsWith('photo-'))); await i.decode(); return i.width === 1400; }));
  await act('modele'); await tap('footer [data-a="retour"]');
  await act('choisir'); await p.fill('#libre', 'Remplacer 3 prises <salon> & couloir'); await act('ajouterLibre'); await act('heures', '3.5'); await met('o.forfait', '2,5944'); await tap('footer [data-a="retour"]');
  await act('choisir'); await act('ajouterCat', 'terre'); await act('offert'); await met('o.valeurOfferte', '150'); await tap('footer [data-a="retour"]');
  await act('choisir'); await act('ajouterCat', 'portail'); await act('option'); await act('heures', '7'); await tap('footer [data-a="retour"]'); await vue('07-travaux');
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
  await p.reload(); t('données retrouvées après redémarrage', (await p.locator('main').innerText()).includes('DURAND'));
  await act('ouvrir'); t('retour Android : écran précédent, puis sortie', await p.evaluate(() => retour() === true && vue.nom === 'accueil' && retour() === false));
  // Très long devis : pagination
  const n = await p.evaluate(() => { nouveauDevis({ nom: 'LONG' }); for (let i = 0; i < 3; i++) Catalogue.C.forEach((m) => { const q = ajouterPrestation(m); q.heures = 7; q.photos = tous.find((x) => x.client.nom.startsWith('DURAND')).prestations[0].photos; }); const r = fabriquer(); const a = document.createElement('a'); a.href = r.doc.output('datauristring'); a.download = 'long.pdf'; a.click(); return r.pages; });
  const dl3 = await p.waitForEvent('download').catch(() => null); t('devis de 48 prestations paginé', n > 8, n);
  t('aucune erreur JavaScript', !erreurs.length, erreurs); t('aucune requête réseau', !reseau.length, reseau);
  await nav.close(); console.log('Captures : ' + sortie); process.exit(ko ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
