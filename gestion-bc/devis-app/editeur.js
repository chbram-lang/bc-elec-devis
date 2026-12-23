(function () {
  var f = document.getElementById('ed'); if (!f) { return; }
  var taux = parseFloat(f.dataset.taux) || 450, depMode = f.dataset.depMode, depTarif = parseFloat(f.dataset.depTarif) || 0;
  function num(v) { v = String(v == null ? '' : v).replace(/[\s\u00a0]/g, '').replace(',', '.'); var x = parseFloat(v); return isFinite(x) && x >= 0 ? x : 0; }
  function r2(x) { return Math.round(x * 100) / 100; }
  function eur(x) { return x.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; }
  function nf(x) { return String(Math.round(x * 100) / 100).replace('.', ','); }
  function q(sel, root) { return (root || f).querySelector(sel); }
  function calc() {
    var marge = num(q('[name="marge"]').value) / 100, pct = num(q('[name="acompte_pct"]').value); if (pct > 100) { pct = 50; }
    var total = 0, jours = 0, matTot = 0, matAchat = 0;
    f.querySelectorAll('[data-p]').forEach(function (card) {
      var i = card.dataset.p, g = function (n) { return q('[name="p[' + i + '][' + n + ']"]', card); };
      var sup = g('suppr'); if (sup && sup.checked) { return; }
      var h = num(g('heures').value), j = h / 7;
      var mat = num(g('forfait') ? g('forfait').value : 0);
      card.querySelectorAll('[name^="p[' + i + '][m]["][name$="][pu]"]').forEach(function (pu) {
        var b = pu.name.slice(0, -4);
        var des = q('[name="' + b + '[designation]"]', card), qt = q('[name="' + b + '[qte]"]', card), cl = q('[name="' + b + '[client]"]', card), sp = q('[name="' + b + '[suppr]"]', card);
        if (!des || des.value.trim() === '' || (cl && (cl.type !== 'checkbox' || cl.checked)) || (sp && sp.checked)) { return; }
        var qn = qt ? num(qt.value) : 1; if (qn <= 0) { qn = 1; }
        mat += qn * num(pu.value);
      });
      var off = g('offert') && g('offert').checked, opt = g('option') && g('option').checked;
      var prix = off ? 0 : r2(mat * (1 + marge) + j * taux);
      var px = q('.px', card); if (px) { px.textContent = eur(prix); }
      var mo = q('.mo', card); if (mo) { mo.textContent = eur(j * taux); }
      var mt = q('.mt', card); if (mt) { mt.textContent = eur(mat); }
      if (!opt) { total += prix; jours += j; if (!off) { matTot += mat * (1 + marge); matAchat += mat; } }
    });
    var dep = depMode === 'facture' && depTarif > 0 ? depTarif * Math.ceil(jours - 1e-9) : 0; total = r2(total + dep);
    var acp = total > 0 ? Math.min(total, Math.max(r2(total * pct / 100), r2(matTot))) : 0;
    var rel = total > 0 && acp > r2(total * pct / 100);
    q('#t-tot').textContent = 'Total : ' + eur(total);
    q('#t-acp').textContent = 'acompte ' + eur(acp) + (rel ? ' (relevé pour couvrir le matériel)' : '');
    q('#t-sld').textContent = 'solde ' + eur(r2(total - acp));
    q('#t-det').textContent = nf(jours * 7) + ' h (' + nf(jours) + ' j) × ' + nf(taux) + ' € par jour · matériel acheté ' + eur(matAchat);
  }
  f.addEventListener('input', calc); f.addEventListener('change', calc);
  f.querySelectorAll('.qsel').forEach(function (s) {
    var t = s.nextElementSibling; function maj() { if (t) { t.style.display = s.value === '__autre__' ? '' : 'none'; } } s.addEventListener('change', maj); maj();
  });
})();
