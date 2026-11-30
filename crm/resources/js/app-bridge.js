// Loaded only inside the Example Logistics phone app (the layouts include it when the request carries the app's
// User-Agent). Everything here must fail quietly: a bridge error never breaks the page.
import * as look from './app-bridge/native-look.js';

// Reshape the page into native-looking pieces. Each transform runs on its own: one failing cannot stop the others.
function nativeLook() {
    const root = document.querySelector('.app-content, .pp-content') || document.body;
    const steps = [
        () => look.liftPageActions(root, document),
        () => look.filterSheets(root, document),
        () => look.chipRows(root),
        () => look.swipeTabs(root),
        () => look.tableCards(root),
        () => look.stickyFormActions(root),
    ];
    steps.forEach((step) => {
        try {
            step();
        } catch (e) {
            // leave this piece as the server rendered it
        }
    });
}

// The splash stays up until the first page has loaded (the app hides it after 3 s anyway).
function hideSplash() {
    try {
        window.Capacitor?.Plugins?.SplashScreen?.hide();
    } catch (e) {
        // Not in the app shell, or an older shell without the plugin: nothing to hide.
    }
}

// The top bar's back arrow: go back, or home when there is nothing to go back to (first page after sign-in,
// a page opened from a notification).
function wireBackArrow() {
    document.querySelectorAll('[data-app-back]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (window.history.length > 1) {
                window.history.back();
            } else {
                window.location.assign(btn.dataset.home || '/');
            }
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => { wireBackArrow(); nativeLook(); hideSplash(); });
} else {
    wireBackArrow();
    nativeLook();
    hideSplash();
}
