package fr.bcelec.devis;

import android.content.ContentProvider;
import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.MatrixCursor;
import android.net.Uri;
import android.os.ParcelFileDescriptor;
import android.provider.OpenableColumns;
import java.io.File;
import java.io.FileNotFoundException;

/** Prête un fichier du dossier de partage à l'appli choisie par l'artisan, et rien d'autre. */
public class Partage extends ContentProvider {
    static File dossier(Context c) { File d = new File(c.getCacheDir(), "partage"); d.mkdirs(); return d; }
    static Uri adresse(File f) { return new Uri.Builder().scheme("content").authority("fr.bcelec.devis.partage").appendPath(f.getName()).build(); }

    private File fichier(Uri u) throws FileNotFoundException {
        String n = u.getLastPathSegment();
        if (u.getPathSegments().size() != 1 || n == null || n.contains("/") || n.startsWith(".")) throw new FileNotFoundException();
        return new File(dossier(getContext()), n);
    }
    @Override public boolean onCreate() { return true; }
    @Override public ParcelFileDescriptor openFile(Uri u, String mode) throws FileNotFoundException {
        // Seule la photo en cours de prise peut être écrite par l'appareil photo.
        boolean photo = "photo.jpg".equals(u.getLastPathSegment());
        return ParcelFileDescriptor.open(fichier(u), photo ? ParcelFileDescriptor.parseMode(mode) : ParcelFileDescriptor.MODE_READ_ONLY);
    }
    @Override public Cursor query(Uri u, String[] col, String s, String[] a, String t) {
        if (col == null) col = new String[] {OpenableColumns.DISPLAY_NAME, OpenableColumns.SIZE};
        MatrixCursor c = new MatrixCursor(col);
        try {
            File f = fichier(u);
            Object[] v = new Object[col.length];
            for (int i = 0; i < col.length; i++) v[i] = OpenableColumns.DISPLAY_NAME.equals(col[i]) ? f.getName() : OpenableColumns.SIZE.equals(col[i]) ? (Object) f.length() : null;
            c.addRow(v);
        } catch (FileNotFoundException e) { /* curseur vide */ }
        return c;
    }
    @Override public String getType(Uri u) { String n = String.valueOf(u.getLastPathSegment()); return n.endsWith(".pdf") ? "application/pdf" : n.endsWith(".jpg") ? "image/jpeg" : "application/octet-stream"; }
    @Override public Uri insert(Uri u, ContentValues v) { return null; }
    @Override public int delete(Uri u, String s, String[] a) { return 0; }
    @Override public int update(Uri u, ContentValues v, String s, String[] a) { return 0; }
}
