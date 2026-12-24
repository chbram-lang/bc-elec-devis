#!/usr/bin/env bash
# Fabrique l'APK sans Android Studio, avec les outils Android d'Ubuntu :
#   sudo apt-get install --no-install-recommends aapt apksigner zipalign dalvik-exchange android-sdk-platform-23 openjdk-21-jdk-headless
# Usage : construire.sh sortie.apk
# Signature : CLE (fichier .p12) et CLE_MDP. Sans elles, une clé d'essai jetable est créée.
# ESSAI=1 : version pilotable par les tests, à ne jamais installer chez l'artisan.
# Garder toujours la même clé : sinon Android refuse la mise à jour de l'appli installée.
set -euo pipefail
SORTIE=$(realpath -m "${1:?Usage : construire.sh sortie.apk}")
cd "$(dirname "$0")"
JAR=${ANDROID_JAR:-/usr/lib/android-sdk/platforms/android-23/android.jar}
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
mkdir -p "$T/gen" "$T/classes" "$(dirname "$SORTIE")"
aapt package -f -m -J "$T/gen" -M AndroidManifest.xml -S res -I "$JAR"
javac -nowarn -Xlint:-options -encoding UTF-8 -source 8 -target 8 -bootclasspath "$JAR" -d "$T/classes" $(find src "$T/gen" -name '*.java')
dalvik-exchange --dex --min-sdk-version=26 --output="$T/classes.dex" "$T/classes"
aapt package ${ESSAI:+--debug-mode} -f -0 arsc -M AndroidManifest.xml -S res -A assets -I "$JAR" -F "$T/brut.apk"
(cd "$T" && aapt add brut.apk classes.dex >/dev/null)
zipalign -f 4 "$T/brut.apk" "$T/aligne.apk"
if [ -z "${CLE:-}" ]; then
  CLE="$T/essai.p12"; CLE_MDP=essai-jetable
  keytool -genkeypair -keystore "$CLE" -storetype PKCS12 -storepass "$CLE_MDP" -alias devis -keyalg RSA -keysize 2048 -validity 30 -dname "CN=Essai" 2>/dev/null
fi
export CLE_MDP
apksigner sign --ks "$CLE" --ks-key-alias devis --ks-pass env:CLE_MDP --out "$SORTIE" "$T/aligne.apk"
apksigner verify "$SORTIE"
echo "APK : $SORTIE ($(du -h "$SORTIE" | cut -f1))"
