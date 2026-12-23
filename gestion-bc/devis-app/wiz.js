(function () {
  function say(t) { var s = document.getElementById('wst'); if (s) { s.textContent = t; } }
  // Questions : « Autre… » affiche la zone de texte.
  document.querySelectorAll('select.qsel').forEach(function (s) {
    var t = s.nextElementSibling;
    function m() { if (t) { t.style.display = s.value === '__autre__' ? '' : 'none'; } }
    s.addEventListener('change', m); m();
  });
  // Écran matériel : recherche des offres ligne par ligne, puis rechargement.
  var wm = document.getElementById('wm');
  if (wm && window.fetch) {
    var todo = Array.prototype.slice.call(wm.querySelectorAll('[data-todo]')), wgo = document.getElementById('wmgo'), wst = document.getElementById('wmst');
    if (todo.length) {
      var k = 0, skip = false, nok = 0;
      (function suite() {
        if (k >= todo.length) { if (nok > 0) { location.reload(); } else { wst.textContent = 'La recherche automatique est indisponible : saisis le prix TTC à la main ou utilise les liens, puis valide.'; } return; }
        var c = todo[k]; wst.textContent = 'Recherche des offres : article ' + (k + 1) + ' sur ' + todo.length + '… (25 s max par article ; tu peux valider sans attendre)';
        var fd = new FormData(); fd.append('csrf', wm.elements.csrf.value); fd.append('id', wm.getAttribute('data-id')); fd.append('i', c.getAttribute('data-i')); fd.append('j', c.getAttribute('data-j')); if (skip) { fd.append('skip', '1'); }
        fetch('offres.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).catch(function () { return {}; }).then(function (j) { if (j && j.ok) { nok++; } if (j && j.ko) { skip = true; } k++; suite(); });
      })();
    }
  }
  var f = document.getElementById('wf'); if (!f || !window.fetch) { return; }
  var ph = document.getElementById('wph'), vid = document.getElementById('wvid'), go = document.getElementById('wgo');
  var CH = parseInt(f.getAttribute('data-ch'), 10), busy = 0;
  function reduire(file) {
    return createImageBitmap(file).then(function (bm) {
      var k = Math.min(1, 1600 / Math.max(bm.width, bm.height)), c = document.createElement('canvas');
      c.width = Math.round(bm.width * k); c.height = Math.round(bm.height * k);
      c.getContext('2d').drawImage(bm, 0, 0, c.width, c.height);
      return new Promise(function (ok) { c.toBlob(function (b) { ok(new File([b], 'photo.jpg', { type: 'image/jpeg' })); }, 'image/jpeg', 0.8); });
    }).catch(function () { return file; });
  }
  var acc = [];   // les photos s'accumulent : chaque nouvelle sélection s'ajoute aux précédentes
  var liste = document.getElementById('wlist');
  function afficher() {
    var dt = new DataTransfer(); acc.forEach(function (x) { dt.items.add(x); }); ph.files = dt.files;
    if (liste) {
      liste.textContent = '';
      acc.forEach(function (x, k) {
        var b = document.createElement('button'); b.type = 'button'; b.className = 'g'; b.style.margin = '.2rem'; b.textContent = '✕ photo ' + (k + 1);
        b.addEventListener('click', function () { acc.splice(k, 1); afficher(); say(acc.length + ' photo(s) prête(s).'); });
        liste.appendChild(b);
      });
    }
  }
  ph.addEventListener('change', function () {
    var files = Array.prototype.slice.call(ph.files); if (!files.length) { return; }
    busy++; go.disabled = true; say('Réduction des photos…');
    Promise.all(files.map(reduire)).then(function (out) {
      acc = acc.concat(out).slice(0, 20); afficher();
      say(acc.length + ' photo(s) prête(s). Tu peux en ajouter d’autres.'); busy--; go.disabled = busy > 0;
    });
  });
  function uid() { var a = new Uint8Array(16); crypto.getRandomValues(a); return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
  function post(fd) { return fetch('medias.php', { method: 'POST', body: fd, headers: { 'X-Ajax': '1' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function base(act) { var fd = new FormData(); fd.append('csrf', f.elements.csrf.value); fd.append('id', f.getAttribute('data-id')); fd.append('legende', 'Prestation ' + f.getAttribute('data-n') + ' (vidéo)'); fd.append('action', act); return fd; }
  // Vidéo : envoyée tout de suite par morceaux (pas de limite du serveur), pendant que tu rédiges.
  vid.addEventListener('change', function () {
    var file = vid.files[0]; if (!file) { return; }
    if (file.size > 150 * 1024 * 1024) { say('Vidéo trop lourde (150 Mo maximum).'); vid.value = ''; return; }
    var id = uid(), n = Math.ceil(file.size / CH), i = 0; busy++; go.disabled = true;
    function fin(msg) { say(msg); vid.value = ''; busy--; go.disabled = busy > 0; }
    (function next() {
      if (i >= n) { var fd = base('finish'); fd.append('uid', id); return post(fd).then(function (j) { fin(j.ok ? 'Vidéo ajoutée ✔' : (j.err || 'Échec de l’envoi de la vidéo.')); }); }
      var fd2 = base('chunk'); fd2.append('uid', id); fd2.append('idx', String(i)); fd2.append('morceau', file.slice(i * CH, (i + 1) * CH), 'm.bin');
      say('Envoi de la vidéo : ' + Math.round(100 * i / n) + ' %');
      return post(fd2).then(function (j) { if (!j.ok) { return fin(j.err || 'Échec de l’envoi de la vidéo.'); } i++; return next(); });
    })().catch(function () { fin('Envoi de la vidéo impossible (réseau ?). Réessaie.'); });
  });
  f.addEventListener('submit', function () { go.disabled = true; go.textContent = 'Analyse en cours… (10 à 40 s)'; });
})();
