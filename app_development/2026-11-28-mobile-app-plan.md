# Example Logistics Mobile App (Android + iOS) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Publish a "Example Logistics" app for Android and iOS that opens the live CRM for staff, customers and
transporters, and adds push alerts, camera uploads, native downloads, biometric resume and an offline screen.

**Architecture:** A Capacitor shell (`app_development/mobile/`) loads the Laravel site (`crm/`) as a remote URL. The
Laravel app gains a small `/app/*` surface: start page, device registration, biometric resume, push sending and
in-app page tweaks. A JavaScript bridge served by Laravel (`resources/js/app-bridge.js`) runs only inside the app and
calls the native plugins through `window.Capacitor`. Every screen and permission rule stays server-side and
unchanged.

**Tech Stack:** Laravel 12 / PHP 8.2 / PHPUnit 11 (existing). Capacitor (current major version) with Android Studio
(local) and a cloud Mac for iOS. Firebase Cloud Messaging HTTP v1 via `google/auth`. Vitest for the bridge's pure
helpers.

**Spec:** [2026-11-28-mobile-app-design.md](2026-11-28-mobile-app-design.md). Read it before any task. Section
numbers below (§5.5 etc.) refer to it.

## Global Constraints

- App name **Example Logistics**, bundle / application ID **`in.siamglobal.operations`**, publisher **Example Logistics Private Limited**. The ID can never change after the first upload.
- User-Agent suffix exactly `SiamApp/<version> (android)` or `SiamApp/<version> (ios)`. The server matches `/\bSiamApp\/[\d.]+ \((android|ios)\)/`.
- Push text = a fixed line per event key + optional job / shipment / document reference. **Never** the email subject, an amount, a GSTIN or a party name.
- Resume tokens: 64 random chars, stored as SHA-256, rotated on every use, dead after **30 days unused**, on device revoke, on password change, or when `User::canSignIn()` is false.
- Browser users see no change in behaviour. Roles, permissions, `PortalGate`, operation scoping, `IdleTimeout` (setting `security.idle_timeout_minutes`) and session lifetime are untouched.
- One person per phone. No switch-user mode.
- Production is HTTPS only. Plain HTTP is allowed only in local dev builds.
- Laravel checks stay green after every task: `php artisan test`, `vendor/bin/pint --test`, `vendor/bin/phpstan analyse` (run from `crm/`).
- Server deploys are manual. Each finished Laravel milestone ends with a file list + package under `deploy-packages/<date>/` with a README (new vs changed files, migrations, `migrate --force`, `queue:restart`, `optimize:clear`). **Never deploy over SSH.** Staging gets every change before production.
- Never commit signing keys, `google-services.json`, `GoogleService-Info.plist`, the FCM service-account JSON or `.env` files.
- Work on a new branch `mobile-app` off `main`.

## Review Focus

1. **A portal user resumes and then opens a staff URL** → still refused exactly as in a browser (`PortalGate`). Pinned in Task 2.
2. **The password is changed on the web while the phone is away** → the next resume is refused and the user sees the normal sign-in page, not a loop. Pinned in Task 2.
3. **A staff email template is edited to include `{amount}`** → the push text is unchanged, because it never reads the template. Pinned in Task 5.
4. **FCM says a token is dead (`UNREGISTERED` / 404)** → that device's `push_token` is cleared, and the job neither retries forever nor fails the email that triggered it. Pinned in Task 5.
5. **A push or bridge error never breaks the web action that caused it** (approving an expense, issuing an invoice). Pinned in Task 6.

---

## Part A — Laravel (`crm/`)

### Task 1: Devices table, registration and app-mode detection

**Files:**
- Create: `crm/database/migrations/2026_11_28_000100_create_app_devices_table.php`
- Create: `crm/app/Models/AppDevice.php`
- Create: `crm/app/Http/Middleware/DetectAppClient.php`
- Create: `crm/app/Http/Controllers/App/AppDeviceController.php`
- Create: `crm/app/Support/PasswordFingerprint.php`
- Modify: `crm/app/Http/Middleware/EndSessionOnPasswordChange.php` (use `PasswordFingerprint::of()` instead of its private `fingerprint()`)
- Modify: `crm/bootstrap/app.php` (append `DetectAppClient` to `web`, before `PortalGate`)
- Modify: `crm/app/Http/Middleware/PortalGate.php:18` (add `'app.*'` to `SHARED`)
- Modify: `crm/routes/web.php` (an `app` group inside the `auth` + `password.changed` group)
- Modify: `crm/resources/views/layouts/{app,portal,customer-auth,guest}.blade.php` (`<body class="… @if($inApp) in-app @endif">`, plus `@if($inApp) @vite('resources/js/app-bridge.js') @endif`)
- Modify: `crm/app/Http/Controllers/Auth/LoginController.php` and the 2FA success path in `TwoFactorController` (after a **complete** sign-in from an app UA, `session()->flash('app_register', true)`)
- Test: `crm/tests/Feature/AppDeviceTest.php`

**Interfaces:**
- Produces: table `app_devices` (`id`, `user_id` FK cascade, `platform` enum android|ios, `push_token` nullable string(255), `device_name` string(120), `app_version` string(20), `resume_token_hash` char(64) nullable, `password_fingerprint` char(64), `last_seen_at` timestamp, `revoked_at` nullable timestamp, timestamps; index `user_id`).
- Produces: `AppDevice` with `user()`, `scopeActive($q)` (not revoked, `last_seen_at` ≥ now − 30 days), `issueResumeToken(): string` (sets the hash, returns the plaintext), `matchesToken(string $plain): bool` (`hash_equals`), `const TOKEN_DAYS = 30`.
- Produces: `PasswordFingerprint::of(User $user): string` (the HMAC currently private in `EndSessionOnPasswordChange`).
- Produces: `DetectAppClient` sets `$request->attributes->set('app_platform', 'android'|'ios'|null)` and `View::share('inApp', bool)`. Static helper `DetectAppClient::platform(Request $r): ?string`.
- Produces: `POST /app/devices` → route `app.devices.store`. Input `platform`, `device_name`, `app_version`, `push_token?`, `device_id?` (refresh an existing own device). Returns JSON `{device_id:int, resume_token:string}`. 403 unless the request carries the app UA.
- Produces: layouts print `<meta name="siam-app-register" content="1">` when `session('app_register')`.

- [ ] **Step 1: Write the failing tests** in `AppDeviceTest`, following `AccountSessionTest` setup (seed, create a customer login):
  - `test_signed_in_app_user_registers_a_device`: with UA `SiamApp/1.0.0 (android)`, POST `/app/devices` → 200, JSON has `device_id` and a 64-char `resume_token`. The DB row has `resume_token_hash = hash('sha256', token)` and `password_fingerprint = PasswordFingerprint::of($user)`.
  - `test_browser_cannot_register_a_device` → 403 without the app UA.
  - `test_guest_cannot_register` → redirect to login.
  - `test_portal_user_can_reach_app_routes` (PortalGate lets `app.*` through) → 200.
  - `test_refresh_keeps_one_row_per_device`: a second POST with `device_id` updates the row, returns a new token, row count unchanged. Another user's `device_id` → 404.
  - `test_in_app_body_class`: GET `/dashboard` as admin with the app UA → sees `in-app`; without it → doesn't.
  - `test_register_flag_after_full_sign_in`: a POST `/login` with the app UA and valid credentials → the next page contains `siam-app-register`. With 2FA enabled the flag appears only after the 2FA step.
- [ ] **Step 2: Run** `php artisan test --filter=AppDeviceTest` → expected FAIL (route / table missing).
- [ ] **Step 3: Implement** the migration, model, `PasswordFingerprint`, middleware, controller `store(Request): JsonResponse`, routes, layout changes and the login flash. Create an empty `resources/js/app-bridge.js` and add it to the `input` list in `vite.config.js`. Throttle the route at `throttle:10,1`.
- [ ] **Step 4: Run** `php artisan test --filter=AppDeviceTest` → PASS. Then the full `php artisan test` → PASS (`EndSessionOnPasswordChange` behaviour unchanged).
- [ ] **Step 5: Commit** `feat(app): device registration and in-app detection`

### Task 2: Biometric resume endpoint

**Files:**
- Create: `crm/app/Http/Controllers/App/AppResumeController.php`
- Modify: `crm/routes/web.php` (`POST /app/resume` in the `guest` group, `throttle:10,1`, name `app.resume`)
- Test: `crm/tests/Feature/AppResumeTest.php`

**Interfaces:**
- Consumes: `AppDevice::active()`, `matchesToken()`, `issueResumeToken()`, `PasswordFingerprint::of()` (Task 1).
- Produces: `POST /app/resume` with JSON `{device_id, resume_token}` and the normal CSRF header (the bridge posts from the sign-in page, which has the `csrf-token` meta). Success → 200 `{resume_token:<new>, redirect:<url of route 'home'>}`, session regenerated, user logged in, `last_seen_at` = now, a `LoginLog` row with `failure_reason` null and `user_agent` from the request. Any failure → 401 `{error:'resume_refused'}`, no detail about which check failed, and a `LoginLog` row (`successful=false`, `failure_reason='app resume refused'`).

- [ ] **Step 1: Write the failing tests:**
  - `test_valid_token_signs_in_and_rotates` → 200, `assertAuthenticatedAs($user)`, the old token is now refused.
  - `test_wrong_token_refused` → 401, guest.
  - `test_revoked_device_refused`, `test_token_unused_31_days_refused` (travel `last_seen_at` −31 days), `test_inactive_user_refused` (`is_active=false`), `test_inactive_customer_company_refused` (`canSignIn()` false).
  - `test_password_changed_since_registration_refused`: change the password after registering → 401. Then a normal `/customer/login` with the new password → works (no loop).
  - `test_portal_user_resumed_still_walled_off`: resume as a customer, then GET `/dashboard` → the same status / redirect a browser-signed-in customer gets (copy the assertion from `CustomerPortalTest`).
  - `test_locked_account_refused` (`locked_until` in the future).
  - `test_must_change_password_still_forced`: resume a user with `must_change_password=true` → GET `home` is redirected to the change-password page by `password.changed`.
- [ ] **Step 2: Run** `php artisan test --filter=AppResumeTest` → FAIL.
- [ ] **Step 3: Implement** `AppResumeController::__invoke(Request): JsonResponse`. It checks, in this order: device active → token matches → `PasswordFingerprint::of(user) === device.password_fingerprint` → `canSignIn()` → not locked. Then `Auth::login($user)`, `session()->regenerate()`, rotate, log. 2FA is not asked again: the device could only be registered after 2FA.
- [ ] **Step 4: Run** the filter, then the full suite → PASS.
- [ ] **Step 5: Commit** `feat(app): biometric resume with rotating device token`

### Task 3: "Your phones" on Profile, admin revoke, start page

**Files:**
- Modify: `crm/app/Http/Controllers/App/AppDeviceController.php` (add `destroy`)
- Create: `crm/app/Http/Controllers/App/AppStartController.php`, `crm/resources/views/app/start.blade.php`
- Modify: `crm/resources/views/profile/edit.blade.php` ("Your phones" card: name, platform, app version, last seen, Sign out button)
- Modify: the Users edit view and `UserController` (list the user's devices; revoke)
- Modify: `crm/routes/web.php`
- Test: `crm/tests/Feature/AppDeviceTest.php` (extend), `crm/tests/Feature/AppStartTest.php`

**Interfaces:**
- Produces: `DELETE /app/devices/{device}` → `app.devices.destroy` (own device only, else 404). Sets `revoked_at`, nulls `push_token` and `resume_token_hash`.
- Produces: `DELETE /users/{user}/devices/{device}` → `users.devices.destroy`, middleware `can:users.edit`.
- Produces: `GET /app/start` → `app.start`, public. A signed-in user → redirect `home`. Otherwise two buttons: "Company staff" → `route('login')`, "Customer or transporter" → `route('customer.login')`. The page JS stores the choice in `localStorage['siam.start']` and auto-forwards next time; a "Change" link clears it. It also shows a "Try the demo" link to `config('app.staging_url')` only when `Setting::get('app.demo_link_enabled', false)`.
- Produces: `config/app.php` key `staging_url` ← env `APP_STAGING_URL`.

- [ ] **Step 1: Write the failing tests:** own revoke → `revoked_at` set and the next resume is 401; revoking another user's device → 404; admin revokes via the Users screen → OK; a user without `users.edit` → 403. `AppStartTest`: guest sees both buttons; the demo link is hidden by default and shown when the setting is on; a signed-in customer → redirect to `portal.home`.
- [ ] **Step 2: Run** the filters → FAIL.
- [ ] **Step 3: Implement** the routes, controllers and views (Bootstrap 5, existing card styles).
- [ ] **Step 4: Run** the filters, then the full suite → PASS.
- [ ] **Step 5: Commit** `feat(app): phone list, revoke, app start page`

### Task 4: Downloads marked for the app, and in-app CSS

**Files:**
- Modify: every Blade link or button that hits a route whose action returns `download()` / `stream()` (about 26; find them with `grep -rn "->download(\|->stream(" app/Http/Controllers`, then grep the views for those route names). Add `data-download` to each, plus `data-share` on ZIP and CSV links.
- Modify: `crm/resources/scss/app.scss` (a `body.in-app` block: safe-area padding on the fixed bottom quick-bar and the portal bars via `env(safe-area-inset-*)`; hide `.no-app` elements)
- Test: `crm/tests/Feature/AppDownloadMarkupTest.php`

**Interfaces:**
- Produces: the markup contract the bridge relies on. `a[data-download]` → fetch the file and open it in the native viewer. `a[data-download][data-share]` → fetch it and open the share sheet. `.no-app` → hidden in the app.

- [ ] **Step 1: Write the failing tests:** as finance, the invoice show page has `data-download` on its PDF link; the quotation show page likewise; the portal invoice list has `data-download` on each PDF; the portal shipment "download all" ZIP has `data-share`.
- [ ] **Step 2: Run** → FAIL. **Step 3: Implement** (attributes are harmless in browsers). **Step 4: Run** the full suite → PASS.
- [ ] **Step 5: Commit** `feat(app): mark download links for the app bridge`

### Task 5: Push sending (FCM)

**Files:**
- Run: `composer require google/auth`
- Create: `crm/config/push.php` (`enabled` ← `PUSH_ENABLED` default false, `project_id` ← `FCM_PROJECT_ID`, `credentials` ← `FCM_CREDENTIALS` an absolute path outside the webroot)
- Create: `crm/app/Services/Push/PushLines.php`, `crm/app/Services/Push/AppPush.php`, `crm/app/Services/Push/FcmClient.php`, `crm/app/Jobs/SendPushMessage.php`
- Create: migration `2026_11_28_000200_add_push_off_to_users.php` (`users.push_off` json nullable; add to `User` fillable and casts as array)
- Modify: `crm/.env.example` (the three keys, empty)
- Test: `crm/tests/Unit/PushLinesTest.php`, `crm/tests/Feature/AppPushTest.php`

**Interfaces:**
- Produces: `PushLines::for(string $key, ?string $reference = null): string`. It returns the fixed line plus ` · {reference}` when given. Lines (exact copy):

  | Key | Line |
  |---|---|
  | portal.shipment_booked | Shipment booked |
  | portal.unit_delivered | Delivered, proof of delivery ready |
  | portal.delay_alert | A shipment is running late |
  | portal.document_requested | A document is needed from you |
  | portal.quotation_waiting | A quotation is waiting for your answer |
  | portal.invoice_issued | New invoice |
  | portal.query_answered | Reply to your query |
  | portal.upload_reviewed | Your document was reviewed |
  | portal.dispute_resolved | Your invoice dispute was answered |
  | portal.payment_reviewed | Your payment was reviewed |
  | portal.payment_advised | Customer payment to check |
  | portal.signup_waiting | New customer sign-up to review |
  | portal.query_raised | New customer query |
  | portal.upload_received | Customer document to review |
  | portal.dispute_raised | Invoice disputed by a customer |
  | expense.submitted | Expense waiting for your approval |
  | expense.decided | Your expense was decided |
  | vendor_bill.submitted | Vendor bill waiting for your approval |
  | compliance.hold | Compliance hold on a job |
  | compliance.signed_off | Compliance signed off |
  | booking.requested | New booking request |
  | job.ready_to_bill | Job ready to bill |
  | quotation.decided | Quotation decided |
  | *(any other key)* | New update in Example Logistics |

- Produces: `PushLines::group(string $key): ?string`. For customer keys it returns the `PortalMailer::PREFERENCES` group via `PortalMailer::preferenceFor()`; otherwise `null`.
- Produces: `AppPush::send(User $user, string $key, ?string $reference, ?string $url): void`. It never throws (log + swallow). It skips when `config('push.enabled')` is false, when `'all'` is in `push_off`, or when the key's group is in `push_off`. It dispatches one `SendPushMessage` per `AppDevice::active()` with a non-null `push_token`. `badge` = staff: `collect(ActionQueue::for($user))->sum('count')`; portal: unread `PortalNotification` count for the user.
- Produces: `SendPushMessage(int $deviceId, string $title, ?string $url, int $badge)` (queued, `tries=3`, backoff 60s). On an FCM `404` / `UNREGISTERED` it sets the device's `push_token = null` and does not retry.
- Produces: `FcmClient::send(string $token, string $title, ?string $url, int $badge): FcmResult` (POST `https://fcm.googleapis.com/v1/projects/{project_id}/messages:send`). Title = "Example Logistics", body = the line, `data.url` = the URL, APNs badge + Android notification count.

- [ ] **Step 1: Write the failing tests:**
  - `PushLinesTest`: `for('expense.submitted','JOB/24-25/0153')` === `'Expense waiting for your approval · JOB/24-25/0153'`; an unknown key → `'New update in Example Logistics'`. **Review Focus 3:** change the `expense.submitted` `NotificationTemplate` subject to include `{amount}` → the line is unchanged.
  - `AppPushTest` (with `Queue::fake()`, `config(['push.enabled'=>true])`): one job per active device with a token; none for revoked or token-less devices; none when `push_off` has `'all'`; a customer with `push_off=['invoices']` gets no `portal.invoice_issued` but does get `portal.query_answered`; disabled config → none.
  - `test_dead_token_is_cleared` (**Review Focus 4**): `Http::fake` FCM 404 `UNREGISTERED` → run the job → `push_token` null, the job is not released.
- [ ] **Step 2: Run** → FAIL. **Step 3: Implement.** **Step 4: Run** the filters + full suite → PASS.
- [ ] **Step 5: Commit** `feat(push): FCM sender with fixed per-event lines`

### Task 6: Push hooks and push preferences

**Files:**
- Modify: `crm/app/Services/Mail/PortalMailer.php` (`notifyBell()`: after each `PortalNotification::create`, call `AppPush::send($user, $key, $reference, $notification->url)`. `toStaff()`: push to each `$staff` user **before** the `automatic()` early return.)
- Modify: `crm/app/Services/Mail/JobMailer.php:118` (`toStaff()`: push to each user before sending mail, reference = the related model's `job_no` / number when present)
- Modify: `crm/app/Console/Commands/SendDelayAlerts.php` (for each login not opted out: write a `PortalNotification` with key `portal.delay_alert`, title "A shipment is running late", url `route('portal.reports.status')`, and push)
- Modify: `crm/resources/views/profile/edit.blade.php` and `crm/routes/web.php` (a "Phone alerts" section. Customers get one checkbox per `PortalMailer::PREFERENCES` group, stored in `push_off`. Staff and transporters get one "Send alerts to my phone" switch, stored as `push_off=['all']` when off. Route `POST /profile/push-preferences` → `profile.push-preferences`.)
- Test: `crm/tests/Feature/AppPushHooksTest.php`

**Interfaces:**
- Consumes: `AppPush::send()` (Task 5).
- Reference rule: pass the job number (`job_no`), invoice number or quotation number of the `$related` model; `null` when there is none. Never a name or amount.
- Transporters (spec §5.6): `MailCatalog` `vendor` mails go to the vendor's email address, not to a transporter *login*, so this phase adds no transporter hook. Note it in `TEST_MATRIX.md`; transporter push arrives with "transporter milestone updates" later.

- [ ] **Step 1: Write the failing tests** (`Queue::fake`, push enabled, the users have an active device):
  - A customer portal event through `PortalMailer` (use the same trigger `CustomerPortalPhaseTwoTest` uses for an invoice issued) → `SendPushMessage` pushed with the line "New invoice · <invoice no>".
  - A staff event via `JobMailer` (submit an expense as in the existing expense tests) → finance approvers with devices get "Expense waiting for your approval · <job_no>".
  - **Push still sent when the email template's automatic send is off** (`PortalMailer::toStaff` path).
  - `siam:send-delay-alerts` (use the command's real signature) → a bell row + a push for each login of a customer with late units. A login with `portal_mail_off=['delays']` gets **no email but still the bell row and the push**. A login with `push_off=['delays']` gets the email and the bell but **no push**. The bell and the push must not depend on the email template's automatic switch (the same rule as `notifyBell`). *(Push follows `push_off`, the email follows `portal_mail_off`, the bell always.)*
  - **Review Focus 5:** bind an `AppPush` double that throws → issuing the invoice still succeeds and the email is still sent.
  - Saving push preferences round-trips into `push_off`.
- [ ] **Step 2: Run** → FAIL. **Step 3: Implement.** **Step 4: Run** the full suite, `pint --test`, `phpstan` → PASS.
- [ ] **Step 5: Commit** `feat(push): hook push into bell, staff mails and delay alerts`

### Task 7: Account deletion request and privacy page

**Files:**
- Create: migration `2026_11_28_000300_create_account_deletion_requests_table.php` (`user_id`, `reason` text nullable, `status` enum pending|done|rejected default pending, `handled_by` nullable FK users, `handled_at` nullable, timestamps)
- Create: `crm/app/Models/AccountDeletionRequest.php`, `crm/app/Http/Controllers/AccountDeletionController.php`, `crm/resources/views/privacy.blade.php`
- Modify: `crm/resources/views/profile/edit.blade.php` (a "Delete my account" card, portal users only), the Users index (a pending-requests strip for `users.edit`), `crm/routes/web.php`
- Test: `crm/tests/Feature/AccountDeletionTest.php`

**Interfaces:**
- Produces: `POST /profile/delete-request` → `profile.delete-request` (under `profile.*`, so PortalGate allows it). Portal users only (403 for staff). One pending request per user.
- Produces: `POST /users/deletion-requests/{request}/complete` → `users.deletion.complete` (`can:users.edit`). Sets the user `is_active=false`, revokes all their `AppDevice`s, marks the request `done`, `handled_by`/`handled_at`. Invoices and jobs are kept.
- Produces: `GET /privacy` → `privacy`, public, no auth. The text covers what the app collects (account, device name, push token, uploaded files), why, and how to delete. Mark it **DRAFT – client to approve** in an HTML comment.

- [ ] **Step 1: Write the failing tests:** a customer requests → a row, and a confirmation message on the profile; a second request doesn't duplicate; staff → 403; the admin completes it → the user can't sign in and their resume is 401; a non-admin can't complete; `/privacy` is 200 as a guest.
- [ ] **Step 2: Run** → FAIL. **Step 3: Implement.** **Step 4: Run** the full suite → PASS.
- [ ] **Step 5: Commit** `feat(app): account deletion requests and privacy page`

### Task 8: Staging copy and deploy package

**Files:**
- Create: `crm/app/Console/Commands/SeedStagingDemo.php` (`siam:seed-staging-demo`)
- Create: `crm/docs/STAGING.md`
- Create: `deploy-packages/<date>/` package + README (per the Global Constraints)
- Test: `crm/tests/Feature/SeedStagingDemoTest.php`

**Interfaces:**
- Produces: `siam:seed-staging-demo` runs `DemoDataSeeder` and creates three reviewer logins: `review.staff@`, `review.customer@` and `review.transporter@` on the staging domain's mail host, each with a random password printed once. **It refuses (exit 1, no writes) unless `APP_ENV=staging`.**

- [ ] **Step 1: Write the failing tests:** with `APP_ENV=production` → exit code 1 and no new users; with `staging` → three users with the right roles (customer linked to a demo customer, transporter to a demo transporter vendor).
- [ ] **Step 2: Run** → FAIL. **Step 3: Implement**, then write `STAGING.md`: subdomain + document root on the same host, a separate database, a copied `.env` with `APP_ENV=staging`, its own `APP_KEY` and `APP_URL`, `MAIL_MAILER=log`, `PUSH_ENABLED=true` with the same Firebase project, then `migrate --seed` and `siam:seed-staging-demo`. Its scheduler entry must not send real mail.
- [ ] **Step 4: Run** the full suite, `pint --test`, `phpstan` → PASS.
- [ ] **Step 5:** Build the deploy package (all Part A files, 3 migrations, `composer install` for `google/auth`, `npm run build`). Hand it to the user for **staging first**. Commit `chore(app): staging demo command and deploy package`.

---

## Part B — The app shell (`app_development/mobile/`)

### Task 9: Capacitor project, config and offline page

**Files:**
- Create: `app_development/mobile/package.json`, `capacitor.config.ts`, `www/offline.html`, `www/index.html` (redirects to the server; only used if `server.url` is missing), `.gitignore` (ignore `node_modules`, `android/app/google-services.json`, `ios/App/App/GoogleService-Info.plist`, `*.keystore`, `*.jks`, `.env*`)
- Create: `android/` and `ios/` via `npx cap add android` / `npx cap add ios`
- Create: `app_development/mobile/README.md` (how to build for local, staging and production)

**Interfaces:**
- Produces: `capacitor.config.ts` with `appId: 'in.siamglobal.operations'`, `appName: 'Example Logistics'`, `webDir: 'www'`, `server.url = ${SIAM_SERVER_URL}/app/start` (env at build time; default production), `server.errorPath: 'offline.html'`, `server.allowNavigation` = [production host, staging host], `server.cleartext` true only when `SIAM_SERVER_URL` starts with `http://`, `android.appendUserAgent` / `ios.appendUserAgent` = `SiamApp/<package.json version> (android|ios)`.
- Plugins to install (default picks; the spec leaves the choice to the builder, so swapping one is fine if the bridge interface in Task 10 holds): `@capacitor/app`, `@capacitor/browser`, `@capacitor/filesystem`, `@capacitor/share`, `@capacitor/network`, `@capacitor/status-bar`, `@capacitor/splash-screen`, `@capacitor/push-notifications`, `@capacitor/device`, `@capawesome-team/capacitor-file-opener`, `@aparajita/capacitor-biometric-auth`, `@aparajita/capacitor-secure-storage`.

- [ ] **Step 1:** Scaffold; set `SIAM_SERVER_URL=http://10.0.2.2/operation_siam/crm/public`; `npx cap sync android`; run on the Android emulator.
- [ ] **Step 2: Verify:** the app opens `/app/start`; signing in as the local admin reaches the dashboard. The server log (`login_logs.user_agent`) shows `SiamApp/0.1.0 (android)`. With the network off at launch, `offline.html` appears and its "Try again" reloads the server URL.
- [ ] **Step 3: Commit** `feat(mobile): capacitor shell with offline page`

### Task 10: The bridge (`crm/resources/js/app-bridge.js`)

**Files:**
- Modify: `crm/resources/js/app-bridge.js`
- Create: `crm/resources/js/app-bridge/links.js` (pure helpers), `crm/resources/js/app-bridge/links.test.js`
- Modify: `crm/package.json` (dev dependency `vitest`, script `"test:js": "vitest run"`)

**Interfaces:**
- Consumes: Task 1 (`siam-app-register` meta, `POST /app/devices`), Task 2 (`POST /app/resume`), Task 4 (`data-download`, `data-share`), Task 3 (`/app/start`).
- Produces in `links.js`: `classifyLink(href: string, currentHost: string, appHosts: string[]): 'internal'|'external'|'system'`. `mailto:`, `tel:`, `sms:`, `geo:` → `system`; a host not in `appHosts` (incl. `wa.me`, maps) → `external`; otherwise `internal`.
- Behaviour in `app-bridge.js` (runs only when `window.Capacitor?.isNativePlatform()`):
  1. **Register:** when `meta[name=siam-app-register]` is present, ask "Use fingerprint / Face ID to stay signed in on this phone?". Yes → get the push token (ask permission) → POST `/app/devices` (CSRF from meta) → store `{device_id, resume_token}` in secure storage under key `siam.device`. No → store `siam.biometric=off` and register for push only (still POST, but discard the token).
  2. **Resume:** on the `login` / `customer.login` pages, if `siam.device` exists and biometrics pass → POST `/app/resume` → on 200 store the new token and go to `redirect`; on 401 delete `siam.device` and leave the sign-in form as it is.
  3. **Links:** a click on `external` → `Browser.open`; `system` → `window.open(href, '_system')`.
  4. **Downloads:** a click on `a[data-download]` → `fetch(href, {credentials:'include'})` → write to `Directory.Cache` with the filename from `Content-Disposition` → `FileOpener.open`, or `Share.share({files:[uri]})` when `data-share`. On a non-2xx response or a `text/html` reply, navigate to the URL normally (the server shows its own error / sign-in page).
  5. **Push taps:** `pushNotificationActionPerformed` → `location.href = data.url` if it is `internal`. A token refresh → POST `/app/devices` with `device_id`.
  6. **Back button:** `App.addListener('backButton')` → `history.back()`, or on the home route ask "Exit the app?".
  7. **Pull-to-refresh** at `scrollY === 0`; **status bar** colour from the computed `--bs-body-bg`; **network** offline event → show a top banner "You're offline".

- [ ] **Step 1: Write the failing tests** in `links.test.js`: `mailto:a@b.c` → system; `https://wa.me/91…` → external; same-host `/portal/invoices` → internal; the staging host → internal when listed; a relative URL → internal.
- [ ] **Step 2: Run** `npm run test:js` → FAIL. **Step 3: Implement** `links.js` and the bridge. **Step 4: Run** `npm run test:js` → PASS; `npm run build` OK.
- [ ] **Step 5: Verify on the emulator** (against local Laravel): fingerprint prompt after sign-in; kill the app, wait past the idle timeout (set `security.idle_timeout_minutes` to 1 locally), reopen → fingerprint → back on the dashboard without the password; invoice PDF opens in the viewer; ZIP opens share; `mailto:` opens the mail app; the back button walks history.
- [ ] **Step 6: Commit** `feat(mobile): app bridge for resume, downloads, links and push`

### Task 11: Android release build

**Files:**
- Create: `app_development/mobile/resources/icon.png`, `splash.png` (from the logo in `crm/public/images`); run `npx @capacitor/assets generate`
- Modify: `android/app/build.gradle` (`applicationId "in.siamglobal.operations"`, `versionCode` / `versionName` from `package.json`)
- Keep outside git: the upload keystore (document its location and password holder in `mobile/README.md`), `google-services.json` from the client's Firebase project

- [ ] **Step 1:** Add the Firebase Android app with ID `in.siamglobal.operations`; place `google-services.json`; build a release AAB signed with the upload key (Play App Signing on).
- [ ] **Step 2: Verify** on a real Android phone against **staging**: sign in as `review.customer@` → a push arrives when staff issue an invoice on staging, and the tap opens the invoice; a camera photo uploads on the portal shipment upload; offline works. If the camera does not offer itself in the file chooser, relax `Permissions-Policy` in `SecurityHeaders` for app requests only (`DetectAppClient::platform($request) !== null` → `camera=(self)`), with a feature test that browsers still get `camera=()`.
- [ ] **Step 3:** Upload to Play Console **internal testing**. Commit the non-secret changes: `build(android): release config and icons`.

### Task 12: iOS build on a cloud Mac

**Files:**
- Create: `app_development/mobile/codemagic.yaml` (default pick, Codemagic; swap for another macOS CI if the client prefers)
- Modify: `ios/App/App/Info.plist`: `NSCameraUsageDescription` = "To photograph delivery proofs and documents you upload.", `NSPhotoLibraryUsageDescription` = "To choose photos of documents to upload.", `NSFaceIDUsageDescription` = "To keep you signed in on this phone.", plus the push capability and background mode `remote-notification`

- [ ] **Step 1:** In the Apple Developer account (Example Logistics Private Limited): create the App ID `in.siamglobal.operations` with Push; create an APNs auth key and upload it to Firebase; add `GoogleService-Info.plist` as a Codemagic secret file.
- [ ] **Step 2:** The Codemagic workflow: `npm ci`, `npx cap sync ios`, automatic signing via the App Store Connect API key, then upload to TestFlight.
- [ ] **Step 3: Verify** on a real iPhone via TestFlight (staging): Face ID resume, push with badge, a camera upload, a PDF in Quick Look, share sheet for the ZIP, and the safe area around the bottom quick-bar.
- [ ] **Step 4: Commit** `build(ios): codemagic workflow and permissions text`

### Task 13: Device test pass, store listings and rollout

**Files:**
- Create: `app_development/TEST_MATRIX.md` (the table below, with pass/fail columns per phone)
- Create: `app_development/STORE_LISTING.md` (name, short + full description, category Business, the privacy URL `/privacy`, support email (the client's), data-safety answers: account info, device ID, push token, user files; nothing sold or shared; deletion via the profile request)

- [ ] **Step 1: Run the matrix** on one Android and one iPhone, against staging, for each role: Admin; Finance (approve an expense → the requester's push); Road-only operations (open a Sea job URL → refused as on the web); field staff (milestone update + POD photo); customer (upload, invoice PDF, quotation respond, every push group on/off); transporter (trips, bills). Plus: offline launch, idle timeout → biometric resume, a password changed on the web → resume refused → normal sign-in works, a device revoked from Profile → refused, account deletion request → admin completes → can't sign in.
- [ ] **Step 2:** Production build: deploy the Part A package to production (user uploads), set `PUSH_ENABLED` and the FCM keys in the production `.env`, set `APP_STAGING_URL`, and switch `app.demo_link_enabled` **on**.
- [ ] **Step 3:** Submit to App Review and the Play production track. Review notes: "Tap 'Try the demo' on the first screen, then sign in with …" (the three reviewer logins from Task 8).
- [ ] **Step 4:** After approval: switch `app.demo_link_enabled` **off**, pilot with a few customers and one transporter for a week, then announce the app in the portal emails and on the customer sign-in page (a `.no-app` banner with the store links, hidden inside the app).
- [ ] **Step 5: Commit** `docs(app): test matrix and store listing`

---

## Before Task 1 (client actions, longest lead time; start now)

- [ ] D-U-N-S number for Example Logistics Private Limited → Apple Developer Program (organisation, $99/yr)
- [ ] Google Play Console (organisation, $25 once, identity verification)
- [ ] Firebase project (owner: the client's Google account); service-account JSON for FCM, stored on the server outside the webroot
- [ ] Staging subdomain + database on the host (Task 8)
- [ ] One Android phone and one iPhone for testing

---

## Notes carried into Part B (from the Part A build, 2026-11-29)

Part A (Tasks 1–8) is built on branch `mobile-app` (commits a68579a..da88564). These are facts the bridge (Task 10) and later tasks must respect:

- **Device refresh rotates the resume token.** `POST /app/devices` with `device_id` always returns a new `resume_token`. The bridge must store it every time, or the next biometric resume is refused.
- **A revoked device is not found on refresh** (404). The bridge then registers again without `device_id`.
- **`POST /app/resume` sits in the `guest` group.** A caller who is still signed in gets a 302, not JSON. The bridge must treat a non-JSON or redirect reply as "already signed in".
- **Resume is single-use per token** (conditional rotation). Never fire two resumes in parallel. Serialise them.
- **In-app sign-out revokes the phone.** After a deliberate sign-out the user signs in with the password, and the bridge offers fingerprint again via `siam-app-register`.
- **`siam-app-register` meta** stays on every page until a successful `POST /app/devices` clears it. The bridge decides when to stop retrying.
- **The first-run choice can be changed** with `/app/start?change=1`. The app menu should link it.
- **`.no-app`** is defined in the SCSS but not yet applied to any element. Apply it to print buttons and browser-only hints when the bridge lands. The masters inline preview iframe (`data-src` ending in `?inline=1`) must not be intercepted.
- **Push is off until `PUSH_ENABLED=true`.** A token is cleared only on an FCM 404 whose `error.details[].errorCode` is `UNREGISTERED`.
- **Transporters get no push in this phase** (vendor mails go to the vendor's address, not to a login). Record this in `TEST_MATRIX.md` (Task 13).
- **Check on real devices** (Tasks 11/12): the safe-area padding versus the portal's inline CSS specificity, and that the camera opens from file inputs despite `Permissions-Policy: camera=()`.
