// node android/tests/emulateur.test.js essai.apk : l'appli réelle sur un émulateur Android (APK construit avec ESSAI=1).
const cp = require('child_process');
const apk = process.argv[2], PAQ = 'fr.bcelec.devis';
const adb = (...a) => cp.execFileSync('adb', a, { encoding: 'utf8', maxBuffer: 1e8 }), dodo = (ms) => new Promise((r) => setTimeout(r, ms));
let ko = 0; const t = (n, ok, i) => { if (!ok) ko++; console.log((ok ? '::notice::ok ' : '::error::ÉCHEC ') + n + (ok ? '' : ' : ' + JSON.stringify(i))); };
async function attendre(f, n = 40) { for (let i = 0; i < n; i++) { try { const r = await f(); if (r) return r; } catch (e) { /* pas encore prêt */ } await dodo(1000); } return null; }
async function brancher() {
  const pid = await attendre(() => adb('shell', 'pidof', PAQ).trim());
  await attendre(() => adb('shell', 'cat', '/proc/net/unix').includes('webview_devtools_remote_' + pid));
  adb('forward', 'tcp:9333', 'localabstract:webview_devtools_remote_' + pid);
  const [page] = await attendre(async () => (await (await fetch('http://127.0.0.1:9333/json')).json()).filter((x) => x.url.includes('index.html')));
  const ws = new WebSocket(page.webSocketDebuggerUrl); await new Promise((ok, non) => { ws.onopen = ok; ws.onerror = non; });
  let n = 0; const att = {}; ws.onmessage = (m) => { const x = JSON.parse(m.data); if (att[x.id]) att[x.id](x); };
  const js = (expression) => new Promise((ok, non) => { const id = ++n; att[id] = (x) => (x.result && x.result.exceptionDetails ? non(new Error(JSON.stringify(x.result.exceptionDetails))) : ok(x.result.result.value)); ws.send(JSON.stringify({ id, method: 'Runtime.evaluate', params: { expression, awaitPromise: true, returnByValue: true } })); });
  if (!await attendre(() => js("document.readyState === 'complete' && typeof ACT === 'object'"), 60)) throw new Error('écrans non chargés : ' + await js('document.readyState + document.documentElement.outerHTML.slice(0, 900)'));
  return { js, fin: () => ws.close() };
}
const lancer = () => adb('shell', 'am', 'start', '-W', '-n', PAQ + '/.MainActivity');
const devant = () => adb('shell', 'dumpsys', 'activity', 'activities').split('\n').filter((l) => /ResumedActivity/.test(l)).join(' ');
(async () => {
  adb('install', '-r', apk); lancer(); let a = await brancher();
  t('écran de bienvenue affiché', (await a.js('document.body.innerText')).includes('Bienvenue'));
  t('pont Android présent, mémoire vide', await a.js('!!window.Natif && Disque.lister().length === 0'));
  await a.js(`ACT.commencer(); ACT.nouveau(); d.client.nom = 'DURAND Élodie'; ACT.versTravaux(); { const p = ajouterPrestation(Catalogue.C.find((m) => m.id === 'cable')); p.heures = 14; p.forfait = 252; p.materiel = []; } sauver(); 1`);
  await a.js(`(async () => { const c = document.createElement('canvas'); c.width = 2000; c.height = 1500; c.getContext('2d').fillRect(0, 0, 900, 900); const b = await new Promise((r) => c.toBlob(r)); const id = uid(); garder('photo-' + id + '.txt', await reduire(b, 1400, 'image/jpeg')); d.prestations[0].photos.push({ id, legende: 'Essai', on: true }); sauver(); ACT.versDevis(); return 1; })()`);
  t('total affiché 892,00 €', (await a.js('document.body.innerText')).replace(/\s/g, ' ').includes('892,00 €'));
  await a.js('ACT.apercu(); 1'); const im = await attendre(() => a.js(`(async () => { const i = [...document.querySelectorAll('#pages img')]; if (!i.length) return ''; await i[0].decode(); return i.length + ' × ' + i[0].naturalWidth; })()`), 20);
  t('PDF rendu par Android', im === '2 × 1100' || im === '1 × 1100', im);
  // Le vrai site doit répondre (404 avant sa mise à jour, 401 après) ; aucune donnée n'est envoyée.
  const rep = await a.js(`appelerIa({ action: 'materiel' }).then((r) => r.code)`); t('le site répond à l’appli', rep === 404 || rep === 401, rep); console.log('::notice::code du site : ' + rep);
  t('non reliée au départ', await a.js('Ia.relie() === false')); t('les écrans restent sans accès au réseau', await a.js(`fetch('https://bc-elec-domotique.fr/').then(() => false, () => true)`));
  a.fin(); adb('shell', 'am', 'force-stop', PAQ); lancer(); a = await brancher();
  t('devis, accents et photo retrouvés après arrêt forcé', await a.js(`tous.length === 1 && tous[0].client.nom === 'DURAND Élodie' && Disque.lire('photo-' + tous[0].prestations[0].photos[0].id + '.txt').startsWith('data:image/jpeg')`));
  await a.js(`ACT.ouvrir(tous[0].id); ACT.apercu(); 1`); await dodo(4000);
  adb('shell', 'input', 'keyevent', 'BACK'); await dodo(1500); t('bouton Retour : revient au devis', (await a.js('vue.nom')) === 'devis', await a.js('vue.nom'));
  await a.js('ACT.apercu(); 1'); await dodo(4000); await a.js('ACT.enregistrerPdf(); 1'); await dodo(4000); t('enregistrement : écran de choix du dossier', /documentsui/i.test(devant()), devant());
  adb('shell', 'input', 'keyevent', 'BACK'); await dodo(2000); await a.js('ACT.partager(); 1'); await dodo(4000); t('partage : choix de l’appli', /chooser|resolver/i.test(devant()), devant());
  adb('shell', 'input', 'keyevent', 'BACK'); await dodo(2000); a.fin();
  const j = adb('logcat', '-d', '-s', 'AndroidRuntime:E'); t('aucun plantage', !j.includes(PAQ), j.slice(-1500));
  process.exit(ko ? 1 : 0);
})().catch((e) => { console.log('::error::' + String(e.stack).replace(/\n/g, ' | ')); process.exit(1); });
