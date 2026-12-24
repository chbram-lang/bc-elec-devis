# Mes devis, appli Android tous corps de métier

Appli autonome : écrans dans `assets/` (HTML et JavaScript sans dépendance, sauf jsPDF), coque Android dans `src/`. Données dans les fichiers privés de l'appli. Les écrans n'ont pas accès au réseau.

Liste de matériel : `MainActivity.demanderAuSite` appelle `gestion-bc/devis-app/api.php`, qui interroge DeepSeek avec la clé rangée sur le serveur. L'appli ne contient aucune clé. Elle reçoit un jeton propre au téléphone, contre un code à usage unique créé dans `relier.php`. Le nom, l'adresse et les coordonnées du client sont masqués avant l'envoi ; les liens et les prix sont retirés de la réponse.


- Fabriquer l'APK : `android/construire.sh sortie.apk` (outils et clé de signature expliqués en tête du script). Augmenter `versionCode` à chaque livraison.
- Calculs : `assets/calc.js` est le portage de `gestion-bc/devis-app/_dv_calc.php`. `node android/tests/calc.test.js` compare les deux.
- Parcours au format téléphone : `node android/tests/parcours.test.js dossier` (Playwright, pdftotext).
- Appli réelle : `android/tests/emulateur.test.js`, lancé par GitHub Actions.
