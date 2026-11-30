# Example Logistics — Operations & CRM

Import/export operations and CRM system for Example Logistics Private Limited / Example International,
Kolkata. Laravel 12 (PHP 8.2+) on MySQL/MariaDB, Blade + Bootstrap 5.

Built against the client's scope of work and own working documents, which are kept outside this repository.

---

## Running it

The app is configured for this XAMPP install. The full production steps, the schedule, backups and the
restore drill are in [docs/RUNBOOK.md](docs/RUNBOOK.md).

```bash
# from crm/
composer install
copy .env.example .env  &&  php artisan key:generate     # then set the database in .env
php artisan migrate --seed           # schema + reference data (+ demo data on a local machine)
npm install && npm run build         # compile CSS/JS
php artisan serve --port=8000        # or browse the Apache vhost
```

Apache URL: <http://localhost/operation_siam/crm/public>

**Seeding is split.** Reference data (roles, countries, currencies, masters, lanes, email templates) is safe
everywhere. Demo customers, jobs and money records are seeded **only** when `APP_ENV` is `local` or `testing`,
because they carry invented GSTINs and must never reach a live database. On a live server run
`php artisan siam:secure-accounts` to close the seeded sign-ins (see the runbook).

### Sign in

The seeded accounts exist on a local machine only. Their addresses are `admin@`, `finance@` and
`road|sea|air|rail.admin@example.com`, and the password is whatever you put in `SEED_DEMO_PASSWORD` in `.env` (leave it empty and each account gets a random password, printed once when seeding)
for local use. **Do not use them on a server**: run `siam:secure-accounts`, then create real users on the Users screen.

A user created through the **Users** screen is issued a temporary password and must replace it at first
sign-in; the new password needs 10+ characters with a letter, a number and a symbol. Anyone can reset a forgotten
password by email from the sign-in page, and Admin and Finance can be made to use an authenticator app
(Settings > Security).

### Tests and checks

```bash
php artisan test                  # the whole suite
vendor/bin/pint --test            # code style
vendor/bin/phpstan analyse        # static analysis (Larastan)
php artisan siam:data-check       # readiness of the live data: GSTINs, bank, financial year
```

The suite runs on in-memory SQLite. It pins the detention arithmetic against rows from the client's own transport
record, the GST split against each branch of the Act, the role and operation-type rules the scope makes
acceptance criteria, backups and a real restore, the portal isolation gate, and every screen. CI runs the same three
checks on every change (`.github/workflows/ci.yml`).

---

## What is built

**Foundation**
- Authentication with lockout after 5 failed attempts, forced first-login password change,
  sign-in log and activity log tables
- Roles with a granular module × action permission matrix, plus per-user overrides
- **Operation-type scoping enforced at the query level** — a Road user cannot reach Sea, Air or
  Rail data by URL, filter or export
- Responsive shell: collapsible rail on desktop, drawer on tablet, bottom quick-bar on phones,
  light and dark themes

**Operations**
- Jobs / bookings with a mode-aware form (Road, Sea, Air, Rail) and export/import variants
- Gapless job numbering per entity per financial year, taken under a row lock
- Multi-vehicle per job, including the second registration used for the border leg
- Milestone engine: chains resolved from the job's trade lane, planned vs actual per step,
  amendment history with reasons
- Mobile-first milestone update screen for field and border staff
- Vehicle board with stuck-vehicle ageing
- LR stationery register

**Configuration**
- Trade Lane master — the mechanism that makes opening a new country data entry
- Master-data screens driven from one registry (see Master data in the app for the current list)
- Global reference data: ISO-3166 countries, ISO-4217 currencies, UN/LOCODE ports including
  Petrapole, Benapole, Kalitala, CWC, Raxaul and Jaigaon

**Reporting**
- Transport Record (rebuilds the client's live sheet, CSV export)
- Daily Status Report, Detention Register, Open/Closed Jobs registers

**Money, end to end**
- Detention engine with two independent rate cards (payable to transporter, billable to
  customer) and the margin between them; manual override needs a reason and a Finance approver
- Quotations to customers and rate enquiries to transporters, with versioning, an approval
  workflow and a printable PDF
- **Convert an approved quotation into a job**, carrying the agreed rates through to the cost sheet
- Expenses per charge head with an Operation-enters / Finance-approves split
- Vendor bills with GST, TDS and debit notes, payments, and a payables ageing register
- Cost sheet built from the quotation, approved expenses and detention, giving
  Grand Total (Revenue − Cost) and margin; profitability by customer, lane, mode and month
- **Billing gate**: the five SOP Part 3 originals must be in hand, overridable only with a
  reason by a user who can finalise
- Tax invoices through a pluggable regime driver (`IndiaGST`): CGST+SGST intra-state, IGST
  inter-state, zero-rated exports under LUT, reverse charge; gapless numbering, immutable
  once issued, with credit notes and cancellation
- Receipts allocated across invoices, customer ledger and receivables ageing

**Compliance, documents and audit**
- Sanctions and ITC-HS screening at job confirmation: `blocked` stops the booking,
  `restricted` warns and is overridable with an Admin reason, everything logged
- Credit-limit breach warning on confirmation
- Document upload stored outside the webroot, expiry alerts, bulk ZIP download
- Parking register for Kalitala, CWC and the border yards
- **Audit trail with before/after values** on every financial and status change
- Job file cover sheet matching `EXPORT FILE.doc` / `IMPORT FILE.doc`
- GST output register (GSTR-1 ready, CSV), billing register, milestone TAT and delay analysis

### What is added since the first build

- **Configuration without a developer:** milestone-chain and document-checklist editors, financial years, numbering
  rules, company entities, exchange and parking rates, states, country rule profiles, ITC-HS policy lines, email
  templates and system settings, each on its own screen; ISO countries and currencies are complete, and UN/LOCODE
  ports load per country (`siam:refresh-reference`, `siam:import-locodes`).
- **Loading data:** an Excel/CSV importer for every master, with a per-row error report and a check-only mode.
- **Job functions:** closure checklist, notes, clone, shipper invoices, saved filters, automatic status roll-up,
  credit-days warning, estimated-vs-actual cost, compliance sign-off before customs filing, per-job document
  checklist with percent complete, generated Packing List and Cargo Manifest.
- **Alerts and money:** detention alerts, fleet-paperwork expiry, a live action queue in the bell and on the
  dashboard, detention recovery, transporter performance, profitability by transporter and company, customer debit
  notes, invoice and quotation PDFs, GSTR-3B working summary, credit notes netted in every receivable figure.
- **Mail:** editable, logged, retryable email for quotations (with an opened-tracking link), invoices, password
  resets and the daily status report; queue and schedule run through `schedule:run`.
- **Accounts:** password reset by email, authenticator-app two-step sign-in, optional one-session-per-person,
  idle sign-out, per-user time zones, GSTIN/PAN structure checks.
- **Portals (first version):** a customer login (shipments and tracking, invoices, statement, shared documents) and a
  transporter login (trips, bills), walled off from staff screens and from each other; the isolation is tested.
- **Operations:** nightly verified backups with a restore drill, security headers, CI.

### Not yet built or still open

Customer order requests and support tickets, the transporter's ability to update milestones, WhatsApp/SMS, live
exchange-rate feeds, e-Invoice IRN/QR through a GSP (a separately priced add-on), TCS on customer invoices,
tax-rate versioning by effective date, the shipment-planning board, migration from the legacy system, and the
import of the client's 74 MB transport record. See `../PENDING_WORK.md` for the tracked list and who must decide
each item.
**The GST logic must be signed off by the client's chartered accountant before billing goes
live.** That is a hard gate in the plan, not a formality.

---

## Decisions taken against the scope documents

These came out of checking the scope against the client's source files. Each one needs the
client to confirm.

1. **Detention runs Kalitala entry → unloading, not release → unloading.** Scope `F-DET-02` and
   plan `P3-DET-02` say release. Both blueprint workbooks and the live data say Kalitala, and
   the day count is inclusive of both ends. Verified on ten production rows.
   See `app/Services/Detention/DetentionCalculator.php`.
2. **Detention is two rate cards, not one.** The live sheet keeps separate payable and billable
   slabs with different rates and tracks the margin.
3. **Finance does not get delete rights.** Both `Login Module` sheets grant Finance
   entry/modify. Scope §3.1 grants full delete — that conflicts with the source.
   See `app/Support/PermissionRegistry.php`.
4. **One vendor master with an `is_transporter` flag**, following the client's own
   "Vendor Master › Transporter Yes/No" blueprint, rather than separate vendor and transport
   masters that would duplicate records.
5. **Added to the seeded charge heads:** CO/COO, BND service, SLOT, statistical, penalty and
   fumigation, all of which appear in the live records but not in the scope's list, plus the
   sea/air forwarding heads.
6. **Added Vehicle Master, Project, LEO date/time, and the transhipment vehicle number**, each
   present in the source documents but missing from the scope.

The tracked to-do list, with the decisions each item waits on, is `../PENDING_WORK.md`; what exists is in `../WEBSITE_CHECKLIST.md`.

---

## Layout

```
app/
  Http/Controllers/     one per module; MasterDataController serves every registry master
  Models/               Eloquent models
    Concerns/
      RecordsActivity   the before/after audit trait
  Services/
    Billing/            invoice builder and the five-document gate
    Compliance/         sanctions and ITC-HS screening
    CostSheets/         builds revenue and cost into one sheet
    Detention/          the slab engine
    Jobs/               milestone chain resolution
    Quotations/         versioning, workflow, conversion to a job
    Tax/                pluggable regime drivers; IndiaGst is the only one
  Support/
    PermissionRegistry  the module × action matrix
    MasterRegistry      declarative master-data screens
    Format              Indian digit grouping, status tones
database/
  migrations/           domain migrations (run `php artisan migrate:status`)
  seeders/              access control, reference data, masters, lanes, email templates, demo data (local only)
resources/
  scss/app.scss         theme built on the logo palette
  views/                Blade views, one folder per module (portal/ for the customer and transporter logins)
```
