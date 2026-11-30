ate # Freight Forwarding: Plan and Process

Example Logistics Operations & CRM, `crm/`. Draft plan, 9 Nov 2026.

This builds on what already exists for sea, listed in [SEA_FREIGHT_CURRENT_STATE.md](SEA_FREIGHT_CURRENT_STATE.md). The aim is to run a forwarding shipment **end to end in one job**: quote, carrier booking, documents, sailing, arrival, delivery, and settlement with the customer, the shipping line and the overseas agent. Nothing should live in Excel or email alone.

Scope is **sea first (FCL and LCL)**. Air uses the same steps with AWB in place of B/L, and is added after sea is proven.

---

## 1. The process: sea export (we are the origin forwarder)

`✅` = built today · `🔧` = exists, needs extending · `🆕` = to build

| # | Step | Who | What happens in the system | |
|---|---|---|---|---|
| 1 | **Enquiry and quote** | Sales | Quotation from the freight rates master: ocean freight per container or per CBM, surcharges, local charges. Sent to the customer | ✅ / 🔧 surcharge lines (THC, BAF, BL fee…) as named charges |
| 2 | **Quote accepted → job** | Sales / Ops | Quotation converts to a sea export job with buy and sell carried over | ✅ |
| 3 | **Carrier booking** | Ops | Booking with the shipping line: booking / SO no., equipment (e.g. 2 × 40HC), vessel, voyage, **SI cut-off, VGM cut-off, gate cut-off**, booking validity, empty pickup depot | 🆕 |
| 4 | **Booking confirmation to customer** | Ops | Email and PDF with booking no., vessel, ETD and all cut-offs | 🆕 |
| 5 | **Empty pickup and stuffing** | Ops / Transport | Containers added as units: container no., seal no., equipment-out date. Road leg if we truck it | ✅ |
| 6 | **Gate-in, VGM** | Ops | Export stages: gate-in, VGM no./weight. Alerts as each cut-off nears | ✅ / 🔧 one alert per cut-off |
| 7 | **Customs (shipping bill, LEO)** | CHA / Ops | SB no. and date, LEO | ✅ |
| 8 | **Shipping instruction to carrier** | Docs | Shipping instruction PDF from the job, before the SI cut-off | ✅ / 🔧 date-stamped "SI sent" |
| 9 | **House B/L** | Docs | HBL number from a series, draft approved by the customer, **final HBL print**. Freight terms prepaid / collect | 🔧 draft exists · 🆕 series, final print, freight terms |
| 10 | **Master B/L from carrier** | Docs | MBL no., type (original / telex / seaway), linked to the HBL | ✅ / 🔧 proper MBL field |
| 11 | **Sailed** | Ops | Shipped on board / vessel sailed milestone. Customer told | ✅ |
| 12 | **Pre-alert to destination agent** | Docs | Email to the overseas agent: HBL, MBL, invoice, packing list, container list, ETA | 🆕 |
| 13 | **Billing** | Accounts | Customer invoice (freight and local charges). Shipping line and CFS bills as vendor bills | ✅ |
| 14 | **B/L release** | Accounts / Docs | HBL released once the customer has paid, or overridden with a reason | ✅ |
| 15 | **Agent settlement** | Accounts | Debit or credit note to the agent in USD for collect freight and profit share. Posted to the agent ledger | 🆕 |
| 16 | **Close** | Ops | Job closing checklist, profit on the job statement | ✅ |

## 2. The process: sea import (we are the destination forwarder)

| # | Step | Who | What happens in the system | |
|---|---|---|---|---|
| 1 | **Pre-alert received** | Docs | Job created from the agent's pre-alert: HBL, MBL, vessel, ETA, containers, freight terms | ✅ job · 🔧 quick "from pre-alert" entry |
| 2 | **Arrival notice to consignee** | Docs | Email and PDF: vessel, ETA, containers, charges due (freight collect, DO charges, local charges) | 🆕 |
| 3 | **IGM, discharge** | Ops | IGM no. and date, discharge. Demurrage clock starts | ✅ |
| 4 | **Collect charges and invoice** | Accounts | Invoice to the consignee for collect freight and local charges | ✅ |
| 5 | **B/L surrender and delivery order** | Docs | Original HBL surrendered, or telex. DO issued (DO document exists) once paid | ✅ |
| 6 | **Bill of entry, duty, OOC** | CHA / Ops | BE, duty booked as pass-through, examination, out of charge | ✅ |
| 7 | **CFS out and delivery** | Ops / Transport | CFS out, road leg to the consignee, proof of delivery | ✅ |
| 8 | **Empty return** | Ops | Equipment-in date. Detention counted against the line's free days | ✅ |
| 9 | **Agent settlement** | Accounts | Prepaid-freight share or handling fee to or from the origin agent | 🆕 |
| 10 | **Close** | Ops | Checklist and profit | ✅ |

## 3. LCL consolidation (house jobs under one master)

1. Create a **master shipment** (sea) with the carrier booking for the console container. ✅
2. Attach each customer's house job. Each house job has its own HBL, **CBM, weight and packages**. ✅ attach · 🆕 CBM / weight shown and totalled on the master
3. Master freight and costs are **split between the houses** by CBM (or weight, or equal shares, chosen per master). Each house's cost sheet gets its share automatically. 🆕
4. **Console manifest** PDF: every house in the container, with HBL, shipper, consignee, packages, CBM and weight. 🆕
5. Vessel, dates and the MBL flow down to every house job, as today. ✅

---

## 4. Build plan, in phases

Each phase can be released and used on its own.

### Phase 1: Booking and B/L basics (start here)
- **Load type** on the sea job: FCL / LCL. It shows or hides the LCL fields.
- **Carrier booking** panel on the job:
  - booking / SO no., booking date, booking validity
  - equipment requested (type × count)
  - empty pickup depot
  - **SI cut-off, VGM cut-off, gate cut-off** (the existing single cut-off becomes the gate cut-off)
- **Dashboard alerts** per cut-off: SI not sent, VGM not filed, cargo not gated in.
- **Freight terms** (prepaid / collect) on sea jobs.
- **House B/L number series** per company and year, issued on demand, with no duplicates.
- **MBL** gets its own field. Existing `mawb_no` values on sea jobs are moved across.
- **Database:** new columns on `jobs`. No change to existing data apart from the MBL move.

### Phase 2: Customer and agent documents
- **Booking confirmation** PDF and email to the customer.
- **Final house B/L** print (from the draft, after approval), with freight terms and "number of originals".
- **Arrival notice** PDF and email to the import consignee, with charges due.
- **Pre-alert to the overseas agent**: email with the HBL, MBL, invoice, packing list and container list attached.
- Every send is recorded in the email log and on the job, using the existing mail templates.

### Phase 3: LCL consolidation
- CBM, weight and packages per house, with totals on the master.
- **Cost split** of the master's freight and costs to the houses (CBM / weight / equal), written into each house's cost sheet.
- **Console manifest** PDF.

### Phase 4: Agent settlement
- Per job: what is **due to or from the overseas agent**: collect freight, profit share %, handling fee, in the agent's currency.
- **Debit / credit note to the agent** (USD, with the INR value at the job's rate), posted to the existing **agent ledger**.
- Agent statement and outstanding report.

### Phase 5: Rates to booking
- Named surcharges on freight rates and quotations: THC, BAF, CAF, BL fee, seal, DO fee…
- Rate validity check when quoting. Expired rates are flagged.
- Buy and sell flow from quote → job → cost sheet without retyping.

### Phase 6: Visibility
- **Sea board**: open sea jobs by vessel and ETA, cut-offs due today and this week, B/Ls waiting release.
- Reports: shipments by shipping line, lane and agent; TEUs per month; profit per TEU.
- (Later, optional) container tracking from a carrier or tracking provider.

---

## 5. Decisions

Answered 9 Nov 2026:
1. **Who issues house B/Ls?** Each company entity, with its own HBL series.
3. **LCL**: yes, we run our own console containers (master + houses). Phase 3 is needed in full.
4. **Agent settlement**: both, profit share and handling fee.

Defaults used until told otherwise:
2. **HBL number format**: company prefix + `HBL` + year + running number, e.g. `SLHBL2627/0001` (Example Logistics) and `SIHBL2627/0001` (the SI company). A new series every financial year. A number typed by hand is still accepted.
4a. The profit share % and handling fee are set **per agent** in the Agents master, in the agent's currency (USD by default). This is part of Phase 4.
5. **Booking confirmation and arrival notice**: sent only when the user clicks "Send", never automatically.
6. **Air**: after sea is proven.

## Phase 1 status: built (9 Nov 2026), waiting for upload

- **Carrier booking** panel on every sea job (job page, above Export stages): load type, freight terms, booking / SO no., booked on, valid until (flagged "Expired" if passed before sailing), equipment, empty pickup depot, master B/L no.
- **Three cut-offs** on sea exports: SI, VGM, and gate / CY (the existing cut-off date). Each shows days left, or "done" once its step is done (SI sent / VGM filed / gated in); all clear once shipped.
- **Dashboard alerts**: SI cut-off and VGM cut-off, within 2 days or passed.
- **Export stages** gain "Shipping instruction sent".
- **House B/L no**: "Issue house B/L no" button, from the job's company and financial year series. Duplicates are refused on sea exports (an import's house B/L is the overseas agent's, so it is not checked).
- **Load type** and **freight terms** are also on the job form (Sea block) and the Details tab. The **B/L draft** prints the real booking no. (it wrongly printed the first container no. before), freight terms and load.
- **MBL**: kept in the existing master no. field (`mawb_no`), which master shipments already fill. No data moved.
- Database: one migration, `2026_11_09_000100_add_sea_booking_to_jobs` (new columns on `jobs` only).

---

## 6. How each phase is delivered

1. Agree the phase's screens and fields (short review on this document).
2. Build on the local copy, with tests for every rule (numbering, cut-off alerts, cost split…).
3. Check it in the browser and with screenshots.
4. Hand over the file list and the `php artisan migrate --force` / `optimize:clear` steps for the live server.
5. Check the live server log after the upload.
