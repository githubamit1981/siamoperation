# Staging copy (for the mobile app reviews)

A second copy of the CRM on the same host, holding **demo data only**. The internal test builds and the Apple and
Google reviewers sign in here, so the live invoice numbers and GST registers never see a demo record.

Everything below is done by hand (upload files, run commands); nothing needs git on the server.

## 1. Subdomain and files

1. In the hosting panel create a subdomain, for example `staging.yourdomain.com`.
2. Point its **document root** at the `public/` folder of the staging copy, for example `/home/you/staging/crm/public`.
3. Upload the same CRM files you upload to production into that staging folder (including `vendor/` and `public/build/`).
   Do **not** upload the live `.env`, `storage/` contents or `public/storage` link from production.
4. Make `storage/` and `bootstrap/cache/` writable, exactly as on production.

## 2. Separate database

Create a new, empty MySQL database and user for staging (never the live one). Note its name, user and password.

## 3. The `.env` file

Start from a copy of production's `.env` (so every other setting matches), but **never upload production's file as-is**: change at least the lines below. The text after `#` in the snippet is an annotation for you; do not paste it into the file.

```
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://staging.yourdomain.com
APP_KEY=                  # leave empty, then run: php artisan key:generate

DB_DATABASE=<the staging database>
DB_USERNAME=<its user>
DB_PASSWORD=<its password>

MAIL_MAILER=log           # no real mail is ever sent from staging
PUSH_ENABLED=true
FCM_PROJECT_ID=<same as production>
FCM_CREDENTIALS=<same as production>   # path to the same Firebase service-account file; keep that file out of git
```

Also set these so staging cannot touch anything live:

```
BACKUP_DIR=<a staging-only folder>   # never production's backup folder
AWS_ACCESS_KEY_ID=                   # blank
AWS_SECRET_ACCESS_KEY=               # blank
AWS_BUCKET=                          # blank
FILESYSTEM_DISK=local                # keep local
SESSION_COOKIE=siam_staging_session  # distinct from production's
SESSION_DOMAIN=                      # leave empty
```

Blank or replace any other live integration keys too (SMS, WhatsApp, payment gateway, and so on).

`APP_KEY` must be its own (run `php artisan key:generate` in the staging folder), never a copy of production's.

## 4. Build the database

In the staging folder:

```
php artisan key:generate
php artisan migrate --seed
php artisan siam:seed-staging-demo
```

`migrate --seed` loads the reference data (roles, countries, currencies, billing entities and so on) that the demo data
needs, so run it first. `siam:seed-staging-demo` then loads the demo jobs, customers and vendors and creates the
reviewer logins. It **refuses to run unless `APP_ENV=staging`**, so it cannot touch production by mistake.

It prints three logins with random passwords, **once**. Copy them straight away:

| Login | Role |
|---|---|
| `review.staff@siam-demo.test` | Operation (staff, every mode, no Admin settings) |
| `review.customer@siam-demo.test` | Customer portal, linked to a demo customer |
| `review.transporter@siam-demo.test` | Transporter portal, linked to a demo transporter |

Running the command again keeps the same three users and gives them new passwords. Give the passwords to the reviewers
in the store review notes.

## 5. Scheduler

Add the same cron entry as production, pointing at the staging folder:

```
* * * * * cd /path/to/staging/crm && php artisan schedule:run >> /dev/null 2>&1
```

Because `MAIL_MAILER=log`, scheduled mail (reminders, daily summaries) is written to `storage/logs` and **never
delivered**. Push messages do go out (`PUSH_ENABLED=true`) to the test builds registered on staging.

## 6. Link it from the live app (production `.env` and settings)

On **production** only:

1. Set `APP_STAGING_URL=https://staging.yourdomain.com` in `.env` (then `php artisan config:clear`).
2. Switch the setting `app.demo_link_enabled` **on only while a store review is under way**, and off again afterwards.
   While it is on, the app's start page shows a link to the staging site for the reviewers. It is not on the Settings screen;
   run this on production:

   ```
   php artisan tinker --execute="App\Models\Setting::put('app.demo_link_enabled', true);"    # on
   php artisan tinker --execute="App\Models\Setting::put('app.demo_link_enabled', false);"   # off
   ```

## Checks

* Sign in at the staging URL with each reviewer login.
* Confirm the staging login page is on its own database: the live users do not exist there.
* Never run `siam:seed-staging-demo` on production (it will refuse, and prints a message saying why).
