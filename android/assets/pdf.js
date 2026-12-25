// Mise en page du devis client en PDF A4 (jsPDF). Aucun calcul ici : tout vient de calc.js.
(function (racine) {
  'use strict';
  const BLEU = [15, 42, 67], JAUNE = [245, 179, 1], GRIS = [74, 89, 104], TRAIT = [217, 224, 231], FOND = [243, 245, 247], VERT = [20, 97, 58], NOIR = [20, 32, 43];
  const G = 14, D = 196, L = D - G, BAS = 279;
  // Les polices standard du PDF ne connaissent que les caractères d'Europe de l'Ouest.
  const REMPL = { '\u202f': ' ', '\u00a0': ' ', '−': '-', '≥': '>=', '≤': '<=', 'Ω': 'ohm', '→': '->', '✓': '-', '\t': ' ', '\u2011': '-' };
  const net = (s) => String(s == null ? '' : s).normalize('NFC').replace(/[\u202f\u00a0−≥≤Ω→✓\t\u2011]/g, (c) => REMPL[c])
    .replace(/[^\n\x20-\x7e\xa1-\xff€‚ƒ„…†‡ˆ‰Š‹ŒŽ‘’“”•–—˜™š›œžŸ]/g, '');

  function genere({ devis: d, profil: p, calcul: c, photos, Calc }) {
    const doc = new racine.jspdf.jsPDF({ unit: 'mm', format: 'a4', compress: true });
    const fichier = Calc.nomFichier(d), eur = Calc.euros;
    let y = G;
    const police = (taille, gras, couleur) => { doc.setFont('helvetica', gras ? 'bold' : 'normal'); doc.setFontSize(taille); doc.setTextColor(...(couleur || NOIR)); };
    const h = (taille) => taille * 0.3528 * 1.32;
    const coupe = (s, larg) => doc.splitTextToSize(net(s), larg);
    const place = (haut) => { if (y + haut > BAS) { doc.addPage(); y = G + 2; return true; } return false; };
    // Paragraphe qui passe à la page suivante ligne par ligne.
    function para(s, o = {}) {
      const t = o.t || 9.5, x = o.x || G;
      police(t, o.gras, o.c);
      for (const l of coupe(s, o.l || D - x)) { if (place(h(t))) police(t, o.gras, o.c); doc.text(l, x, y + t * 0.3528); y += h(t); }
      y += o.apres || 0;
    }
    function puce(s) {
      police(9.5); const n = coupe(s, L - 5).length * h(9.5);
      place(Math.min(n, 20)); doc.setFillColor(...JAUNE); doc.circle(G + 1.3, y + 2, 0.8, 'F'); para(s, { x: G + 5, apres: 0.9 });
    }
    function titre(s, suite) {
      y += 4; place(9 + (suite || 12)); police(11.5, true, BLEU); doc.text(net(s), G, y + 4);
      doc.setDrawColor(...JAUNE); doc.setLineWidth(0.7); doc.line(G, y + 6, G + 14, y + 6); y += 9;
    }
    function image(ph, x, yy, larg, haut) {
      try {
        const i = doc.getImageProperties(ph.data), k = Math.min(larg / i.width, haut / i.height);
        doc.addImage(ph.data, i.fileType, x, yy, i.width * k, i.height * k, undefined, 'FAST'); return i.height * k;
      } catch (e) { return 0; }
    }
    function photosDe(pr) {
      const lot = (pr.photos || []).filter((x) => x.on !== false && photos[x.id]);
      for (let i = 0; i < lot.length; i += 3) {
        place(48); let max = 0;
        lot.slice(i, i + 3).forEach((x, k) => {
          const xx = G + 3 + k * 60, hi = image({ data: photos[x.id] }, xx, y + 1, 57, 40); let hl = hi;
          if (x.legende) { police(8, false, GRIS); const ls = coupe(x.legende, 57).slice(0, 2); doc.text(ls, xx, y + hi + 4.5); hl += 3 + ls.length * 3.5; }
          max = Math.max(max, hl);
        });
        y += max + 4;
      }
    }

    // En-tête : l'artisan à gauche, le devis à droite.
    let xt = G, haut1 = y; const haut0 = y;
    let yg = y + 5;
    if (p.logo) {
      let large = false; try { const i = doc.getImageProperties(p.logo); large = i.width > 1.6 * i.height; } catch (e) { /* logo illisible */ }
      // Un logo en longueur se place au-dessus du nom, un logo carré à sa gauche.
      const i = large ? image({ data: p.logo }, G, y, 62, 20) : image({ data: p.logo }, G, y, 24, 24);
      if (i && large) yg = y + i + 7; else if (i) { xt = G + 28; haut1 = y + i; }
    }
    police(14, true, BLEU); for (const l of coupe(p.raison, 112 - xt)) { doc.text(l, xt, yg); yg += 6; }
    police(9, false, GRIS);
    [p.nom, p.metier, p.adresse, [p.tel, p.email].filter(Boolean).join(' · '), p.siret ? 'SIREN / SIRET : ' + p.siret : ''].filter(Boolean)
      .forEach((s) => { for (const l of coupe(s, 114 - xt)) { doc.text(l, xt, yg); yg += 4.1; } });
    const bx = 122, bl = D - bx;
    doc.setFillColor(...BLEU); doc.roundedRect(bx, haut0, bl, 25, 2, 2, 'F');
    police(13, true, [255, 255, 255]); doc.text(net('Devis n° ' + d.numero), bx + 5, haut0 + 8);
    police(9.5, false, [255, 255, 255]);
    doc.text(net('Date : ' + Calc.dateFr(d.date) + '   Version : v' + (d.version || 1)), bx + 5, haut0 + 14.5);
    doc.text(net('Valable ' + (d.validite || 30) + ' jours'), bx + 5, haut0 + 20);
    y = Math.max(yg, haut1 + 1, haut0 + 27) + 3;

    // Client
    const cl = [[d.client.nom, true], [d.client.adresse], [[d.client.tel, d.client.email].filter(Boolean).join(' · ')]].filter((x) => x[0]);
    police(9.5); const lc = cl.flatMap(([s, g]) => coupe(s, L - 10).map((l) => [l, g]));
    doc.setFillColor(...FOND); doc.roundedRect(G, y, L, 9 + lc.length * 4.6, 2, 2, 'F');
    police(8, true, GRIS); doc.text('CLIENT', G + 5, y + 5.5); let yc = y + 10.5;
    for (const [l, g] of lc) { police(9.5, g); doc.text(l, G + 5, yc); yc += 4.6; }
    y = yc + 3;
    if (d.titre) para('Objet : ' + d.titre, { t: 11, gras: true, c: BLEU, apres: 1 });

    // Prestations
    function entete(droite) {
      doc.setFillColor(...BLEU); doc.rect(G, y, L, 7, 'F'); police(9, true, [255, 255, 255]);
      doc.text('Prestation', G + 3, y + 4.8); doc.text(droite, D - 3, y + 4.8, { align: 'right' }); y += 9;
    }
    function ligne(pr, no, dessinePrix) {
      // Miniature à gauche, texte à sa droite. Sans photo, le texte prend toute la place.
      const m = Calc.miniature(pr), vu = m && photos[m.id] ? m : null, x = vu ? G + 31 : G + 3, larg = vu ? 107 : 135, art = Calc.principaux(pr);
      police(10.5, true); const lt = coupe(no + '. ' + pr.titre, larg - 3);
      place(Math.max(lt.length * 5 + 10, vu ? 28 : 0));
      const y0 = y, page = doc.getNumberOfPages(); if (vu) image({ data: photos[vu.id] }, G + 3, y + 1, 24, 24);
      police(10.5, true); doc.text(lt, x, y + 4); dessinePrix(y0 + 4); y += lt.length * 5 + 1;
      const phrase = Calc.comprend(pr); if (phrase) para(phrase, { t: 9, x, l: larg });
      if (art.length) { para(art.length > 1 ? 'Articles principaux :' : 'Article principal :', { t: 9, gras: true, x, l: larg }); for (const l of art) para('•  ' + l.d.trim(), { t: 9, x: x + 2, l: larg - 2 }); }
      if (pr.note) para(pr.note, { t: 9, c: GRIS, x, l: larg });
      const rep = (pr.questions || []).filter((x) => x.rep);
      if (rep.length) para('Précisions : ' + rep.map((x) => x.q.replace(/\s*\?$/, '') + ' : ' + x.rep).join(' ; ') + '.', { t: 9, c: GRIS, x, l: larg });
      if (vu && doc.getNumberOfPages() === page) y = Math.max(y, y0 + 26);
      photosDe(pr);
      y += 1.5; doc.setDrawColor(...TRAIT); doc.setLineWidth(0.25); doc.line(G, y, D, y); y += 2;
    }
    const droite = (s, yy, t, gras, coul) => { police(t, gras, coul); doc.text(net(s), D - 3, yy, { align: 'right' }); };
    function barre(valeur, yy) {
      droite('Offert', yy, 10.5, true, VERT);
      if (valeur > 0) { const lo = doc.getTextWidth('Offert'); police(9.5, false, GRIS); const s = net(eur(valeur)), w = doc.getTextWidth(s), xd = D - 3 - lo - 3;
        doc.text(s, xd, yy, { align: 'right' }); doc.setDrawColor(...GRIS); doc.setLineWidth(0.3); doc.line(xd - w, yy - 1.1, xd, yy - 1.1); }
    }
    entete('Prix');
    c.lignes.forEach((l, n) => { const pr = d.prestations[l.i];
      ligne(pr, n + 1, (yy) => (l.offert ? barre(pr.valeurOfferte || 0, yy) : droite(eur(l.prix), yy, 10.5, true))); });
    if (c.deplacement.valeur > 0) {
      place(9); police(10.5, true); doc.text('Déplacement', G + 3, y + 4);
      if (c.deplacement.mode === 'facture') droite(eur(c.deplacement.prix), y + 4, 10.5, true); else barre(c.deplacement.valeur, y + 4);
      y += 8;
    }
    place(20); doc.setFillColor(...JAUNE); doc.roundedRect(G, y, L, 11, 1.5, 1.5, 'F');
    police(13, true, BLEU); doc.text('Total', G + 4, y + 7.4); droite(eur(c.total), y + 7.4, 14, true, BLEU); y += 13;
    if (c.materiel > 0) para('Matériel compris, à titre indicatif : ' + eur(c.materiel) + ', soit ' + c.partMateriel + ' % du total.', { t: 9, c: GRIS });

    // Règlement
    titre('Règlement', 26);
    para('À la validation du devis : ' + eur(c.acompte) + (c.materiel > 0 ? ', somme qui couvre le matériel à acquérir.' : '.'));
    para('À la livraison : ' + eur(c.solde) + '.');
    if (d.afficherRib !== false && p.iban) para('Virement : ' + (p.titulaire ? p.titulaire + ', ' : '') + 'IBAN ' + p.iban.replace(/\s/g, '').replace(/(.{4})(?=.)/g, '$1 ') + (p.bic ? ', BIC ' + p.bic : '') + '.');

    const prep = (d.prepare || []).filter((x) => x.on);
    if (prep.length) { titre('Ce que vous préparez'); prep.forEach((x) => puce(x.txt)); }
    const res = racine.Reserves.textes(d);
    if (res.length) { titre('Devis sous réserve'); res.forEach(puce); }

    titre('Mentions', 20);
    para('Prix valables ' + (d.validite || 30) + ' jours à compter du ' + Calc.dateFr(d.date) + '. TVA non applicable, article 293 B du CGI.', { t: 9 });
    if (p.assurance) para('Assurance professionnelle : ' + p.assurance + '.', { t: 9 });
    if (p.mentions) para(p.mentions, { t: 9 });

    y += 4; place(38); doc.setDrawColor(...BLEU); doc.setLineWidth(0.4); doc.roundedRect(G, y, L, 34, 2, 2, 'S');
    police(9.5, true, BLEU); doc.text('Bon pour accord', G + 5, y + 6.5);
    police(9, false, GRIS); doc.text('Date et signature du client, précédées de la mention « Bon pour accord » :', G + 5, y + 12); y += 38;

    // Options : page à part, hors total.
    if (c.options.length) {
      doc.addPage(); y = G + 2; police(14, true, BLEU); doc.text('Options facultatives', G, y + 4); y += 8;
      para('Ces options ne sont pas comprises dans le total. Les prix sont estimatifs : le matériel peut évoluer. Chaque option retenue fera l’objet d’un chiffrage définitif avant accord.', { t: 9.5, c: GRIS, apres: 2 });
      entete('Prix estimatif');
      c.options.forEach((l, n) => ligne(d.prestations[l.i], n + 1, (yy) => droite(l.prix > 0 && !l.sansPrix ? eur(l.prix) : 'À chiffrer', yy, 10.5, true)));
    }
    const n = doc.getNumberOfPages();
    for (let i = 1; i <= n; i++) { doc.setPage(i); police(8, false, GRIS); doc.text(net(fichier.replace(/\.pdf$/, '')), G, 289); doc.text('Page ' + i + ' / ' + n, D, 289, { align: 'right' }); }
    doc.setProperties({ title: fichier.replace(/\.pdf$/, ''), author: net(p.raison), creator: 'Devis BC Elec' });
    return { doc, fichier, pages: n };
  }
  racine.Pdf = { genere, net };
})(self);
