# Proforma to Tax Invoice and Add Charge Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Change a draft PI to a tax invoice draft, and let Admin add charges to a draft or issued PI.

**Architecture:** `InvoiceBuilder` gains `proformaToTax()` and `addCostSheetLine()` (sharing a line-building helper
with `draftFromJob`); a small `ProformaCharges` service adds the sell charge (via `JobSell::addExtra`) plus the PI
line and keeps a revision on issued PIs; `ProformaController` exposes both; the invoice page gets the button and form.

**Tech Stack:** Laravel 12, Blade, PHPUnit (SQLite, seeded).

**Spec:** `docs/superpowers/specs/2026-11-21-proforma-to-tax-and-add-charge-design.md`

## Global Constraints
- Routes inside the `can:invoices.view` group: `POST invoices/{invoice}/to-tax` (`invoices.to-tax`), `POST invoices/{invoice}/charges` (`invoices.add-charge`).
- To-tax: `invoices.create`; add charge: `invoices.create` + Admin.
- No commits unless the user asks.

## Review Focus
1. Charge already on an issued tax invoice → to-tax refused, PI unchanged (`test_refused_when_a_charge_is_already_billed`).
2. Issued PI → to-tax refused (`test_an_issued_proforma_cannot_change`).
3. Charge added to PI then PI converted and issued → that cost sheet line counts as billed (`test_an_added_charge_is_billed_once`).
4. Non-admin add charge → 403 (`test_only_admin_adds_charges`).
5. Add charge on a tax invoice → refused (`test_no_charges_added_to_a_tax_invoice`).

### Task 1: Builder + service + controller + view
**Files:** Modify `app/Services/Billing/InvoiceBuilder.php`, `routes/web.php`, `resources/views/invoices/show.blade.php`;
Create `app/Services/Billing/ProformaCharges.php`, `app/Http/Controllers/ProformaController.php`,
`tests/Feature/ProformaToTaxTest.php`.

- [ ] Write the tests above plus `test_a_draft_proforma_becomes_a_tax_invoice_draft` (type tax, same lines; issued
  number not `PI…`), `test_admin_adds_a_charge_to_a_draft_proforma` (cost sheet manual line 1,000 + JobSellChange with
  reason; PI line basic 1,000 at the bill type's GST; totals up), `test_adding_to_an_issued_proforma_keeps_the_old_version`
  (one revision, total up).
- [ ] Run `php artisan test --filter=ProformaToTaxTest` → FAIL.
- [ ] Implement; run → PASS; then `--filter="InvoiceTypesTest|BillingChainTest|ProformaToTaxTest"` → PASS.
