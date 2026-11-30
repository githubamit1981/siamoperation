package in.siamglobal.operations;

import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.net.Uri;
import android.util.Base64;
import android.webkit.MimeTypeMap;
import android.widget.Toast;
import androidx.core.content.FileProvider;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import java.io.File;
import java.io.FileOutputStream;
import java.util.Map;
import java.util.UUID;
import java.util.concurrent.ConcurrentHashMap;

/**
 * Receives a file the page fetched (see SiamDownloads) in base64 pieces, writes it into the app's cache, and opens it
 * in the phone's own viewer (which also offers Share and Print), or the share sheet for links marked data-share or
 * when nothing on the phone opens that type. Pieces keep memory flat however large the file is.
 *
 * begin({name, type, share}) -> {id};  append({id, data});  finish({id});  failed({id})
 */
@CapacitorPlugin(name = "SiamFiles")
public class SiamFilesPlugin extends Plugin {

    private static final class Open {
        final File file;
        final FileOutputStream out;
        final String type;
        final String name;
        final boolean share;

        Open(File file, FileOutputStream out, String type, String name, boolean share) {
            this.file = file;
            this.out = out;
            this.type = type;
            this.name = name;
            this.share = share;
        }
    }

    private final Map<String, Open> open = new ConcurrentHashMap<>();

    @PluginMethod
    public void begin(PluginCall call) {
        String name = call.getString("name", "download");
        try {
            File dir = new File(getActivity().getCacheDir(), "downloads");
            if (!dir.isDirectory() && !dir.mkdirs()) throw new IllegalStateException("no cache folder");
            File file = new File(dir, name.replaceAll("[\\\\/:*?\"<>|\\p{Cntrl}]", "_"));
            String id = UUID.randomUUID().toString();
            open.put(id, new Open(file, new FileOutputStream(file), typeOf(call.getString("type", ""), name), name,
                Boolean.TRUE.equals(call.getBoolean("share", false))));
            toast("Opening " + name + "…");
            JSObject res = new JSObject();
            res.put("id", id);
            call.resolve(res);
        } catch (Throwable t) {
            call.reject("begin failed");
        }
    }

    @PluginMethod
    public void append(PluginCall call) {
        Open o = open.get(call.getString("id", ""));
        if (o == null) {
            call.reject("unknown file");
            return;
        }
        try {
            o.out.write(Base64.decode(call.getString("data", ""), Base64.DEFAULT));
            call.resolve();
        } catch (Throwable t) {
            discard(call.getString("id", ""));
            call.reject("write failed");
        }
    }

    @PluginMethod
    public void finish(PluginCall call) {
        Open o = open.remove(call.getString("id", ""));
        if (o == null) {
            call.reject("unknown file");
            return;
        }
        try {
            o.out.close();
            Activity activity = getActivity();
            Uri uri = FileProvider.getUriForFile(activity, activity.getPackageName() + ".fileprovider", o.file);
            activity.runOnUiThread(() -> show(activity, uri, o));
            call.resolve();
        } catch (Throwable t) {
            o.file.delete();
            call.reject("finish failed");
        }
    }

    /** The page gave up (network, memory, a rejected piece): clean up and tell the person once. */
    @PluginMethod
    public void failed(PluginCall call) {
        String id = call.getString("id");
        if (id != null) discard(id);
        toast("Couldn't open the file. Check your connection and try again.");
        call.resolve();
    }

    private void discard(String id) {
        Open o = open.remove(id);
        if (o == null) return;
        try {
            o.out.close();
        } catch (Throwable ignored) {
            // already broken
        }
        o.file.delete();
    }

    /** The server's type, or one guessed from the file name when it only says "octet-stream". */
    private static String typeOf(String type, String name) {
        if (!type.isEmpty() && !type.equals("application/octet-stream")) return type;
        int dot = name.lastIndexOf('.');
        String guess = dot >= 0 ? MimeTypeMap.getSingleton().getMimeTypeFromExtension(name.substring(dot + 1).toLowerCase()) : null;
        return guess != null ? guess : "application/octet-stream";
    }

    private static void show(Activity activity, Uri uri, Open o) {
        Intent send = new Intent(Intent.ACTION_SEND).setType(o.type).putExtra(Intent.EXTRA_STREAM, uri)
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
        if (!o.share) {
            Intent view = new Intent(Intent.ACTION_VIEW).setDataAndType(uri, o.type).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
            try {
                activity.startActivity(view);
                return;
            } catch (ActivityNotFoundException none) {
                // nothing opens this type: offer the share sheet instead
            }
        }
        activity.startActivity(Intent.createChooser(send, o.name));
    }

    private void toast(String text) {
        Activity activity = getActivity();
        activity.runOnUiThread(() -> Toast.makeText(activity, text, Toast.LENGTH_SHORT).show());
    }
}
