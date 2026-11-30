package in.siamglobal.operations;

import android.graphics.Color;
import android.os.Bundle;
import android.view.View;
import android.webkit.WebView;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.core.view.WindowInsetsControllerCompat;
import androidx.webkit.WebViewCompat;
import androidx.webkit.WebViewFeature;
import com.getcapacitor.BridgeActivity;
import com.getcapacitor.BridgeWebViewClient;
import java.util.Collections;

public class MainActivity extends BridgeActivity {

    /** Replaces window.print() with the phone's print screen (SiamPrintPlugin). Runs before the page's own scripts. */
    static final String PRINT_SHIM =
        "(function(){if(window.__siamPrint)return;window.__siamPrint=true;"
            + "window.print=function(){try{window.Capacitor.Plugins.SiamPrint.print({title:document.title});}catch(e){}};})();";

    /**
     * An app screen never drags sideways: a page element wider than the phone is cut at the edge instead of letting
     * the whole page pan left and right like a website. `clip` (not `hidden`) keeps sticky top bars working.
     */
    static final String NO_SIDEWAYS_SHIM =
        "(function(){var s=document.createElement('style');"
            + "s.textContent='html,body{overflow-x:clip!important;max-width:100%;}';"
            + "(document.head||document.documentElement).appendChild(s);})();";

    @Override
    public void onCreate(Bundle savedInstanceState) {
        registerPlugin(SiamPrintPlugin.class);
        registerPlugin(SiamFilesPlugin.class);
        super.onCreate(savedInstanceState);

        WebView webView = getBridge().getWebView();
        SiamDownloads.attach(this, webView);
        keepPageClearOfSystemBars();
        SiamPullToRefresh.attach(this, getBridge());

        if (WebViewFeature.isFeatureSupported(WebViewFeature.DOCUMENT_START_SCRIPT)) {
            WebViewCompat.addDocumentStartJavaScript(webView, PRINT_SHIM, Collections.singleton("*"));
            WebViewCompat.addDocumentStartJavaScript(webView, NO_SIDEWAYS_SHIM, Collections.singleton("*"));
            WebViewCompat.addDocumentStartJavaScript(webView, SiamDownloads.FILE_SHIM, Collections.singleton("*"));
            WebViewCompat.addDocumentStartJavaScript(webView, SiamPullToRefresh.DIRTY_SHIM, Collections.singleton("*"));
        } else {
            // Older WebView: install after each page load (a page that prints on load is then not caught).
            getBridge().setWebViewClient(new BridgeWebViewClient(getBridge()) {
                @Override
                public void onPageFinished(WebView view, String url) {
                    super.onPageFinished(view, url);
                    view.evaluateJavascript(PRINT_SHIM, null);
                    view.evaluateJavascript(NO_SIDEWAYS_SHIM, null);
                    view.evaluateJavascript(SiamDownloads.FILE_SHIM, null);
                    view.evaluateJavascript(SiamPullToRefresh.DIRTY_SHIM, null);
                }
            });
        }
    }

    /**
     * Android draws apps edge to edge (forced from Android 15), so pages would scroll under the status bar and the
     * navigation buttons. Like a regular app, the page sits between them instead: the bars get a plain white
     * background with dark icons, and the page's safe-area insets become 0. The keyboard pushes the page up.
     * (Capacitor's own SystemBars handling is switched off in capacitor.config.js.)
     */
    private void keepPageClearOfSystemBars() {
        View content = findViewById(android.R.id.content);
        content.setBackgroundColor(Color.WHITE);

        WindowInsetsControllerCompat bars = WindowCompat.getInsetsController(getWindow(), getWindow().getDecorView());
        bars.setAppearanceLightStatusBars(true);
        bars.setAppearanceLightNavigationBars(true);

        int barsAndCutout = WindowInsetsCompat.Type.systemBars() | WindowInsetsCompat.Type.displayCutout();
        ViewCompat.setOnApplyWindowInsetsListener(content, (v, insets) -> {
            Insets edge = insets.getInsets(barsAndCutout);
            Insets ime = insets.getInsets(WindowInsetsCompat.Type.ime());
            v.setPadding(edge.left, edge.top, edge.right, Math.max(edge.bottom, ime.bottom));
            // Not CONSUMED: that stops Chromium recomputing its safe-area values. Hand the page zero insets instead.
            return new WindowInsetsCompat.Builder(insets)
                .setInsets(barsAndCutout, Insets.NONE)
                .setInsets(WindowInsetsCompat.Type.ime(), Insets.NONE)
                .build();
        });
        ViewCompat.requestApplyInsets(content);
    }
}
