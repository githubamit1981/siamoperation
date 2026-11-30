# Laravel : Operations & CRM

An operations and customer system for a freight forwarder moving cargo by road, sea, air and rail, built with
Laravel, plus a phone app for Android and iOS.

- **Staff** book jobs, track every truck, container and wagon milestone by milestone, record costs and detention,
  issue GST invoices, follow payments and run reports.
- **Customers** follow their shipments, book new ones, download LRs, PODs and invoices, and raise queries in their
  own portal.
- **Transporters** see their trips, bills and payments in theirs.

The phone app opens the same system in an app made for phones: an app top bar and bottom tabs per user type, lists
as cards, filters in a slide-up panel, pull down to refresh, PDFs opened in the phone's viewer, printing and a
splash screen. Fingerprint / Face ID sign-in and push alerts are ready on the server and coming to the app.

The company name in this repository is a placeholder ("Example Logistics"), and the logo, icon and splash images
are not included: add your own (see "Logo and app icons" below).

---

## What is in this repository

| Folder | What it is |
|---|---|
| [`crm/`](crm/) | The web application: Laravel 12, PHP 8.2+, MySQL/MariaDB, Blade + Bootstrap 5. Its own [README](crm/README.md) lists everything that is built. |
| [`crm/docs/`](crm/docs/) | [RUNBOOK.md](crm/docs/RUNBOOK.md) (install, schedule, backups, restore drill) and [STAGING.md](crm/docs/STAGING.md) (a staging copy for testing and app-store review). |
| [`app_development/mobile/`](app_development/mobile/) | The phone app: a Capacitor 8 shell around the web application. [README](app_development/mobile/README.md) has the build steps. |
| [`app_development/`](app_development/) | Design notes and implementation plans for the app (`*-design.md`, `*-plan.md`). |
| [`docs/`](docs/) | Planning notes for the freight-forwarding (sea / air) side. |
| [`.github/workflows/ci.yml`](.github/workflows/ci.yml) | Automatic checks on every change: tests, code style, static analysis. |

## Main features

**Operations**: jobs for road, sea, air and rail (export, import, domestic) with gapless numbering per entity and
financial year; several trucks / containers / wagons per job; milestone chains per trade lane with planned vs actual
dates; a phone-friendly milestone update screen for field and border staff; lorry receipts (LR); detention clocks.

**Money**: quotations to customers and from transporters; cost sheets and margins; GST tax invoices, proformas,
credit and debit notes (CGST/SGST/IGST, exports zero-rated, e-invoice references); receipts with TDS; vendor bills
and payments; MSME payment terms; ageing, GST register, GSTR-3B summary, TDS and profitability reports.

**Control**: roles with a module × action permission matrix and per-user overrides; staff limited to their
operation types (a Road user cannot reach Sea data by URL, filter or export); approval steps for parties, costs and
loss-making jobs; audit and sign-in logs; two-step sign-in for Admin and Finance; account lockout after repeated
wrong passwords; database backups with a verified restore.

**Portals**: a customer portal (tracking, bookings, documents, invoices, statement, queries, disputes) and a
transporter portal (trips, bills, payments), each strictly limited to its own records.

---

## Getting started (web application)

Requirements: PHP 8.2+ with the usual Laravel extensions, Composer, Node.js 22+, MySQL or MariaDB.

```bash
cd crm
composer install
cp .env.example .env            # then set APP_NAME and the database connection in .env
php artisan key:generate
php artisan migrate --seed      # schema + reference data (+ made-up demo data on a local machine)
npm install
npm run build
php artisan serve               # http://localhost:8000
```

Demo sign-ins exist on a local machine only: `admin@example.com` and the other `@example.com` accounts listed in
[crm/README.md](crm/README.md), with the password you set in `SEED_DEMO_PASSWORD` in `.env` (leave it empty and each
account gets a random password, printed once when seeding). On a real server, follow the
[runbook](crm/docs/RUNBOOK.md) instead. The company's own name, address and GSTIN come from the billing entities
(Masters), not from the code.

## Getting started (phone app)

Requirements: Node.js 22+, and Android Studio for Android builds.

```bash
cd app_development/mobile
npm ci
npm run assets                  # icons and splash from your logo (see below)
npx cap sync android
cd android && gradlew.bat assembleDebug      # Windows; ./gradlew assembleDebug elsewhere
```

Set `SIAM_SERVER_URL` before `npx cap sync` to point the app at your own server. Details are in
[app_development/mobile/README.md](app_development/mobile/README.md).

## Logo and app icons

Not included. Put your logo at `crm/public/images/logo.png` (the web pages and PDFs use it) and run
`npm run assets` in `app_development/mobile/` to make the app icon, the splash screens and the vector marks the top
bar uses (`crm/public/images/siam-mark.svg`, `siam-logo.svg`).

## Tests and checks

```bash
# from crm/
php artisan test                # PHP feature and unit tests (in-memory SQLite)
vendor/bin/pint --test          # code style
vendor/bin/phpstan analyse      # static analysis
npm run test:js                 # the app page transforms (Vitest + jsdom)
```

On Windows, run `npm run test:js` from a path that starts with an upper-case `C:\` (for example from PowerShell);
with a lower-case `c:` drive letter Vitest loads itself twice and every test file fails to start.

---

## Configuration and secrets

- **Nothing secret is in this repository.** Database, mail, app key and push-notification settings live in each
  server's `.env`, which is never committed; [`crm/.env.example`](crm/.env.example) lists every setting with empty
  values.
- Never commit: `.env` files, database dumps, backups, app signing keys (`*.jks`, `*.keystore`), Firebase files
  (`google-services.json`, `GoogleService-Info.plist`, the service-account JSON) or SSH keys. `.gitignore` blocks them.
- **All demo and test data is made up**: company names, GSTINs, phone numbers and e-mail addresses are invented
  (GSTINs carry valid check digits so the validation can be tested).

## Deployment

Releases are deployed by uploading the changed files to the server and running the post-upload commands
(`composer install --no-dev --optimize-autoloader` when dependencies change, `php artisan migrate --force` when there
are migrations, then `php artisan optimize:clear` and `php artisan queue:restart`). The [runbook](crm/docs/RUNBOOK.md)
covers the first installation, the scheduler, the queue worker, backups and restore. Try changes on a
[staging copy](crm/docs/STAGING.md) first.

---

All rights reserved. This code is published for reference; no licence to use, copy or modify it is granted.
