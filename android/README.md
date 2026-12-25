# Mes devis, appli Android tous corps de métier

Appli autonome : écrans dans `assets/` (HTML et JavaScript sans dépendance, sauf jsPDF), coque Android dans `src/`. Données dans les fichiers privés de l'appli. Les écrans n'ont pas accès au réseau.

Liste de matériel : `MainActivity.demanderAuSite` appelle `gestion-bc/devis-app/api.php`, qui interroge DeepSeek avec la clé rangée sur le serveur. L'appli ne contient aucune clé. Elle reçoit un jeton propre au téléphone, contre un code à usage unique créé dans `relier.php`. Le nom, l'adresse et les coordonnées du client sont masqués avant l'envoi ; les liens et les prix sont retirés de la réponse.

Tarifs publics (`action: tarifs`) : la recherche web de DeepSeek donne les pages, l'IA y repère le prix, et le serveur refuse tout montant absent de la page. La moyenne des tarifs TTC du même article devient le prix client. Le prix d'achat, facultatif, reste sur le téléphone et n'apparaît jamais sur le PDF.

Petits consommables (connecteurs, vis, chevilles, colliers…) : comptés en lots de 50 ou 100, arrondis au lot supérieur (`Calc.enLots`). Seuls les tarifs d'un lot de cette taille entrent dans la moyenne (`Calc.offresLot`).


- Fabriquer l'APK : `android/construire.sh sortie.apk` (outils et clé de signature expliqués en tête du script). Augmenter `versionCode` à chaque livraison.
- Calculs : `assets/calc.js` est le portage de `gestion-bc/devis-app/_dv_calc.php`. `node android/tests/calc.test.js` compare les deux.
- Parcours au format téléphone : `node android/tests/parcours.test.js dossier` (Playwright, pdftotext).
- Appli réelle : `android/tests/emulateur.test.js`, lancé par GitHub Actions.

PDF : logo (repris de `assets/logo.svg` du site, `action: logo`), et pour chaque prestation une miniature, une phrase « comprend » et 3 articles principaux. La miniature vient de la page d'un tarif retenu pour l'article exact (`action: photo`), ou de l'artisan.
