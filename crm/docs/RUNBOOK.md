# Runbook: running Operations & CRM

For whoever installs, runs and looks after the server. Written for a Windows/XAMPP host and a Linux host alike; where
they differ, both are given.

---

## 1. Going live: the first time

1. **Get the code and dependencies.**
   `composer install --no-dev --optimize-autoloader`, then `npm ci && npm run build`.
2. **Create the database** (MySQL/MariaDB, `utf8mb4`) and a user that owns only that database.
3. **Set the environment file** (`.env`, copied from `.env.example`). These must be right:

   | Setting | Live value | Why |
   |---|---|---|
   | `APP_ENV` | `production` | Turns off demo seeding and debug helpers |
   | `APP_DEBUG` | `false` | With `true`, an error page prints secrets and file paths |
   | `APP_URL` | the real `https://` address | Links in emails and signed links use it |
   | `APP_KEY` | run `php artisan key:generate` once | Encrypts sessions, two-step secrets |
   | `DB_*` | the live database | |
   | `SESSION_DRIVER` | `database` | Needed for "one session per person" |
   | `QUEUE_CONNECTION` | `database` | Email is queued |
   | `MAIL_*` | the SMTP account (section 4) | Otherwise nothing is delivered |
   | `BACKUP_DIR` | a folder on a **different disk** from the database | A backup on the same disk dies with it |

4. `php artisan migrate --force` then `php artisan db:seed --force`
   (on `production` this loads reference data only: roles, countries, currencies, masters, lanes, email templates).
   Do **not** seed demo data on a live server.
5. **Close the seeded accounts:** `php artisan siam:secure-accounts`. Then create the real users on the **Users**
   screen. Each gets a temporary password and must change it at first sign-in.
6. **Load your own data** with **Master data > Import from Excel** (start with "Check only"), then
   `php artisan siam:data-check`. It lists missing or malformed GSTINs, a missing bank on a company entity, and a
   financial year that does not cover today. Fix everything it lists.
   *Illustrative sample data:* on a demonstration copy, `php artisan siam:sample-data` fills every job-related screen
   (quotations, expenses, bills, invoices, receipts and so on) with example records, and `php artisan siam:sample-data --purge`
   removes exactly those records and gives back the numbers taken from the series. **Purge it before real work begins**, or
   the first real invoice will not be number 001. The dashboard warns the Admin while it is loaded.
7. **Ports for the countries you trade with:** `php artisan siam:import-locodes` loads seaports, airports and border
   crossings for every country that has a trade lane. To open another country pass `--countries=AE,SG`.
8. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
9. Serve over **HTTPS**. Set the web root to `public/`, never the project folder.

---

## 2. What must run all the time

One line does almost everything. The app schedules its own jobs; the server only has to call the scheduler each minute.

**Linux (cron):**
```
* * * * * cd /path/to/crm && php artisan schedule:run >> /dev/null 2>&1
```
**Windows (Task Scheduler):** a task that runs every minute:
`C:\xampp\php\php.exe C:\xampp\htdocs\operation_siam\crm\artisan schedule:run`

What the scheduler then does:

| When | What | Command |
|---|---|---|
| Every minute | Delivers queued email (works through the queue, then stops) | `queue:work --stop-when-empty` |
| 02:00 daily | Full backup: database and uploaded files | `siam:backup --scheduled` |
| 03:00 Sundays | Restores the newest backup into a scratch database and checks it | `siam:backup-verify` |
| 08:00 daily | Daily status report to subscribed customers (`DSR_TIME` in `.env` to change) | `siam:send-dsr` |
| 08:30 daily | Each staff member's list of items needing attention (only those with something waiting) | `siam:send-digest` |
| 09:00 daily | Payment reminders (invoice due soon, overdue), quotation-about-to-lapse reminders, and "running late" notices for jobs past their expected arrival | `siam:send-reminders` |
| Every minute | A heartbeat, so the Email log and `siam:mail-check` can tell whether the scheduler is running | (built in) |

A busy site can run a permanent worker instead (`php artisan queue:work`, kept alive by Supervisor or a Windows service).
Both can run together; they will not deliver the same message twice.

### Settings worth knowing before go-live

* **Settings > Credit control** (off by default): hold a job for approval when the customer is over their credit limit or overdue, and optionally when not KYC-verified. Approvers are people who can finalise billing (Finance, Admin); the reason is kept on the job.
* **Settings > Accounts export:** the ledger names used by **Reports > Accounts Export (Tally)**. They must match the ledgers in your accounts package exactly; try the XML on a practice company first.
* **Booking requests** from the customer portal appear under *Booking Requests* in the sidebar and in the bell; staff who can create jobs (for their modes) are also emailed.
* **Receipts** have a *TDS deducted* column per invoice; **Reports > TDS Receivable** lists what to claim back.
* **Settings > Exports:** the days allowed to bring export proceeds home (270 by default). **Export Realisation** (Finance, Admin) is started from an export job with *Track realisation*; overdue and due-soon exports appear in the bell and the morning digest.
* **Master data > Freight rates** holds buy and sell rates per carrier and lane; a draft quotation for a sea, air or rail job offers them under *Add from rate card*. **Master data > Port free time** holds each shipping line's free days and daily demurrage; the import clearance panel on a job uses them. Both are empty until real figures are entered.
* **Master shipments** group the house jobs under a carrier's master bill; editing the master passes carrier, vessel, voyage, ports and dates down to every house job. **BL / AWB release** is tracked on each sea, air and rail job; *Settings > Shipping documents* can hold the release until the job's invoices are paid (Finance or Admin can override with a written reason).
* **Container detention** uses the shipping line's detention free days and rate from *Master data > Port free time* (or terms typed on the job) and the out / in dates entered on each container.
* **Company entities** now hold the **LUT** number and validity; an export invoice under an expired LUT is refused and the bell warns 30 days ahead. **e-Invoice (IRN)** references are recorded by hand on issued invoices (switch on *Settings > Tax treatment* to be warned of invoices without one); the system does not connect to the invoice portal. The **duty estimate** on an import job needs the HS code on the job and a rate under *Master data > Customs duty rates*. **Reverse charge on ocean freight** is off until the CA confirms it (*Settings > Tax treatment*).
* **Licences** (Advance Authorisation / EPCG) are under Compliance; link a job to its licence from the job page. After upgrading run `php artisan siam:sync-permissions` to add the *Licences* permission to the roles.
* **Agent Ledger** (Finance, Admin) is each overseas agent's account: entries are reversed, never deleted. After upgrading run `php artisan siam:sync-permissions` so the new *Agent Ledger* and *Export Realisation* permissions reach the roles.

### Email for jobs and everything around them

Master data > **Email templates** lists every email the system can send (34 of them): to customers (booking confirmed,
shipment update, delivered, documents wanted, detention notice, invoice, reminders, receipt thank-you, statement),
consignees (pre-arrival notice), suppliers (vehicle requirement, rate enquiry, payment advice) and staff (expense and
bill approvals, ready to bill, compliance, daily digest, welcome). For each you can edit the wording, switch it off, and
choose whether it goes **automatically** when its event happens. **Emails to customers and suppliers start switched off
for automatic sending** so nothing reaches an outside party until you decide; staff emails start on. **Settings > Email**
has a master switch that stops every automatic email at once. A person can also send most of them by hand from the job,
invoice, receipt, quotation, vendor-bill and customer-ledger screens, with a preview first.

Automatic emails only follow a change made by a signed-in person; seeders, imports and the sample-data load never email.
A customer, transporter or consignee with no email address is not silently skipped: the attempt appears in the Email log
as **Skipped**, saying whose address is missing.

**Check the whole process any time** with `php artisan siam:mail-check` (or the *Email health* card on the Email log
screen): mail account, sender address, whether links in emails point at the live address (`APP_URL`), the queue, the
scheduler, every template, and whether the people the emails go to have addresses. Run it before go-live and after any
change to `.env`.

**If the scheduler is not running,** nothing fails loudly: backups stop, mail waits, reports are not sent. The
**Backups** screen turns red when the last good backup is older than 26 hours, and the **Email log** shows messages
still "Waiting". Check both screens every morning for the first week.

---

## 3. Backups and restore

* **Where:** `BACKUP_DIR` (default `storage/app/backups`). Each archive is one zip: a database dump plus the uploaded
  documents. Archives older than 30 days are removed (`BACKUP_RETENTION_DAYS`).
* **Take one now:** the **Back up now** button, or `php artisan siam:backup`.
* **Copy them off the server.** A backup that lives only on the machine it protects is not a backup. Copy the folder to
  another machine or a cloud drive each night.
* **A backup counts only after a restore test.** The Sunday job restores the newest archive into a scratch database
  and compares table and row counts; the result shows on the Backups screen. Run one by hand with
  `php artisan siam:backup-verify`.
* **To restore for real** (after a disaster): stop the site, create an empty database, unzip the archive, then
  `mysql -u root -p siam_crm < database.sql` and copy the contents of the archive's `files/` folder into `storage/app/private` (the private disk, where uploaded documents live). Start the site and
  run `php artisan migrate --force` in case the archive is older than the code.
* `mysqldump` and `mysql` must be reachable. On XAMPP set `MYSQLDUMP_PATH=C:/xampp/mysql/bin/mysqldump.exe` and
  `MYSQL_PATH=C:/xampp/mysql/bin/mysql.exe` in `.env`.

---

## 4. Turning on email

1. Get an SMTP account (your mail host, Google Workspace, or a sender such as SES).
2. In `.env`:
   ```
   MAIL_MAILER=smtp
   MAIL_HOST=smtp.example.com
   MAIL_PORT=587
   MAIL_USERNAME=...
   MAIL_PASSWORD=...
   MAIL_SCHEME=tls
   MAIL_FROM_ADDRESS=accounts@yourdomain.in
   MAIL_FROM_NAME="Example Logistics"
   ```
3. `php artisan config:clear` (or `config:cache` again).
4. Send yourself something: open an issued invoice and use **Email**, or use **Forgot password** with your own address.
5. Open **Email log**. "Sent" means the mail server accepted it. "Failed" shows the server's reason and a **Retry** button.

Set an SPF and DKIM record for the sending domain, or customers' mail systems will file the messages as spam.

The wording of each email is edited under **Master data > Email templates**.

---

## 5. Everyday operations

| Task | How |
|---|---|
| Add a new financial year | Master data > Financial Years: add it, tick "Current". Numbers restart at 1 in the new year. |
| Correct a job/invoice number series | Master data > Numbering Rules. A number can only be moved **forward**. |
| Open a new country or lane | Trade Lanes (route, milestone chain, checklist); Templates for chains and checklists; Country Rules for what the country requires; Import ports if needed. |
| A user is locked out | Users > reset password, or they use **Forgot password**. A reset also clears a lockout. |
| A user lost their phone (two-step) | They use a recovery code. If none are left, an Admin opens the user (Users > edit) and uses **Reset two-step sign-in**; the user then sets it up again from **My profile**. The reset is written to the audit log. |
| Give a customer or transporter a login | Users > New: role "Customer (portal)" or "Transporter (portal)", and pick the customer or transporter it belongs to. |
| Share a file with a customer | On the job's Documents screen, tick "Share with the customer in their portal" when uploading. |
| Switch two-step sign-in on for Admin and Finance | Settings > Security. |
| Read who changed what | Audit Log. Changes show before and after. |

---

## 6. Security checklist for go-live

- [ ] `APP_DEBUG=false` and `APP_ENV=production`
- [ ] HTTPS on, web root is `public/`
- [ ] `siam:secure-accounts` has been run; no seeded account can sign in
- [ ] `SRC/URL httplocalhostsiam_operationcrmp.txt` (plain-text legacy logins) is not on the server
- [ ] Database user has rights on the one database only; `.env` is not readable by the web server's public folder
- [ ] Backups copy off the machine, and one restore has been tested
- [ ] Two-step sign-in required for Admin and Finance (Settings) once everyone has enrolled
- [ ] The firewall allows only 80/443 in; MySQL is not open to the internet

The app already sends security headers (content security policy, frame protection, referrer policy), rate-limits
sign-in, password reset and two-step codes, locks an account after 5 wrong passwords for 15 minutes, signs people out after the
idle time set in Settings, and checks every portal query against the account's own customer or transporter.

---

## 7. When something looks wrong

| Symptom | Look at |
|---|---|
| Emails not arriving | Email log status; `MAIL_*`; is the scheduler running (section 2)? |
| "Backups are out of date" banner | Is the scheduler running? Disk full? `storage/logs/laravel.log` |
| A page shows an error | `storage/logs/laravel.log`. Never share the file publicly: it can contain data. |
| Times look wrong | **My profile** > time zone. The database stores UTC and every screen converts. |
| Dates/numbers restarted unexpectedly | Financial Years: which one is "Current"? |
| Invoice totals disagree with a report | Credit notes are netted in every receivable and GST figure; debit notes add. |

---

## 8. Upgrading

1. Take a backup (the button). 2. Put the site in maintenance: `php artisan down`. 3. Pull or copy the new code.
4. `composer install --no-dev`, `npm ci && npm run build`. 5. `php artisan migrate --force`.
6. `php artisan siam:sync-permissions` (adds any new permissions to the roles). 7. Re-cache config/routes/views.
8. `php artisan up`. Migrations are additive; none deletes data.

## 9. Size and speed

Measured on 20 Sep 2026 with 100,000 jobs, 150,000 vehicles and 220,000 milestones on a small XAMPP machine (MariaDB, 512 MB InnoDB buffer pool): the job list, vehicle board, milestone screen, DSR, GST reports and the register pages open in about 0.3 to 2 seconds; the dashboard in about 2 to 3.5 seconds on its first load after a couple of minutes idle; the performance report in about 2 seconds. Page one of the job list stays under a second.

What matters on the live server:

* **Give MySQL memory.** XAMPP ships with `innodb_buffer_pool_size=16M`, which made the same dashboard take about a minute. Set it to a quarter to half of the machine's RAM (at least 512M for a large database) in `my.ini` or `my.cnf`.
* The bell and dashboard counts are cached for two minutes per user, so the heavy queries run at most once per user per two minutes.
* The detention alert list loads every vehicle whose detention clock is running. With tens of running clocks it is instant; the 5-second figure in the test came from 20,000 artificial running clocks.
* Searching the job list for text in the middle of a job number scans the table (about 2 seconds at 100,000 jobs); searching from the start of the number is faster.
