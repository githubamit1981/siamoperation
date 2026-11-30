# Dashboard: payments to make, by job

## Why
Admin wants one place on the dashboard to see everything still owed to vendors, job by job, and to approve and pay it
there without opening each bill or LR.

## Goals
- A "Payments to make" section on the dashboard, grouped by job.
- Each job group: header with job no (link to the job's Cost and Sell tab), customer, operation type, route
  (loading → delivery point), and the total still owed on the job.
- Under each job, two kinds of rows:
  1. **Vendor bills** still open (draft, submitted, approved, part paid, with a balance) — the existing rows from
     `vendor-payments/_rows` with their Approve / Pay / TDS actions.
  2. **LR dues** — per truck: the transporter's advance still to pay, and the trip balance still to pay.
- Pay an LR due inline: amount, date, mode, reference. It records a `VendorPayment` for the transporter, stamps the
  LR (advance paid + date, or balance paid on), recalculates the trip money, and sends the usual vendor payment mail.
- Dashboard shows the 10 most urgent jobs; "See all" opens a full page with the same grouped list, filterable by
  vendor and by show: all / waiting approval / approved, to pay / overdue / LR dues.

## Non-goals
- Changing how a vendor bill's payable is worked out (it does not subtract an advance already paid on the LR). Out of
  scope; the advance is shown next to the bill so Admin pays the right net.
- Customer receivables, agent ledger, detention, parking.
- Partial payment of an LR balance (the LR stores only a "balance paid on" date, not an amount).

## Anti-goals
- Paying the same truck's freight twice: once on the LR and again on the transporter's bill.
- Slowing the dashboard: the list is read live but limited to 10 jobs.

## Approaches
- **A (chosen):** grouped list on the dashboard + full page; paying an LR due records a real `VendorPayment`
  (mode, reference, mail, shows in the payments register) and stamps the LR.
- B: same list, but paying an LR due only fills the LR's paid amount/date — no payment trail, no mail. Rejected.
- C: auto-create a vendor bill for each LR due. Rejected: advances are paid before the trip, long before any bill.

## Rules
- **No double counting:** an LR whose trip freight expense is already on a vendor bill (`vendor_bill_id` set) shows
  no balance row; the bill carries it. Its advance row still shows if the advance is unpaid.
- **Advance due:** `trip_freight` set, `advance_payable > 0`, `advance_paid` empty or 0. Amount editable (defaults
  to `advance_payable`).
- **Balance due:** `trip_freight` set, `balance_payable > 0`, `balance_paid_on` empty, freight not on a vendor bill.
  While an advance is due and unpaid, the balance row shows "pay the advance first" and has no Pay button (so the two
  never add up to more than the freight). Balance is paid in full only (amount fixed).
- **LR scope:** only LRs with status `used` and a job, within jobs the user may see (`JobScope` / `visibleTo`).
- **Order:** jobs with anything overdue first, then by the earliest due date among their items, then oldest.
  LR dues count as due from the LR date.
- **No approval step for LR dues:** Admin paying is the decision. The freight expense's approval status is shown as
  information.

## Permissions (my calls)
- Section and full page: `vendor_payments.view` (plus `vendor_bills.view` for the bill rows).
- Pay buttons (bills and LR dues): `vendor_payments.create`. Approve: `vendor_bills.approve`, as today.

## Data change (my call)
- `vendor_payments`: add nullable `lr_register_id` (FK) and `lr_part` (`advance` | `balance`) so an LR payment is
  traceable and a second payment for the same part is refused. LR payments are saved with `is_advance = true` (not
  allocated to a bill), remarks "LR <no> advance|balance, job <job no>".

## Left to the builder
- Exact service/class names (e.g. `App\Services\Payables\JobPayables`), route name for the full page and the LR pay
  endpoint, view partial split, tests.
