# Example Logistics mobile app (Android + iOS) — design

Date: 2026-11-28 · Status: draft for approval · Approach chosen: **A — app shell around the live site (Capacitor)**

---

## 1. Intent

One app, published on Google Play and the Apple App Store, that puts the existing Operations & CRM
(`crm/`, Laravel 12) on phones for **every kind of user**:

- **Staff** — operations (Road / Sea / Air / Rail), finance, admin, field and border staff
- **Customers** — the customer portal (shipments, tracking, invoices, statement, documents, queries, quotations)
- **Transporters** — the transporter portal (trips, bills)

The app opens the live site and adds what a phone does better than a browser tab: push alerts, the camera for
PODs and documents, PDFs that open and share properly, staying signed in behind fingerprint / Face ID, and a clean
offline screen. Every screen, permission rule, operation-type scope and portal wall the site already enforces
carries over unchanged, because the app shows the same pages.

## 2. Goals, non-goals, anti-goals

**Goals**
1. One codebase (Capacitor) building an Android app and an iOS app, listed in both stores under the client's name.
2. Every user signs in with their existing account (password, plus 2FA where it is on) and lands on their own home:
   staff on the dashboard, customers and transporters on `portal.home`. The site's `/` route already sends each
   role to the right place.
3. **Push notifications** for the events users already get by email or in the bell, and tapping one opens the
   right page.
4. **Uploads from the camera or gallery** wherever the site has a file input (POD, job documents, customer uploads,
   company documents).
5. **Downloads that work**: invoice/quotation PDFs, ZIP bundles and CSV exports open in the phone's viewer or share
   sheet, not a dead link.
6. **Stay signed in on your own phone**: after the site's idle timeout, a fingerprint / Face ID unlock brings the
   user back without retyping the password.
7. Website changes reach the app at once, with no store update (only shell changes need a new release).

**Non-goals (this phase)**
- Working offline. Queued milestone updates and POD capture with no signal are **phase 2 (approach C)**.
- Rebuilt native screens, or a REST API for data. The app uses the web pages.
- WhatsApp / SMS, which is still open on the site's own list.
- Tablet-specific layouts (the responsive site already handles tablets).
- Any change to roles, permissions or what a user may see.

**Anti-goals (failure even if it "works")**
- The app lets anyone see or do something they could not on the website. No bypass of `PortalGate`, operation-type
  scoping or the permission matrix.
- Apple rejects it as "just a website" (guideline 4.2). The native features above are what clear that review.
- A lock-screen notification leaks money or customer detail. Push text is the short subject line only.
- Users get signed out every 30 minutes on their own phone and give up on the app.

## 3. What exists today (relevant facts)

| Area | Today | What the app needs from it |
|---|---|---|
| Rendering | Server-rendered Blade + Bootstrap 5. The layout is already phone-ready (bottom quick-bar, drawer, a phone-first milestone screen). Layouts: `app`, `portal`, `customer-auth`, `guest`, `print`. | Small "in-app" tweaks only (§5.3) |
| Auth | Session guard only (`config/auth.php`). `/login` and `/customer/login` both post to `Auth\LoginController@store`, with lockout, 2FA, forced password change, "remember me" | A device token for biometric resume (§5.5) |
| Idle sign-out | `IdleTimeout` middleware, setting `security.idle_timeout_minutes` (default 30). Session lifetime 120 min | Kept as is; the app resumes through the device token |
| Security headers | `SecurityHeaders`: CSP `default-src 'self'`, `connect-src 'self'`, `frame-ancestors 'self'`, `Permissions-Policy camera=()…` | Verify camera capture in the WebView (§5.4) |
| Customer bell | `PortalMailer::notifyBell()` writes a `PortalNotification` (title = email subject, url) for **every** customer event, even when the email is off | Main push hook for customers |
| Staff mail | `PortalMailer::toStaff()` and `MailCatalog` (audiences: customer, consignee, vendor, internal) | Push hook for staff |
| Staff queue | `App\Support\ActionQueue::for($user)`: counts of what needs this user, already scoped to their rights | App badge count |
| Downloads | About 26 controller actions return `download()` / `stream()` (PDFs, ZIPs, CSVs) | Native download handling (§5.4) |
| Uploads | About 18 `type="file"` inputs in the views | Camera / gallery chooser |
| API | None: `routes/web.php` only | Three small JSON endpoints for the app (§5.2) |
| Deploys | The user uploads server changes by hand from a package under `deploy-packages/<date>/` | Each Laravel change ships as a file list + package |

## 4. Approaches (decided)

| | Approach | Trade-off | Verdict |
|---|---|---|---|
| **A** | **Capacitor shell loading the live site, with native plugins** | Every screen and rule works for all three user types on day one, and site changes need no store update. Needs a signal, and has to show Apple real native value. About 4–6 weeks | **Chosen** |
| B | Native-feel app (Flutter / Ionic) on a new Sanctum REST API | Smoothest and works offline, but re-implements roles, scoping and portal isolation in an API for three audiences, and leaves two codebases to keep in step. Several months | Rejected: cost, and duplicated security rules |
| C | A now, plus native offline screens for field work later | A's speed, plus B's strength only where signal is poor | **Planned as phase 2** |
| — | PWA only | No store listing, limited iOS push | Dropped |

## 5. Design

### 5.1 The shell (in `app_development/mobile/`)

- **Capacitor** (current major version) with Android and iOS projects. `server.url` points at the live CRM (set per
  build: local, staging, production).
- With `server.url` set, Capacitor loads the live site directly, so the bundled `www/` holds only the offline /
  error page (`server.errorPath`). The JavaScript bridge (`app-bridge.js`) is served by Laravel and loaded only on
  in-app requests; it calls the native plugins through `window.Capacitor`.
- **First-run screen** served by Laravel at `/app/start` (the app's start URL), with two buttons, remembered after
  the first choice and changeable from the app menu. "Company staff" opens `/login`; "Customer or transporter" opens
  `/customer/login` (which has sign-up and the customer's forgot-password flow). A signed-in user is sent straight
  home. *(My call: both pages already post to the same controller, so this only picks the right-looking page.)*
- **"Try the demo" link** on `/app/start`, opening the staging copy, shown only while the setting
  `app.demo_link_enabled` is on. It is switched on for store review, because the store build points at
  production and reviewers must sign in to staging (§6). *(My call.)*
- **Navigation rules:** links on the CRM's own host (and the staging host) stay in the app. `mailto:`, `tel:`, `https://wa.me`, maps and
  any other host open outside, in the system browser or app. Signed public links (`tracking.public`,
  `quotations.public`) on the same host stay in the app.
- **Android back button** goes back in WebView history, and on the home page asks to exit.
- **Pull-to-refresh**, safe-area insets (notch / home bar) and a status bar in the site's theme colour, light and
  dark.
- A custom **User-Agent suffix** `SiamApp/<version> (<android|ios>)` so the server knows it is inside the app.
- App name **"Example Logistics"**, bundle ID **`in.siamglobal.operations`**, published by **Example Logistics Private
  Limited** (confirmed by the client; the ID can never change after the first upload). Icon and splash come from
  the logo in `crm/public/images`.
- **One person per phone** (confirmed: staff use their own phones). No shared-phone or switch-user mode.

### 5.2 Laravel additions (in `crm/`)

All are behind `auth` + `password.changed`, except where noted. Nothing existing changes behaviour for browser
users.

1. **`app_devices` table**: `user_id`, `platform` (android/ios), `push_token` (nullable), `device_name`,
   `app_version`, `resume_token_hash`, `last_seen_at`, `revoked_at`, timestamps.
2. **`POST /app/devices`**: registers or refreshes this phone after a full sign-in (password **and** 2FA done).
   Returns a one-time plaintext resume token (stored hashed).
3. **`POST /app/resume`** (guest, throttled, §5.5): exchanges a valid resume token for a fresh web session.
4. **`DELETE /app/devices/{id}`**: sign this phone out. Also listed on the Profile page ("Your phones", with a
   revoke button) and for admins on the Users screen.
5. **App-mode detection**: middleware sets a view flag when the User-Agent carries `SiamApp/`. The layouts add
   `class="in-app"` to `<body>` and load `app-bridge` hooks.
6. **Push sender** (§5.6): a queued job using Firebase Cloud Messaging (HTTP v1, service-account JSON kept outside
   the webroot, path in `.env`).
7. **Account deletion request** for portal users (Apple 5.1.1(v)): customers can sign up in the app, so the app
   must offer "Delete my account". It records a request staff act on, rather than hard-deleting, because invoices
   and jobs must be kept by law. The sign-in log and activity log record it.
8. A **privacy policy page** (public route) for both store listings.

### 5.3 In-app page tweaks

CSS and Blade only, keyed on `body.in-app`:
- Hide things that make no sense in the app (browser-install hints, "open in new tab", print buttons → share).
- Respect safe-area insets on the bottom quick-bar and the portal's fixed bars.
- No layout rebuild. Any screen that is poor on a phone today is a website fix, which also helps the app.

### 5.4 Files: downloads and uploads

- **Downloads:** in the app, `app-bridge.js` catches taps on links to download routes. Routes are marked with a
  `data-download` attribute added in the Blade views; the builder decides between that and a route-name list. The
  bridge fetches the file natively with the session cookie, saves it to the app's cache, and opens the system
  viewer, with Share available. The ZIP bundle and CSV exports go straight to Share.
- **Uploads:** the existing `<input type="file">` fields open the system chooser (camera, gallery, files) through
  Capacitor's WebView file chooser. Large photos are left as they are in this phase. The server's existing size and
  type rules apply.
- **Check:** `Permissions-Policy: camera=()` governs `getUserMedia`, not file-input capture. Confirm on a real
  Android and iPhone that the camera opens. If it does not, relax the header for app requests only.

### 5.5 Staying signed in: biometric resume

- After a full sign-in, the app calls `POST /app/devices` and stores the returned resume token in the phone's
  secure store (Android Keystore / iOS Keychain), locked behind biometrics.
- When the app opens, or the site's idle timeout sends it to a sign-in page, the app asks for fingerprint / Face ID,
  then calls `POST /app/resume` with the token. The server checks the hash, the device is not revoked, the user is
  active and not locked, **and the password has not changed since the device was registered** (the same rule
  `EndSessionOnPasswordChange` uses). It then logs the user in, regenerates the session and logs "app resume" in the
  sign-in log.
- Resume tokens rotate on each use and expire after **30 days unused** (my call; can become a setting).
  Deactivating a user, changing their password or revoking the device kills the token.
- Biometrics are optional. A user who declines just signs in normally each time.
- The server's idle timeout and lifetime rules are **not** loosened; the app re-enters through a checked door.

### 5.6 Push notifications

- **Registration:** the push token is sent with `/app/devices`, and again whenever FCM rotates it.
- **One service, `App\Services\Push\AppPush`**, called from every hook below with
  `(user, event key, reference, url)`. It looks up the push line for the event and queues one FCM message per
  active device.
- **Push text is a fixed line per event, kept in code** (for example "Expense waiting for your approval · JOB/24-25/0153",
  "New invoice for shipment SLP/1234"), **never the email subject**. Email subjects are admin-editable and the staff
  ones carry amounts and names. The only variable allowed is the job / shipment / document reference. *(My call,
  from the builder check.)*
- **Customers:** hook `PortalMailer::notifyBell()`. Each `PortalNotification` created is also pushed to that
  login's active devices, with tap → its `url`. This covers shipment booked, unit delivered + POD, document
  requested, quotation waiting, invoice issued, and replies. **Delay alerts** do not go through the bell:
  `SendDelayAlerts` emails directly, so it gets its own push call (and now writes a bell notice too, so the two
  match).
- **Staff:** hook **both** `PortalMailer::toStaff()` (payment advised, sign-up waiting, query raised, upload
  received, dispute raised) **and** `JobMailer::toStaff()` (expense to approve / decided, vendor bill to approve,
  compliance raised / signed off, booking request, ready to bill, quotation decided). The push is sent **before**
  the "no email address" and "automatic send off" checks, so it depends only on the user's push setting, not on the
  email switches. The daily digest (`SendDigest`) gets no push. *(My calls.)*
- **Transporters:** push for whatever mail or bell events they already receive. The builder lists these from
  `MailCatalog` (audience `vendor`) and the transporter portal. If there are none that target a transporter
  *login*, transporter push waits for "transporter milestone updates", which is still open on the site's list.
- **Preferences:** a "Push" toggle per existing preference group on the portal notifications page (the
  `PortalMailer::PREFERENCES` groups), and one on/off for staff in Profile. Push respects them like email does.
- **Badge:** staff = `ActionQueue` total; portal users = unread `PortalNotification` count.
- **Content rule:** fixed line + reference + link only. No amounts, no GSTINs, no party names.
- FCM delivers to both Android and iOS (APNs key uploaded to Firebase).

### 5.7 Offline and errors

- No connection → the bundled offline screen with "Try again", and it retries on its own when the network returns.
- Server error pages and maintenance mode show the site's own pages (they already exist).

## 6. Constraints

- **Windows machine:** Android builds run locally (Android Studio). **iOS builds need macOS.** The plan uses a
  cloud Mac build service (Codemagic, Ionic Appflow or a GitHub Actions macOS runner; the builder picks one) for
  signing and TestFlight uploads.
- **Store accounts must belong to the client's company:** Apple Developer Program, organisation account ($99/yr,
  needs a D-U-N-S number, which can take 1–2 weeks); Google Play Console ($25 once, organisation verification).
  Plus a Firebase project for push. Start these first: they are the longest lead time.
- **Staging copy (confirmed):** a second copy of the CRM on the same host (a subdomain, e.g. `staging.`, with its own
  database and `.env`, `APP_ENV=staging`) holding demo data only. The internal test builds point at it, and the
  Apple / Google reviewer logins (one staff, one customer, one transporter) live there, so live invoice numbering,
  reports and GST registers never see demo records. New Laravel changes reach staging before production. The demo
  seeder currently runs only for `local` / `testing`; the plan adds a deliberate, separate staging demo-data step.
- Production must be **HTTPS** (the app refuses plain HTTP except for local dev builds).
- The Laravel changes follow the manual-deploy routine: file list + package under `deploy-packages/<date>/`, one
  migration (`app_devices`, account-deletion requests), then `migrate --force`, `queue:restart`, `optimize:clear`.
- Laravel work keeps the existing checks green: `php artisan test`, `pint --test`, `phpstan`.

## 7. Testing

- **Laravel feature tests:** device register / revoke; resume succeeds only with a valid, unrevoked, unexpired token
  for an active user whose password has not changed; a portal user's resume still lands behind `PortalGate`; push
  jobs are queued for the right users and respect preferences; app-mode flag set only for the app User-Agent.
- **Device test matrix** (real phones, one Android and one iPhone at minimum), one pass per role: Admin, Finance, a
  Road-only operations user (confirm Sea data is still unreachable), field staff (milestone screen + POD photo), a
  customer (upload, invoice PDF, quotation respond, push), a transporter (trips, bills). Plus offline, idle timeout →
  biometric resume, password change → resume refused, revoked device.

## 8. Rollout

0. Staging copy up with demo data, and the Laravel changes deployed there first.
1. Internal test build (Android APK + TestFlight) for the company team, pointed at staging; then a production build.
2. Pilot with a few customers and one transporter.
3. Store review and public listing. Then announce the app in portal emails and on the customer sign-in page.

## 9. Left to the builder

- Exact Capacitor plugin choices (biometrics, secure storage, file opener, push).
- How download links are marked (`data-download` vs a route list).
- The cloud Mac build service and CI wiring.
- Icon and splash artwork from the existing logo.
- Store listing text and screenshots (drafted by the builder, approved by the client).

## 10. Calls I made (please check)

- First-run screen (served at `/app/start`) choosing the staff vs customer sign-in page, plus a switchable
  "Try the demo" link to staging for store reviewers.
- Push uses a fixed line per event (no email subjects), hooked into both `toStaff` methods, the bell and delay
  alerts; it ignores the email on/off switches and is not sent for the daily digest.
- Biometric resume via a device token (30 days unused) instead of loosening the idle timeout.
- Account deletion as a *request* staff complete, not an instant delete.
- Push mirrors existing email / bell events; no new kinds of alert in this phase.
