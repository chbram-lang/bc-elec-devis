package fr.bcelec.devis;

import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.Intent;
import android.content.pm.ApplicationInfo;
import android.graphics.Bitmap;
import android.graphics.Color;
import android.graphics.pdf.PdfRenderer;
import android.net.Uri;
import android.os.Bundle;
import android.os.ParcelFileDescriptor;
import android.provider.MediaStore;
import android.util.AtomicFile;
import android.util.Base64;
import android.webkit.JavascriptInterface;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Toast;
import java.io.ByteArrayOutputStream;
import java.io.File;
import java.io.FileOutputStream;
import java.io.OutputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import org.json.JSONArray;
import org.json.JSONObject;

/** Affiche les écrans (dossier assets) et leur donne accès aux fichiers, au partage et à l'appareil photo. */
public class MainActivity extends Activity {
    private static final int CHOISIR = 1, ENREGISTRER = 2;
    private static final String SITE = "https://bc-elec-domotique.fr/gestion-bc/devis-app/";
    private WebView web;
    private ValueCallback<Uri[]> attente;
    private byte[] aEcrire;
    private File photo;

    @Override protected void onCreate(Bundle etat) {
        super.onCreate(etat);
        photo = new File(Partage.dossier(this), "photo.jpg");
        if ((getApplicationInfo().flags & ApplicationInfo.FLAG_DEBUGGABLE) != 0) WebView.setWebContentsDebuggingEnabled(true); // essais automatiques seulement
        web = new WebView(this);
        web.setBackgroundColor(Color.rgb(243, 245, 247));
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setAllowFileAccess(false); // les écrans viennent de file:///android_asset, qui reste lisible
        s.setAllowContentAccess(true);
        s.setBlockNetworkLoads(true);
        web.addJavascriptInterface(new Pont(), "Natif");
        web.setWebViewClient(new WebViewClient() {
            @Override @SuppressWarnings("deprecation") public boolean shouldOverrideUrlLoading(WebView v, String url) { return true; }
        });
        web.setWebChromeClient(new WebChromeClient() {
            @Override public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> retour, FileChooserParams p) {
                if (attente != null) attente.onReceiveValue(null);
                attente = retour;
                String[] types = p.getAcceptTypes();
                boolean image = types != null && types.length > 0 && types[0].startsWith("image/");
                Intent i = new Intent(Intent.ACTION_GET_CONTENT).addCategory(Intent.CATEGORY_OPENABLE).setType(image ? "image/*" : "*/*");
                i.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, p.getMode() == FileChooserParams.MODE_OPEN_MULTIPLE);
                Intent choix = Intent.createChooser(i, image ? "Ajouter une photo" : "Choisir un fichier");
                if (image) {
                    photo.delete();
                    Uri u = Partage.adresse(photo);
                    Intent appareil = new Intent(MediaStore.ACTION_IMAGE_CAPTURE).putExtra(MediaStore.EXTRA_OUTPUT, u);
                    appareil.setClipData(ClipData.newRawUri("", u));
                    appareil.addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION | Intent.FLAG_GRANT_READ_URI_PERMISSION);
                    choix.putExtra(Intent.EXTRA_INITIAL_INTENTS, new Intent[] {appareil});
                }
                try { startActivityForResult(choix, CHOISIR); } catch (ActivityNotFoundException e) { attente = null; return false; }
                return true;
            }
        });
        setContentView(web);
        web.loadUrl("file:///android_asset/index.html");
    }

    @Override protected void onActivityResult(int code, int resultat, Intent r) {
        if (code == CHOISIR && attente != null) {
            Uri[] u = null;
            if (resultat == RESULT_OK) {
                if (r != null && r.getClipData() != null && r.getClipData().getItemCount() > 0 && !Partage.adresse(photo).equals(r.getClipData().getItemAt(0).getUri())) {
                    u = new Uri[r.getClipData().getItemCount()];
                    for (int i = 0; i < u.length; i++) u[i] = r.getClipData().getItemAt(i).getUri();
                } else if (r != null && r.getData() != null) u = new Uri[] {r.getData()};
                else if (photo.length() > 0) u = new Uri[] {Partage.adresse(photo)};
            }
            attente.onReceiveValue(u);
            attente = null;
        } else if (code == ENREGISTRER) {
            byte[] o = aEcrire;
            aEcrire = null;
            if (resultat != RESULT_OK || r == null || r.getData() == null) return;
            if (o == null) { dire("Enregistrement interrompu : recommence."); return; }
            try (OutputStream f = getContentResolver().openOutputStream(r.getData())) { f.write(o); dire("Fichier enregistré."); }
            catch (Exception e) { dire("Le fichier n’a pas pu être enregistré."); }
        }
    }

    @Override public void onBackPressed() {
        web.evaluateJavascript("window.retour ? retour() : false", new ValueCallback<String>() {
            @Override public void onReceiveValue(String v) { if (!"true".equals(v)) finish(); }
        });
    }
    @Override protected void onDestroy() { web.destroy(); super.onDestroy(); }
    private void dire(String s) { Toast.makeText(this, s, Toast.LENGTH_LONG).show(); }

    private File ecrireTemporaire(String nom, byte[] o) throws Exception {
        File d = Partage.dossier(this);
        File[] anciens = d.listFiles();
        if (anciens != null) for (File f : anciens) if (System.currentTimeMillis() - f.lastModified() > 86400000L) f.delete();
        File f = new File(d, nom.replaceAll("[/\\\\\\p{Cntrl}]", " ").replaceAll("^\\.+", ""));
        try (FileOutputStream s = new FileOutputStream(f)) { s.write(o); }
        return f;
    }

    /** Jeton de liaison avec le site : rangé à part, jamais transmis aux écrans ni aux sauvegardes. */
    private AtomicFile fichierJeton() { return new AtomicFile(new File(getFilesDir(), "liaison")); }
    private String jeton() { try { return new String(fichierJeton().readFully(), StandardCharsets.UTF_8); } catch (Exception e) { return ""; } }
    private void garderJeton(String j) throws Exception {
        AtomicFile f = fichierJeton();
        FileOutputStream s = f.startWrite();
        try { s.write(j.getBytes(StandardCharsets.UTF_8)); f.finishWrite(s); } catch (Exception e) { f.failWrite(s); throw e; }
    }
    private void demanderAuSite(final String id, String corps) {
        int code = 0;
        String texte = "";
        HttpURLConnection c = null;
        try {
            c = (HttpURLConnection) new URL(SITE + "api.php").openConnection();
            c.setInstanceFollowRedirects(false);
            c.setConnectTimeout(15000);
            c.setReadTimeout(180000);
            c.setRequestMethod("POST");
            c.setDoOutput(true);
            c.setRequestProperty("Content-Type", "application/json; charset=utf-8");
            String j = jeton();
            if (!j.isEmpty()) c.setRequestProperty("X-Appli-Jeton", j);
            try (OutputStream o = c.getOutputStream()) { o.write(corps.getBytes(StandardCharsets.UTF_8)); }
            int recu = c.getResponseCode();
            InputStream e = recu < 400 ? c.getInputStream() : c.getErrorStream();
            ByteArrayOutputStream b = new ByteArrayOutputStream();
            if (e != null) { byte[] t = new byte[8192]; int n; while ((n = e.read(t)) > 0 && b.size() < 1000000) b.write(t, 0, n); }
            texte = new String(b.toByteArray(), StandardCharsets.UTF_8);
            if (recu == 200) {
                JSONObject r = new JSONObject(texte);
                if (r.has("jeton")) { garderJeton(r.getString("jeton")); texte = "{}"; }
            }
            code = recu;
        } catch (Exception e) { texte = ""; } finally { if (c != null) c.disconnect(); }
        final String js = "window.reponseIa(" + JSONObject.quote(id) + "," + code + "," + JSONObject.quote(texte).replace("\u2028", "\\u2028").replace("\u2029", "\\u2029") + ")";
        runOnUiThread(new Runnable() { @Override public void run() { if (!isDestroyed()) web.evaluateJavascript(js, null); } });
    }

    /** Fonctions appelées par les écrans. */
    private class Pont {
        private AtomicFile fichier(String nom) {
            if (!nom.matches("[a-z0-9-]+\\.(json|txt)")) throw new IllegalArgumentException("nom");
            File d = new File(getFilesDir(), "donnees");
            d.mkdirs();
            return new AtomicFile(new File(d, nom));
        }
        @JavascriptInterface public String lire(String nom) {
            try { return new String(fichier(nom).readFully(), StandardCharsets.UTF_8); } catch (Exception e) { return ""; }
        }
        @JavascriptInterface public boolean ecrire(String nom, String texte) {
            AtomicFile f = fichier(nom);
            FileOutputStream s = null;
            try { s = f.startWrite(); s.write(texte.getBytes(StandardCharsets.UTF_8)); f.finishWrite(s); return true; }
            catch (Exception e) { if (s != null) f.failWrite(s); return false; }
        }
        @JavascriptInterface public void supprimer(String nom) { fichier(nom).delete(); }
        @JavascriptInterface public String lister() {
            JSONArray l = new JSONArray();
            String[] n = new File(getFilesDir(), "donnees").list();
            if (n != null) for (String x : n) if (x.matches("[a-z0-9-]+\\.(json|txt)")) l.put(x);
            return l.toString();
        }
        @JavascriptInterface public boolean relie() { return !jeton().isEmpty(); }
        @JavascriptInterface public void oublier() { fichierJeton().delete(); }
        @JavascriptInterface public void appeler(final String id, final String corps) { new Thread(new Runnable() { @Override public void run() { demanderAuSite(id, corps); } }).start(); }
        @JavascriptInterface public void ouvrirSite() {
            runOnUiThread(new Runnable() { @Override public void run() {
                try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(SITE + "relier.php"))); } catch (ActivityNotFoundException e) { dire("Aucun navigateur n’est disponible."); }
            } });
        }
        /** Ouvre dans le navigateur la page d'où vient un tarif. */
        @JavascriptInterface public void ouvrir(final String url) {
            if (!url.matches("(?i)https?://.+")) return;
            runOnUiThread(new Runnable() { @Override public void run() {
                try { startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)).addCategory(Intent.CATEGORY_BROWSABLE)); } catch (ActivityNotFoundException e) { dire("Aucun navigateur n’est disponible."); }
            } });
        }
        /** Rend chaque page du PDF en image, pour l'aperçu. */
        @JavascriptInterface public String pages(String b64) {
            JSONArray l = new JSONArray();
            try {
                File f = ecrireTemporaire("apercu.pdf", Base64.decode(b64, Base64.DEFAULT));
                try (PdfRenderer r = new PdfRenderer(ParcelFileDescriptor.open(f, ParcelFileDescriptor.MODE_READ_ONLY))) {
                    for (int i = 0; i < Math.min(r.getPageCount(), 30); i++) {
                        PdfRenderer.Page p = r.openPage(i);
                        Bitmap b = Bitmap.createBitmap(1100, 1100 * p.getHeight() / p.getWidth(), Bitmap.Config.ARGB_8888);
                        b.eraseColor(Color.WHITE);
                        p.render(b, null, null, PdfRenderer.Page.RENDER_MODE_FOR_DISPLAY);
                        p.close();
                        ByteArrayOutputStream o = new ByteArrayOutputStream();
                        b.compress(Bitmap.CompressFormat.JPEG, 85, o);
                        b.recycle();
                        l.put("data:image/jpeg;base64," + Base64.encodeToString(o.toByteArray(), Base64.NO_WRAP));
                    }
                }
            } catch (Exception e) { return "[]"; }
            return l.toString();
        }
        @JavascriptInterface public void partager(String b64, final String nom, final String message, final String mail) {
            final byte[] o = Base64.decode(b64, Base64.DEFAULT);
            runOnUiThread(new Runnable() { @Override public void run() {
                try {
                    Uri u = Partage.adresse(ecrireTemporaire(nom, o));
                    Intent i = new Intent(Intent.ACTION_SEND).setType("application/pdf").putExtra(Intent.EXTRA_STREAM, u)
                        .putExtra(Intent.EXTRA_SUBJECT, nom.replaceAll("\\.pdf$", "")).putExtra(Intent.EXTRA_TEXT, message).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                    if (!mail.isEmpty()) i.putExtra(Intent.EXTRA_EMAIL, new String[] {mail});
                    i.setClipData(ClipData.newRawUri("", u));
                    startActivity(Intent.createChooser(i, "Envoyer le devis"));
                } catch (Exception e) { dire("Le devis n’a pas pu être partagé."); }
            } });
        }
        @JavascriptInterface public void enregistrer(String b64, final String nom, final String type) {
            final byte[] o = Base64.decode(b64, Base64.DEFAULT);
            runOnUiThread(new Runnable() { @Override public void run() {
                aEcrire = o;
                try { startActivityForResult(new Intent(Intent.ACTION_CREATE_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType(type).putExtra(Intent.EXTRA_TITLE, nom), ENREGISTRER); }
                catch (ActivityNotFoundException e) { aEcrire = null; dire("Aucune appli de fichiers n’est disponible."); }
            } });
        }
    }
}
