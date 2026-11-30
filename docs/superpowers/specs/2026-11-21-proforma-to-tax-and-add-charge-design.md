# Proforma: change to tax invoice, and add charges

## Why
A PI is raised first; the final bill is the same charges as a tax invoice. Today the final invoice is re-made by hand,
and a PI's charges can't be extended. The user wants to (1) turn a draft PI straight into the tax invoice and
(2) add charges to a PI (draft or issued) so they get billed.

## 1. Change a draft PI to a tax invoice
- Button "Change to tax invoice" on a **draft** proforma only (`invoices.create`). An issued PI keeps its PI number.
- Refused, with the reason, when: a charge on it is already on another tax invoice; the job is loss-making without
  Admin's approval (`LossApproval::assertCanBill`); the billing gate (originals) fails, unless the user may override it
  (`invoices.finalise`, as on the create screen).
- Otherwise `type` becomes `tax`; lines, tax and customer stay. The number comes at Issue from the bill type's series.

## 2. Add a charge to a PI
- Form on the PI's page (draft or issued, not cancelled), **Admin only** (changing the sell is Admin's today).
- Fields: charge head, description, quantity, rate, reason.
- Adds the charge to the job's cost sheet as an extra sell charge (`JobSell::addExtra`, reason kept), then adds an
  invoice line built from that cost sheet line with the PI's own tax context and bill type rules, and recalculates.
- Issued PI: the earlier version is kept as an `InvoiceRevision` (Edit history) with the reason.
- Blocked: cost sheet locked (existing rule), PI cancelled, not a proforma, no job.
- Tax invoices are out of scope (debit notes).

## Approaches
- Chosen: flip the draft's type (no number wasted, since drafts have none) and build added lines from cost sheet lines,
  so "already billed" tracking and margin keep working.
- Rejected: copy the PI into a new tax invoice (leaves a duplicate draft); PI-only lines with no cost sheet line (would
  bill charges the job's sell and margin never see, and can't be tracked as billed).
