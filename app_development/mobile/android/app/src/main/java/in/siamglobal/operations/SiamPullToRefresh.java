package in.siamglobal.operations;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Context;
import android.view.inputmethod.InputMethodManager;
import android.view.ViewGroup;
import android.webkit.WebView;
import androidx.swiperefreshlayout.widget.SwipeRefreshLayout;
import com.getcapacitor.Bridge;
import com.getcapacitor.WebViewListener;

/**
 * Pull down at the top of any page to reload it: the same page (same address, so the same filters and search), with
 * fresh data. If the person has typed into a form and not saved it, they are asked first, so nothing is lost by
 * accident. On the offline page, pulling down tries the server again.
 */
final class SiamPullToRefresh {

    private SiamPullToRefresh() {}

    /** Installed at document start (MainActivity): remembers whether a POST form has unsaved typing. */
    static final String DIRTY_SHIM =
        "(function(){if(window.__siamDirtyWatch)return;window.__siamDirtyWatch=true;window.__siamDirty=false;"
            + "function post(el){var f=el&&el.form;return !!f&&(f.getAttribute('method')||'').toLowerCase()==='post';}"
            + "document.addEventListener('input',function(e){if(post(e.target))window.__siamDirty=true;},true);"
            + "document.addEventListener('change',function(e){if(post(e.target))window.__siamDirty=true;},true);"
            + "document.addEventListener('submit',function(){window.__siamDirty=false;},true);"
            // At the start of every touch, tell the app whether a pull may refresh: page at its very top and no
            // panel, dialog or side menu open (pulling inside those must never reload the page).
            + "function top(){var open=document.querySelector('.offcanvas.show,.offcanvas.showing,.inapp-filter-sheet.open,.modal.show')"
            + "||(document.body&&document.body.classList.contains('sidebar-open'));"
            + "var y=window.scrollY||document.documentElement.scrollTop||0;try{SiamPage.setAtTop(!open&&y<=0);}catch(e){}}"
            + "document.addEventListener('touchstart',top,{capture:true,passive:true});"
            + "window.addEventListener('scroll',top,{passive:true});})();";

    /** Told by the page (DIRTY_SHIM) whether it sits at its very top with nothing open over it. */
    static final class PageState {
        volatile boolean atTop = true;

        @android.webkit.JavascriptInterface
        public void setAtTop(boolean value) {
            atTop = value;
        }
    }

    static void attach(Activity activity, Bridge bridge) {
        PageState state = new PageState();
        bridge.getWebView().addJavascriptInterface(state, "SiamPage");
        WebView webView = bridge.getWebView();
        ViewGroup parent = (ViewGroup) webView.getParent();
        int index = parent.indexOfChild(webView);
        ViewGroup.LayoutParams params = webView.getLayoutParams();

        SwipeRefreshLayout swipe = new SwipeRefreshLayout(activity);
        parent.removeView(webView);
        swipe.addView(webView, new ViewGroup.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        parent.addView(swipe, index, params);

        swipe.setColorSchemeColors(0xFF0F2342, 0xFFF28C28);
        // Only when the page itself is at its very top: pulling down anywhere else just scrolls.
        swipe.setOnChildScrollUpCallback((layout, child) -> !state.atTop || webView.getScrollY() > 0);

        swipe.setOnRefreshListener(() -> webView.evaluateJavascript("!!window.__siamDirty", (dirty) -> {
            if ("true".equals(dirty)) {
                // Close the keyboard first: a stray Enter from it must never answer the question.
                webView.clearFocus();
                InputMethodManager keyboard = (InputMethodManager) activity.getSystemService(Context.INPUT_METHOD_SERVICE);
                if (keyboard != null) keyboard.hideSoftInputFromWindow(webView.getWindowToken(), 0);

                // "Keep editing" is the default (positive) answer, so anything that presses the default button keeps
                // the typing; refreshing takes a deliberate tap. A tap outside does nothing; Back keeps editing.
                AlertDialog dialog = new AlertDialog.Builder(activity)
                    .setTitle("Discard your changes?")
                    .setMessage("Refreshing reloads this page, and what you have typed but not saved will be lost.")
                    .setPositiveButton("Keep editing", (d, w) -> swipe.setRefreshing(false))
                    .setNegativeButton("Refresh", (d, w) -> reload(bridge))
                    .setOnCancelListener((d) -> swipe.setRefreshing(false))
                    .create();
                dialog.setCanceledOnTouchOutside(false);
                dialog.show();
            } else {
                reload(bridge);
            }
        }));

        // The spinner stops when the page has loaded (or failed); never spins for ever.
        bridge.addWebViewListener(new WebViewListener() {
            @Override
            public void onPageLoaded(WebView view) {
                state.atTop = view.getScrollY() <= 0;
                swipe.setRefreshing(false);
            }

            @Override
            public void onReceivedError(WebView view) {
                swipe.setRefreshing(false);
            }
        });
    }

    private static void reload(Bridge bridge) {
        WebView webView = bridge.getWebView();
        String url = webView.getUrl();
        if (url == null || url.contains("/offline.html")) {
            webView.loadUrl(bridge.getServerUrl() != null ? bridge.getServerUrl() : bridge.getAppUrl());
        } else {
            webView.reload();
        }
    }
}
