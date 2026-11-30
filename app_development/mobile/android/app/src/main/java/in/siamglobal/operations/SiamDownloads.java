package in.siamglobal.operations;

import android.app.Activity;
import android.os.SystemClock;
import android.webkit.WebView;
import android.widget.Toast;
import org.json.JSONObject;

/**
 * Files (PDFs, ZIPs, Excel exports) cannot be shown by the WebView. The page itself fetches them, so the request
 * carries exactly the WebView's own signed-in session (a separate native connection would get a fresh session
 * cookie back and sign the person out), and streams the bytes in pieces to {@link SiamFilesPlugin}, which writes
 * them to the app's cache and opens them in the phone's viewer.
 *
 * Two ways in:
 *  - A tap on a link the site marks with data-download is caught before the page navigates (FILE_SHIM), so the
 *    server builds and logs the file once.
 *  - Any other link that turns out to be a file reaches the WebView's download listener; the page then fetches it
 *    (the server sees that file twice). The same URL is never re-fetched within a few seconds, so a file that keeps
 *    coming back (no bridge on the page, a failing fetch) cannot loop.
 */
final class SiamDownloads {

    private SiamDownloads() {}

    private static final long REPEAT_GUARD_MS = 8000;
    private static String lastUrl;
    private static long lastAt;

    /** Installed at document start on every page (MainActivity). Defines window.__siamFetchFile(url, share). */
    static final String FILE_SHIM =
        "(function(){if(window.__siamFetchFile)return;"
            + "var CHUNK=3*174762;" // 524286 bytes: a multiple of 3, so each piece is valid base64 on its own
            + "function plugin(){return window.Capacitor&&window.Capacitor.Plugins&&window.Capacitor.Plugins.SiamFiles;}"
            + "function b64(b){var s='';for(var i=0;i<b.length;i+=32768){s+=String.fromCharCode.apply(null,b.subarray(i,i+32768));}return btoa(s);}"
            + "function nameOf(u,d){var m=d.match(/filename\\*=UTF-8''([^;]+)/i)||d.match(/filename=\"?([^\";]+)\"?/i);"
            + "var raw=m?m[1]:(u.split('?')[0].split('/').pop()||'download');try{return decodeURIComponent(raw);}catch(e){return raw;}}"
            + "window.__siamFetchFile=async function(u,share){var P=plugin();if(!P)return false;var id=null;"
            + "try{var r=await fetch(u,{credentials:'include'});"
            + "var t=(r.headers.get('content-type')||'application/octet-stream').split(';')[0].trim();"
            + "if(!r.ok||t==='text/html'){location.href=u;return true;}"
            + "id=(await P.begin({name:nameOf(u,r.headers.get('content-disposition')||''),type:t,share:!!share})).id;"
            + "var rd=r.body.getReader(),buf=new Uint8Array(CHUNK),fill=0;"
            + "for(;;){var x=await rd.read();if(x.done)break;var v=x.value,o=0;"
            + "while(o<v.length){var k=Math.min(CHUNK-fill,v.length-o);buf.set(v.subarray(o,o+k),fill);fill+=k;o+=k;"
            + "if(fill===CHUNK){await P.append({id:id,data:b64(buf)});fill=0;}}}"
            + "if(fill)await P.append({id:id,data:b64(buf.subarray(0,fill))});"
            + "await P.finish({id:id});"
            + "}catch(e){try{await P.failed({id:id});}catch(_){}}return true;};"
            + "document.addEventListener('click',function(ev){"
            + "if(ev.defaultPrevented||ev.button!==0||ev.metaKey||ev.ctrlKey||ev.shiftKey||ev.altKey)return;"
            + "var a=ev.target&&ev.target.closest&&ev.target.closest('a[data-download]');if(!a||!a.href||!plugin())return;"
            + "if(new URL(a.href,location.href).origin!==location.origin)return;"
            + "ev.preventDefault();window.__siamFetchFile(a.href,a.hasAttribute('data-share'));},true);"
            + "})();";

    /** For a file that reached the download listener: start the page-side fetch, or say why not. */
    private static final String START_JS =
        "(function(u){if(!window.__siamFetchFile||!(window.Capacitor&&window.Capacitor.Plugins&&window.Capacitor.Plugins.SiamFiles))return 'no';"
            + "window.__siamFetchFile(u,false);return 'ok';})(%s)";

    static void attach(Activity activity, WebView webView) {
        webView.setDownloadListener((url, userAgent, contentDisposition, mimeType, contentLength) -> {
            if (!url.startsWith("http")) return;
            long now = SystemClock.elapsedRealtime();
            if (url.equals(lastUrl) && now - lastAt < REPEAT_GUARD_MS) {
                toast(activity, "This file can't be opened in the app right now. Please try again in a moment.");
                return;
            }
            lastUrl = url;
            lastAt = now;
            webView.post(() -> webView.evaluateJavascript(String.format(START_JS, JSONObject.quote(url)), (result) -> {
                if (!"\"ok\"".equals(result)) toast(activity, "This file can't be opened in the app from this page.");
            }));
        });
    }

    private static void toast(Activity activity, String text) {
        activity.runOnUiThread(() -> Toast.makeText(activity, text, Toast.LENGTH_LONG).show());
    }
}
