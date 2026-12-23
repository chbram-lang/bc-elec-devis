(function () {
  var f = document.getElementById('mf'); if (!f || !window.fetch) { return; }
  var st = document.getElementById('mst'), CH = parseInt(f.getAttribute('data-ch'), 10), MAXV = parseInt(f.getAttribute('data-max-video'), 10);
  function say(t) { if (st) { st.textContent = t; } }
  function uid() { var a = new Uint8Array(16); crypto.getRandomValues(a); return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
  function post(fd) { return fetch('medias.php', { method: 'POST', body: fd, headers: { 'X-Ajax': '1' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function base() { var fd = new FormData(); fd.append('csrf', f.elements.csrf.value); fd.append('id', f.elements.id.value); fd.append('legende', f.elements.legende.value); return fd; }
  function done(j) { if (j.ok) { location.href = 'medias.php?id=' + f.elements.id.value; } else { say(j.err || 'Échec de l’envoi.'); f.querySelector('button').disabled = false; } }
  function reduire(file) {
    return createImageBitmap(file).then(function (bm) {
      var k = Math.min(1, 1600 / Math.max(bm.width, bm.height)), c = document.createElement('canvas');
      c.width = Math.round(bm.width * k); c.height = Math.round(bm.height * k);
      c.getContext('2d').drawImage(bm, 0, 0, c.width, c.height);
      return new Promise(function (ok) { c.toBlob(ok, 'image/jpeg', 0.8); });
    });
  }
  function video(file) {
    var id = uid(), n = Math.ceil(file.size / CH), i = 0;
    function next() {
      if (i >= n) { var fd = base(); fd.append('action', 'finish'); fd.append('uid', id); return post(fd).then(done); }
      var fd2 = base(); fd2.append('action', 'chunk'); fd2.append('uid', id); fd2.append('idx', String(i));
      fd2.append('morceau', file.slice(i * CH, (i + 1) * CH), 'm.bin');
      say('Envoi de la vidéo : ' + Math.round(100 * i / n) + ' %');
      return post(fd2).then(function (j) { if (!j.ok) { return done(j); } i++; return next(); });
    }
    return next();
  }
  f.addEventListener('submit', function (e) {
    var file = f.elements.fichier.files[0]; if (!file) { return; }
    e.preventDefault(); f.querySelector('button').disabled = true;
    var fail = function () { say('Envoi impossible (réseau ?). Réessaie.'); f.querySelector('button').disabled = false; };
    if (/^video\//.test(file.type) || /\.(mp4|mov)$/i.test(file.name)) {
      if (file.size > MAXV) { say('Vidéo trop lourde (150 Mo maximum).'); f.querySelector('button').disabled = false; return; }
      video(file).catch(fail); return;
    }
    say('Réduction de la photo…');
    reduire(file).then(function (blob) {
      var fd = base(); fd.append('fichier', blob, 'photo.jpg'); say('Envoi…'); return post(fd).then(done);
    }).catch(function () { say('Photo illisible par le navigateur : envoi sans réduction…'); var fd = new FormData(f); return post(fd).then(done).catch(fail); });
  });
})();
