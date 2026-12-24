# Devis BC Elec, appli Android

Appli autonome : écrans dans `assets/` (HTML et JavaScript sans dépendance, sauf jsPDF), coque Android dans `src/`. Aucune permission, aucune requête réseau, données dans les fichiers privés de l'appli.

- Fabriquer l'APK : `android/construire.sh sortie.apk` (outils et clé de signature expliqués en tête du script). Augmenter `versionCode` à chaque livraison.
- Calculs : `assets/calc.js` est le portage de `gestion-bc/devis-app/_dv_calc.php`. `node android/tests/calc.test.js` compare les deux.
- Parcours au format téléphone : `node android/tests/parcours.test.js dossier` (Playwright, pdftotext).
- Appli réelle : `android/tests/emulateur.test.js`, lancé par GitHub Actions.
