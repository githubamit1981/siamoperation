# In-app look (Porter style) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Inside the Example Logistics app, signed-in screens get an app top bar and bottom tabs, sign-in screens lose
their website parts, and the app opens on a branded splash with a crisp icon traced from the client's logo.

**Architecture:** The Laravel layouts already know when a request comes from the app (`$inApp`, shared by
`DetectAppClient`). New Blade partials under `resources/views/partials/in-app/` render the app bars only when
`$inApp` is true; CSS under `body.in-app` hides the website chrome and adds the polish. The app shell
(`app_development/mobile/`) gets traced logo assets, the Android 12+ splash theme and a splash that the page hides.

**Tech Stack:** Laravel 12 Blade, Bootstrap 5 (offcanvas for sheets), SCSS via Vite, PHPUnit 11. Capacitor 8 (Android),
`@capacitor/splash-screen`, `potrace` + `sharp` (Node) for the logo trace.

**Spec:** [2026-11-29-app-look-design.md](2026-11-29-app-look-design.md). Read it first.

## Global Constraints

- Browser users see **no change**. Every new element renders only when `$inApp` is true; every new style sits under `body.in-app`.
- No new routes, permissions or screens. Tabs and sheets link to existing routes, with the same permission checks as the existing menus.
- Every menu item reachable today stays reachable within two taps in the app.
- Colours: navy `#0f2342` (staff) / `--pp-navy` `#0b2a4a` (portal) primary, teal accent, orange `#f28c28` active marker. Use existing CSS variables so dark theme keeps working on staff pages.
- Buttons 48px tall, cards 16px radius, safe-area padding (`env(safe-area-inset-*)`) on every fixed bar.
- Tests: `php artisan test` (from `crm/`) stays at the existing 6 known failures, no new ones; `vendor/bin/pint --test` on changed PHP files only (never repo-wide).
- Requests in tests that should be "in the app" send `User-Agent: ... SiamApp/0.1.0 (android)`.
- Never commit signing keys, `google-services.json`, `.env`. Commit with explicit paths.
- Server changes ship as a manual deploy package (`deploy-packages/<date>-app-look/` with README); never deploy over SSH.

## Review Focus

1. **A long page title** ("Vehicle Movement Status – ACME/RD/2026/00123") → one line with an ellipsis; the bar never wraps or pushes the icons off screen. Pinned in Task 2 (CSS) and checked in Task 5 screenshots.
2. **A staff user without `jobs.view` or `vehicles.view`** (e.g. Finance) → the tab bar shows only the tabs they can open, never a tab that leads to a 403. Pinned in Task 2.
3. **A page opened with no history** (first page after sign-in, or a push link) → the back arrow goes to the user's home, not out of the app. Pinned in Task 2 (bridge behaviour + `data-home` test).
4. **Forms with buttons at the bottom of the page** (job form, expense form) → the bottom tab bar never covers them; content has bottom padding equal to the tab bar plus safe area. Checked in Task 5 screenshots.
5. **Dark theme on staff pages** → the new top bar, tab bar and sidebar foot follow the theme variables (`--surface`, `--text`, `--border`). Checked in Task 5 screenshots.

---

## Part 1: the app shell (`app_development/mobile/`)

### Task 1: Traced logo, icon and splash

**Files:**
- Create: `app_development/mobile/scripts/trace-logo.js`
- Create (generated, committed): `app_development/mobile/assets/logo.svg`, `assets/mark.svg`, `assets/icon-only.png`, `assets/icon-foreground.png`, `assets/icon-background.png`, `assets/splash.png`, `assets/splash-dark.png`
- Create: `crm/public/images/siam-mark.svg` (copy of `mark.svg`, used by the in-app top bar)
- Modify: `app_development/mobile/package.json` (devDependency `potrace`; script `"assets": "node scripts/trace-logo.js && capacitor-assets generate --android"`)
- Modify: `android/app/src/main/res/values/styles.xml`; Create: `android/app/src/main/res/values-v31/styles.xml`, `android/app/src/main/res/drawable/splash_icon.xml` or PNG drawables as generated
- Modify: `app_development/mobile/capacitor.config.js` (SplashScreen plugin options)
- Delete: `app_development/mobile/assets/logo-dark.png`, `assets/logo.png` (the stretched test icon)

**Interfaces:**
- Produces: `crm/public/images/siam-mark.svg` (the "S" mark, transparent background, square viewBox) for Task 2/3's home top bar.
- Produces: SplashScreen config `launchAutoHide: true`, `launchShowDuration: 3000`, `backgroundColor: '#ffffff'`; the page hides it earlier via `Capacitor.Plugins.SplashScreen.hide()` (Task 2's bridge).

- [ ] **Step 1: Trace.** `trace-logo.js` reads `../../crm/public/images/logo.png`, upscales it 8× with `sharp` (lanczos3), splits it into colour layers (the red and the navy of the logo; pick each pixel's nearest of the two, anything near white is background), traces each layer with `potrace` (`turdSize: 4`, `optTolerance: 0.4`) and writes `assets/logo.svg` with both paths in the logo's original colours. It then crops the "S" mark (the left ~36% of the logo above the "EXAMPLE LOGISTICS PVT. LTD." line; find the column gap between the S and the "I" from the alpha mask) into `assets/mark.svg` with a square viewBox. Renders: `icon-only.png` 1024² (mark at 62% width, centred, white background), `icon-foreground.png` 1024² (mark at 50% on transparent, for the adaptive icon safe zone), `icon-background.png` 1024² white, `splash.png` / `splash-dark.png` 2732² white with the full logo at 40% width.
- [ ] **Step 2: Verify the trace by eye.** Open `assets/logo.svg` rendered to PNG at 1000px next to the original upscaled; the shapes and colours must match (no lost tagline letters; if the tagline "Optimize for all your logistics needs" traces badly, drop the tagline from `logo.svg` and keep "EXAMPLE LOGISTICS PVT. LTD."). Look at `icon-only.png`: the S is centred and sharp.
- [ ] **Step 3: Android 12+ splash.** In `values-v31/styles.xml`, `AppTheme.NoActionBarLaunch` (parent `Theme.SplashScreen`) sets `windowSplashScreenBackground` `#FFFFFF`, `windowSplashScreenAnimatedIcon` = the mark drawable (sized for the 240dp icon area with the mark inside the inner 160dp circle), `windowSplashScreenBrandingImage` = the wordmark ("EXAMPLE LOGISTICS PVT. LTD." from the trace, 200×80dp), `postSplashScreenTheme` `@style/AppTheme.NoActionBar`. Pre-31 keeps `android:background @drawable/splash` (the generated full-logo splash).
- [ ] **Step 4: Generate and build.** `npm run assets`, `npx cap sync android`, `gradlew.bat assembleDebug` with `JAVA_HOME` = Android Studio's `jbr`. Expected: BUILD SUCCESSFUL.
- [ ] **Step 5: Verify on the emulator** (cold boot with `-gpu swiftshader_indirect -no-snapshot`; do not toggle Wi-Fi): launcher icon shows the S mark; launch shows the white splash with the S mark and wordmark; the app reaches `/app/start`. Screenshot both.
- [ ] **Step 6: Commit** `feat(mobile): traced logo, app icon and branded splash` (explicit paths; not the APK).

## Part 2: the site, in the app (`crm/`)

### Task 2: Staff top bar, tab bar and "More"

**Files:**
- Create: `crm/resources/views/partials/in-app/topbar.blade.php`, `crm/resources/views/partials/in-app/tabbar-staff.blade.php`
- Modify: `crm/resources/views/layouts/app.blade.php` (include both when `$inApp`), `crm/resources/views/partials/sidebar.blade.php` (in-app foot: My profile, Change password, theme toggle, Sign out)
- Modify: `crm/resources/scss/app.scss` (`body.in-app` block), `crm/resources/js/app-bridge.js`
- Test: `crm/tests/Feature/AppLookTest.php`

**Interfaces:**
- Produces: `partials.in-app.topbar` with parameters `['home' => string url, 'isHome' => bool, 'actions' => 'staff'|'customer'|'none']`. Renders `<header class="inapp-top" data-app-topbar>`; on non-home pages a `<button data-app-back data-home="{{ $home }}">` and `<h1 class="inapp-top__title">@yield('title')</h1>`; on home pages `<img src="{{ asset('images/siam-mark.svg') }}">` + "Example Logistics". Task 3 reuses it.
- Produces: tab bar markup convention `<nav class="inapp-tabs" data-app-tabbar="staff|customer|transporter">` with `<a class="inapp-tab {{ active }}">` items; a "More" item is a `<button data-app-more>`. Task 3 uses the same classes.
- Produces in `app-bridge.js`: `[data-app-back]` click → `history.length > 1 ? history.back() : location.assign(dataset.home)`; on `DOMContentLoaded`, `window.Capacitor?.Plugins?.SplashScreen?.hide()` inside try/catch.

- [ ] **Step 1: Write the failing tests** in `AppLookTest` (seeded DB, `withoutVite()`, helper `app()` = `withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) SiamApp/0.1.0 (android)')`):
  - `test_browser_staff_page_has_no_app_bars`: admin GET `route('jobs.index')` without the header → `assertDontSee('data-app-topbar', false)`, `assertDontSee('data-app-tabbar', false)`.
  - `test_app_staff_inner_page_has_back_title_and_tabs`: admin GET `jobs.index` in the app → sees `data-app-topbar`, `data-app-back`, `data-home="'.route('dashboard').'"`, `data-app-tabbar="staff"`, `data-app-more`, and the route URLs of dashboard, jobs.index, vehicles.board.
  - `test_app_staff_home_has_logo_not_back`: admin GET `dashboard` in the app → sees `images/siam-mark.svg`, does not see `data-app-back`.
  - `test_app_tabs_respect_permissions`: a user whose role lacks `jobs.view`, `vehicles.view` and `milestones.view` (create a role with only `dashboard.view`) GETs `dashboard` in the app → the tab bar does not contain `route('jobs.index')` or `route('vehicles.board')` (assert on the `data-app-tabbar` nav's HTML: extract with a regex between `data-app-tabbar` and `</nav>`).
  - `test_app_sidebar_has_account_links`: admin in the app GET `dashboard` → sees `route('profile.edit')`, `route('password.change')`, `route('logout')` inside the sidebar (`app-sidebar` … `</aside>`).
- [ ] **Step 2: Run** `php artisan test tests/Feature/AppLookTest.php` → FAIL (no `data-app-topbar`).
- [ ] **Step 3: Implement** the two partials and the layout includes. Staff tabs: Home (`dashboard`, `dashboard.view`), Jobs (`jobs.index`, `jobs.view`), Update (`vehicles.board` with `view=cards&sort=stale`, `milestones.view`), Vehicles (`vehicles.board`, `vehicles.view`), More (button, toggles the existing sidebar: give it `data-sidebar-toggle`). Active states as in `partials/mobile-quickbar.blade.php`. Top bar actions for staff: search link (`route('search')`) and the bell dropdown moved from `partials/topbar.blade.php` (extract the bell into `partials/in-app/bell.blade.php` only if it can be shared without changing the browser markup; otherwise duplicate it in the in-app top bar).
- [ ] **Step 4: Styles** under `body.in-app`: hide `.app-topbar` and `.mobile-quickbar`; `.inapp-top` sticky, 56px + `env(safe-area-inset-top)`, white (`var(--surface)`), bottom border, title 1.05rem/700 single line with `text-overflow: ellipsis`; `.inapp-tabs` fixed bottom, 64px + `env(safe-area-inset-bottom)`, 5 equal items, icon above a 0.7rem label, active = navy text + orange 3px top marker; `.app-content` bottom padding = tab bar height + safe area + 16px. Polish: `.card` radius 16px, soft shadow; `.btn` min-height 48px on phones; page `h1` 1.35rem.
- [ ] **Step 5: Bridge** additions as in Interfaces.
- [ ] **Step 6: Run** `php artisan test tests/Feature/AppLookTest.php` → PASS; `npm run build` (from `crm/`) → OK.
- [ ] **Step 7: Commit** `feat(app-look): staff top bar, tab bar and More menu in the app`.

### Task 3: Customer and transporter top bar, tabs and "More" sheet

**Files:**
- Create: `crm/resources/views/partials/in-app/tabbar-portal.blade.php`
- Modify: `crm/resources/views/layouts/portal.blade.php` (include `partials.in-app.topbar` and the portal tab bar when `$inApp`), `crm/resources/scss/app.scss` or the portal layout's inline `<style>` (follow where `.pp-*` styles live: the layout), `crm/tests/Feature/AppLookTest.php`

**Interfaces:**
- Consumes: `partials.in-app.topbar` (Task 2) with `home = route('portal.home')`, `isHome = request()->routeIs('portal.home')`, `actions = $isCustomer ? 'customer' : 'none'` (customer: the notifications bell with the unread count, same as the portal header).
- Consumes: the `.inapp-tabs` / `.inapp-tab` / `data-app-more` conventions (Task 2).

- [ ] **Step 1: Write the failing tests** (customer user as in `AppStartTest::test_signed_in_customer_is_redirected_home`; transporter user with `Role::TRANSPORTER` and a `vendor_id`):
  - `test_browser_portal_has_no_app_bars`: customer GET `portal.home` without the app header → no `data-app-topbar`, no `data-app-tabbar`.
  - `test_app_customer_reaches_every_menu_item`: customer in the app GET `portal.jobs` → sees `data-app-tabbar="customer"`, `data-app-back`, and every one of: `portal.home`, `portal.jobs`, `portal.requests`, `portal.invoices`, `portal.track`, `portal.quotations`, `portal.queries`, `portal.statement`, `portal.reports`, `portal.notifications`, `profile.edit`, `logout` (route URLs).
  - `test_app_transporter_tabs`: transporter in the app GET `portal.home` → sees `data-app-tabbar="transporter"`, `portal.trips`, `portal.bills`, `profile.edit`, `logout`; does not see `portal.invoices`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.** Customer tabs: Home (`portal.home`), Shipments (`portal.jobs`, active also on `portal.job`), Book (`portal.requests`, a raised round orange "+" button in the middle), Invoices (`portal.invoices`), More (`data-app-more`, opens a Bootstrap `offcanvas-bottom` sheet `#inappMore` listing Track, Quotations, Queries, Statement, Reports, Notifications, My profile, and a Sign out form). Transporter tabs: Home, My trips (`portal.trips`), Bills (`portal.bills`), Account (opens the same sheet with My profile and Sign out). Styles under `body.in-app`: hide `.pp-head`, `.pp-nav`, `.pp-foot`; the sheet has a 16px top radius, a grab handle, 52px rows with icons.
- [ ] **Step 4: Run** → PASS; `npm run build` OK.
- [ ] **Step 5: Commit** `feat(app-look): customer and transporter tabs and More sheet in the app`.

### Task 4: Sign-in screens in the app

**Files:**
- Modify: `crm/resources/views/layouts/customer-auth.blade.php`, `crm/resources/views/layouts/guest.blade.php` (in-app styles; an in-app "Change sign-in type" link)
- Modify: `crm/resources/views/app/start.blade.php` (button fix; drop "Change saved choice")
- Test: `crm/tests/Feature/AppLookTest.php`, `crm/tests/Feature/AppStartTest.php` (keep its assertions passing)

- [ ] **Step 1: Write the failing tests:**
  - `test_app_sign_in_pages_offer_switching_type`: in the app GET `login` and GET `customer.login` → each sees `route('app.start', ['change' => 1])` (escaped as rendered) and the text `Change sign-in type`; in a browser neither sees `Change sign-in type`.
  - `test_start_page_has_no_change_saved_choice`: GET `app.start` → `assertDontSee('Change saved choice')`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.** `/app/start`: the staff button uses a class whose text is white on navy in every state (the current `.cp .btn-primary` gradient plus the global `.btn-primary` colour rules make the text navy-teal); remove "Change saved choice". In both auth layouts, under `body.in-app`: hide `.cp-scene`, `.cp-modes`, `.cp-foot`, `.cp-trust`, `.cp-top__right` (the "Create account" header link; the form's "Create a customer account" button stays), and in `guest` the `.auth-brandside` panel; the card becomes the full screen (no shadow/border, white background), logo centred at the top (`images/siam-mark.svg` + "Example Logistics" on the staff page; the existing logo image on the customer page is fine), inputs 52px, buttons 48px full width, "Keep me signed in" on one line (shorten to "Keep me signed in" in the app only if it wraps at 360px). Add the in-app "Change sign-in type" link at the foot of both sign-in forms.
- [ ] **Step 4: Run** `php artisan test tests/Feature/AppLookTest.php tests/Feature/AppStartTest.php` → PASS.
- [ ] **Step 5: Commit** `feat(app-look): app-style sign-in screens`.

### Task 5: Check every screen, package and APK

**Files:**
- Create: `deploy-packages/<date>-app-look/` (files + README), `deploy-packages/<date>-app-look/siam-logistics-0.1.1-test.apk`
- Modify: `app_development/mobile/package.json` version `0.1.1`

- [ ] **Step 1:** Full suite `php artisan test` → only the 6 known failures. `vendor/bin/pint --test` on changed PHP files.
- [ ] **Step 2: Screenshots** at 390×844 with the app User-Agent (local site, temporary preview logins), for: start, staff sign-in, customer sign-in, staff dashboard, staff jobs list, staff "More" open, a staff form page scrolled to the bottom (Review Focus 4), staff dashboard in dark theme (Review Focus 5), a long-title page (Review Focus 1), customer home, customer shipments, customer "More" open, transporter home. Same pages in a browser User-Agent unchanged versus before (compare against screenshots taken before Task 2).
- [ ] **Step 3: Fix** anything the screenshots show, re-run the affected tests, commit `fix(app-look): ...`.
- [ ] **Step 4: Package**: `npm run build` (from `crm/`), the changed and new files plus `public/build`, README (files, `php artisan optimize:clear`, rollback). Diff each changed file against the server copy first (read-only SSH md5) so only this work rides along.
- [ ] **Step 5: APK**: bump to `0.1.1`, `npx cap sync android`, `assembleDebug`, copy to the package folder.
- [ ] **Step 6:** Delete the temporary preview logins from the local database. Commit `build(app-look): version 0.1.1`.

---

## Added during execution

### Task 6: PDF / file downloads and Print inside the app (client report, 29 Nov 20:10)

The client found that PDF links and Print buttons did nothing in the app. Done natively in the shell, so it needs no
server upload:

- `SiamDownloads` sets the WebView's download listener. On a file response, the **page** re-fetches the URL
  (`fetch(..., {credentials:'include'})`, so it carries the WebView's own session) and passes the bytes to
  `SiamFilesPlugin.save({name, type, data})`, which writes `cache/downloads/<name>` and opens it with `ACTION_VIEW`
  through the FileProvider (share sheet if nothing opens that type). An HTML or error reply navigates the page to
  the URL so the site shows its own screen.
- `SiamPrintPlugin.print({title})` opens Android's print screen for the current page (A4 by default).
  `window.print` is replaced by a document-start script (androidx.webkit), so pages that print on load are covered.
- Verified on the emulator against local XAMPP: invoice PDF opened in the PDF viewer with the server's file name,
  the session survived, Print opened the print screen.
- App version 0.1.1.
