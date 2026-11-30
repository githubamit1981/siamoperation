# Dashboard Payments by Job Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A "Payments to make" list on the dashboard (and a full page), grouped by job, where Admin approves and pays open vendor bills and pays transporter LR advances/balances.

**Architecture:** One service (`JobPayables`) gathers open vendor bills (reusing `VendorPayables::open()`) and LR dues, groups them by job and orders the groups. A new controller pays an LR due by recording a `VendorPayment` and stamping the LR. One Blade partial renders the groups; the dashboard shows 10 groups, the full page paginates them.

**Tech Stack:** Laravel 12, PHP 8, Blade + Bootstrap 5, PHPUnit feature tests on in-memory SQLite (`$this->seed()` in setUp, admin = `admin@example.com`).

**Spec:** `docs/superpowers/specs/2026-11-21-dashboard-payments-by-job-design.md`

All paths below are relative to `crm/`. Run tests from `crm/` with `php artisan test --filter=<Name>`.

## Global Constraints

- Bills not on a job are out of this list (`JobScope::apply` drops `job_id` null); they stay on the Pay Vendors page.
- LR dues come only from `lr_registers` with `status = 'used'`, a `job_id`, and `trip_freight` not null.
- No LR balance row when the LR's freight expense (`ExpenseEntry` with `lr_register_id` = LR, `lr_charge = 'trip_freight'`) has `vendor_bill_id` set.
- Advance due: `advance_payable > 0` and `(advance_paid is null or 0)`. Balance due: `balance_payable > 0`, `balance_paid_on` null.
- While the advance is due, the balance row is blocked with the text `Pay the advance first` and has no Pay button; the server refuses it too.
- LR balance is paid in full only (amount = `balance_payable`).
- Permissions: list needs `vendor_payments.view`; Pay buttons (bills and LR) need `vendor_payments.create`; Approve needs `vendor_bills.approve` (existing).
- Dashboard shows at most 10 job groups; full page shows 20 per page.
- Copy: dashboard section title `Payments to make`; full page title `Payments by job`; the dashboard's link `See all`.
- Do not commit unless the user asks.

## Review Focus

1. Truck freight already on the transporter's vendor bill → no LR balance row (Task 1 test `test_lr_balance_hidden_when_freight_is_on_a_vendor_bill`).
2. Pay LR due submitted twice (double click / refresh) → second refused, exactly one `VendorPayment` (Task 2 test `test_the_same_lr_part_cannot_be_paid_twice`).
3. Balance posted while the advance is unpaid (crafted request) → refused, LR unchanged (Task 2 test `test_balance_is_refused_while_the_advance_is_due`).
4. LR with no transporter → error `Set the transporter on the LR first.`, no payment (Task 2 test `test_lr_without_transporter_cannot_be_paid`).
5. Finance user without `vendor_payments.create` sees the list but no Pay buttons; Operation user without `vendor_payments.view` sees no section (Task 3 test `test_pay_buttons_follow_permissions`).

---

### Task 1: JobPayables service

**Files:**
- Create: `app/Services/Payables/JobPayables.php`
- Test: `tests/Feature/JobPayablesTest.php`

**Interfaces:**
- Consumes: `VendorPayables::open(string $show = '', ?int $vendorId = null): Builder`, `VendorPayables::overdue(VendorBill): bool`, `JobScope::apply($query, ?User, 'job_id')`.
- Produces:
  - `JobPayables::SHOWS = ['', 'approval', 'pay', 'overdue', 'lr']`
  - `JobPayables::groups(User $user, string $show = '', ?int $vendorId = null): Collection` — each item an array:
    `['job' => Job (with customer, loadingPoint, deliveryPoint), 'bills' => Collection<VendorBill>, 'lr_dues' => Collection<array>, 'bill_advances' => array<int billId, float>, 'owed' => float, 'overdue' => bool, 'first_due' => ?Carbon]`
  - LR due item: `['lr' => LrRegister (with transporter, freightExpense), 'part' => 'advance'|'balance', 'amount' => float, 'due_on' => Carbon (lr_date), 'blocked' => ?string]`
  - `JobPayables::lrDues(User $user, ?int $vendorId = null): Collection` (flat list of LR due items, used by `groups`).

- [ ] **Step 1: Write the failing tests** in `tests/Feature/JobPayablesTest.php` (setUp like `VendorPaymentsTest`: seed, admin, `Job::firstOrFail()`, a transporter `Vendor`; LRs via `LrRegister::create([... 'status' => 'used', 'job_id' => ..., 'transporter_id' => ..., 'lr_date' => ..., 'trip_freight' => 10000, 'advance_percent' => 80])` then `recalculateTripMoney(); save()`; bills via `VendorBill::create` with `job_id`, `status`, `payable_amount`, `due_date`):
  - `test_bills_and_lr_dues_are_grouped_under_their_job` — one bill + one LR on the same job → one group, `bills` count 1, `lr_dues` has an `advance` item with amount = `advance_payable` and a `balance` item with `blocked === 'Pay the advance first'`; `owed` = bill balance + advance + balance.
  - `test_balance_is_payable_once_the_advance_is_paid` — set `advance_paid = advance_payable`, recalc → only a `balance` item, `blocked` null, amount = `balance_payable`.
  - `test_lr_balance_hidden_when_freight_is_on_a_vendor_bill` — freight expense `vendor_bill_id` set → no `balance` item; with advance unpaid the `advance` item stays.
  - `test_paid_and_unused_lrs_are_not_listed` — `balance_paid_on` set → nothing; `status = 'issued'` → nothing.
  - `test_overdue_jobs_come_first_then_earliest_due` — job A bill due tomorrow, job B bill due yesterday, job C LR dated 5 days ago → order B, C, A.
  - `test_filters` — `show='lr'` returns only groups with LR dues and empty `bills`; `show='approval'` has no LR dues; `vendorId` keeps only that vendor's bills and that transporter's LRs.
  - `test_bill_advances_show_lr_advance_already_paid` — bill linked to the LR's freight expense, LR `advance_paid = 7800` → `bill_advances[$bill->id] == 7800`.

- [ ] **Step 2: Run** `php artisan test --filter=JobPayablesTest` — expected FAIL (class not found).

- [ ] **Step 3: Implement `JobPayables`.** Bills: `VendorPayables::open($billShow, $vendorId)` scoped with `JobScope::apply`, where `$billShow` maps `'lr'` → skip bills entirely, others pass through. LR dues: skipped for `show` in `['approval', 'overdue']`. Group in PHP by `job_id`, load jobs in one query (`Job::with(['customer:id,name', 'loadingPoint:id,name', 'deliveryPoint:id,name'])`). `overdue` = any bill `VendorPayables::overdue`. `first_due` = min of bill `due_date` and LR `due_on`. Sort: `overdue` desc, `first_due` asc (nulls last), job id asc. `bill_advances` = sum of `advance_paid` over LRs whose freight expense has `vendor_bill_id` = bill, only keys with > 0.

- [ ] **Step 4: Run** `php artisan test --filter=JobPayablesTest` — expected PASS.

---

### Task 2: Pay an LR due

**Files:**
- Create: `database/migrations/2026_11_21_000100_add_lr_link_to_vendor_payments.php`
- Create: `app/Http/Controllers/LrDuePaymentController.php`
- Modify: `app/Models/VendorPayment.php` (fillable + `lrRegister(): BelongsTo`)
- Modify: `routes/web.php` (inside the `can:vendor_bills.view` group near line 599)
- Test: `tests/Feature/LrDuePaymentTest.php`

**Interfaces:**
- Consumes: Task 1's due rules (re-check them on the locked LR; do not trust the form).
- Produces: route `POST /lr-dues/{lr}/pay` named `lr-dues.pay` (`whereNumber('lr')`), fields `part` (`advance|balance`), `amount`, `payment_date`, `mode` (nullable, max 30), `reference_no` (nullable, max 60), `back` (nullable URL). Columns `vendor_payments.lr_register_id` (nullable FK, `nullOnDelete`) and `vendor_payments.lr_part` (nullable string 10), unique index on (`lr_register_id`, `lr_part`).

- [ ] **Step 1: Write the failing tests** in `tests/Feature/LrDuePaymentTest.php`:
  - `test_paying_the_advance_records_a_payment_and_stamps_the_lr` — post `part=advance, amount=7800` → one `VendorPayment` with `vendor_id` = transporter, `amount` 7800, `is_advance` true, `lr_register_id`, `lr_part='advance'`, remarks `LR {lr_no} advance, job {job_no}`; LR `advance_paid` 7800, `advance_paid_on` = payment date, `balance_payable` recalculated; session `success`.
  - `test_paying_the_balance_pays_it_in_full` — advance paid first; post `part=balance, amount=1` → payment amount equals the LR's `balance_payable` (posted amount ignored), LR `balance_paid_on` set.
  - `test_balance_is_refused_while_the_advance_is_due` — session `error` contains `Pay the advance first`; no payment; LR unchanged.
  - `test_the_same_lr_part_cannot_be_paid_twice` — second identical post → session `error`; `VendorPayment::count()` unchanged.
  - `test_lr_without_transporter_cannot_be_paid` — error `Set the transporter on the LR first.`
  - `test_advance_cannot_exceed_freight_less_tds` — amount above `trip_freight - tds_amount` → validation error on `amount`.
  - `test_balance_refused_when_freight_is_on_a_vendor_bill` — session `error`.
  - `test_needs_create_permission` — Finance user without `vendor_payments.create` (revoke it on the role) → 403.

- [ ] **Step 2: Run** `php artisan test --filter=LrDuePaymentTest` — expected FAIL (404 route).

- [ ] **Step 3: Migration, model, route, controller.** `LrDuePaymentController::store(Request $request, LrRegister $lr): RedirectResponse` — `authorize('vendor_payments.create')`; 404 unless the LR is inside `JobScope::apply` for the user; validate; in `DB::transaction` lock the LR, re-check the rule for `part`, refuse if a `VendorPayment` with this `lr_register_id` + `lr_part` exists, create the payment (number via `NumberSequence::nextFor('vendor_payment', null, null, null, ['prefix' => 'VP', 'padding' => 5, 'format' => '{PREFIX}/{SEQ}'])`, currency INR, `created_by`), stamp the LR, `recalculateTripMoney()`, save. After commit: `app(JobMailer::class)->vendorPaid($payment->fresh())`. Redirect to `back` only when it starts with `route('dashboard')` or `route('payables.by-job')`, else `back()`; success text `Payment {payment_no} recorded for LR {lr_no}.`

- [ ] **Step 4: Run** `php artisan test --filter=LrDuePaymentTest` — expected PASS. Then `php artisan test --filter=VendorPaymentsTest` — still PASS.

---

### Task 3: The list on the dashboard and the full page

**Files:**
- Create: `resources/views/payables/_by-job.blade.php` (the groups; params `$groups`, `$payables` (VendorPayables), `$back` URL)
- Create: `resources/views/payables/by-job.blade.php` (full page: filters `show` + `vendor_id`, paginated groups)
- Create: `resources/views/dashboard/payments.blade.php` (card with the partial + `See all` link)
- Modify: `resources/views/vendor-payments/_rows.blade.php` (optional `$advances` array: under Net to pay, `₹ X advance already paid on LR`)
- Modify: `app/Http/Controllers/VendorBillController.php` (add `byJob(Request): View`)
- Modify: `routes/web.php` (`GET /payments-by-job` named `payables.by-job`, middleware `can:vendor_payments.view`)
- Modify: `app/Http/Controllers/DashboardController.php` (`'paymentsByJob' => $user->hasPermission('vendor_payments.view') ? app(JobPayables::class)->groups($user)->take(10) : null`)
- Modify: `resources/views/dashboard.blade.php` (new section after "Do now", before "Key numbers", only when `$paymentsByJob !== null`)
- Modify: `resources/views/partials/sidebar.blade.php` (entry `Payments by job` under Pay Vendors, `can` = `vendor_payments.view`)
- Test: `tests/Feature/PaymentsByJobPageTest.php`

**Interfaces:**
- Consumes: `JobPayables::groups()` (Task 1), route `lr-dues.pay` (Task 2), `vendor-payments._rows` with `showJob => false`, `backToPayments => $back`, `advances => $group['bill_advances']`.

Group header shows: job no (link to `jobs.show` `#tab-costs`), customer, `operation_type` / `shipment_type` headline, `loadingPoint → deliveryPoint` names when set, `Overdue` badge when `overdue`, and `₹ owed`. LR due row shows: LR no, vehicle no, transporter, `Advance` / `Balance`, LR date, amount, freight expense status badge, `blocked` text, and (with `vendor_payments.create`, not blocked) a Pay button opening an inline collapse form (amount editable for advance, read-only for balance; date default today; mode; reference) posting to `lr-dues.pay` with `back`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/PaymentsByJobPageTest.php`:
  - `test_dashboard_lists_payments_by_job` — admin, one bill + one LR due on a job → `GET /dashboard` sees `Payments to make`, the job no, the bill no, the LR no, and `action="` + `route('lr-dues.pay', $lr)`.
  - `test_full_page_filters_by_show_and_vendor` — `GET /payments-by-job?show=lr` sees LR no, not bill no; `?vendor_id=` another vendor sees neither.
  - `test_pay_buttons_follow_permissions` — Finance user with view but without `vendor_payments.create` sees the job no but not `route('lr-dues.pay', $lr)`; Operation user (no `vendor_payments.view`) dashboard does not see `Payments to make`, and `GET /payments-by-job` → 403.
  - `test_bill_row_shows_advance_paid_on_lr` — sees `advance already paid on LR`.

- [ ] **Step 2: Run** `php artisan test --filter=PaymentsByJobPageTest` — expected FAIL.

- [ ] **Step 3: Build the views, route, controller action, dashboard wiring.** `byJob`: `authorize('vendor_payments.view')`; `show` limited to `JobPayables::SHOWS`; paginate the groups collection with `LengthAwarePaginator` (20 per page, `withQueryString`); vendors filter list = active vendors with an open bill or an unpaid LR. Follow the existing card / `dash-row` / `table-stack` styles from `dashboard/cash.blade.php` and `vendor-payments/index.blade.php`. Empty state: `Nothing to pay.`

- [ ] **Step 4: Run** `php artisan test --filter=PaymentsByJobPageTest` — PASS; then `php artisan test --filter="DashboardAndQueueTest|DashboardByTypeTest|VendorPaymentsTest|JobPayablesTest|LrDuePaymentTest"` — all PASS.

- [ ] **Step 5: Look at it in the browser** (XAMPP, logged in as admin): dashboard section renders, Pay on an LR advance records and returns to the dashboard with the success message.
