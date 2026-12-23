(function () {
  var b = document.getElementById('copier');
  if (!b) { return; }
  b.addEventListener('click', function () {
    var el = document.getElementById('res');
    var t = el ? el.innerText : '';
    function ok() { b.textContent = 'Copié ✔'; setTimeout(function () { b.textContent = 'Copier la réponse'; }, 2500); }
    function repli() {
      var r = document.createRange(); r.selectNodeContents(el);
      var s = window.getSelection(); s.removeAllRanges(); s.addRange(r);
      try { document.execCommand('copy'); ok(); } catch (e) { b.textContent = 'Sélectionne le texte à la main'; }
    }
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(t).then(ok, repli); } else { repli(); }
  });
})();
