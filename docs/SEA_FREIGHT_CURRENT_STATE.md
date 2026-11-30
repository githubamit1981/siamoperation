# Sea Freight: What Is Already Built

Example Logistics Operations & CRM, `crm/` (Laravel 12). Checked against the code on 9 Nov 2026.

This is the starting point for the freight forwarding work in [FREIGHT_FORWARDING_PLAN.md](FREIGHT_FORWARDING_PLAN.md). Everything below exists in the code today. "Not built" items were searched for and not found.

---

## 1. The sea job

A sea shipment is a **job** with mode **By Sea** and direction **Export** or **Import** (Jobs → New job).

| Area | What the job holds |
|---|---|
| Numbering | Own gapless series per company, year, mode and direction, e.g. `SLSE2627/0001` (sea export), `SLSI2627/0001` (sea import) |
| Parties | Customer, consignee, bill-to customer, project, supplier, agent, co-loader, transporter, **shipping line** (a vendor) |
| Route | Loading point, **port of loading**, **port of discharge**, place of delivery, transhipment point (+ "has transhipment"), trade lane |
| Carriage | Carrier name, **vessel**, **voyage**, ETD, ETA, cut-off date |
| Bills | House B/L no. and date (`hbl_awb_cn_no`), master B/L no. (stored in `mawb_no`), B/L type and status |
| Container | Container no. and type on the job (e.g. 20GP, 40HC), plus one **unit** per container (see §3) |
| Cargo | Cargo, item details, HSN/SAC, gross/net weight, packages, packing type, volume, incoterm |
| Special cargo | Dangerous goods (IMO class, UN no.), reefer (temperature), fumigation / phyto / certificate of origin needed |
| Commercial | Invoice value, FOB value, currency and rate, LC no. and date, PO no., bank CN |
| Customs | Shipping bill no. and date, bill of entry no. and date, LEO date and time, export date |
| Control | Status (Draft → Confirmed → In Transit → Under Clearance → Delivered → Docs Pending → Billing Pending → Billed → Closed), credit override, compliance sign-off, closing checklist |

## 2. Export: from booking to sailing

**Export stages panel** on the job:
- forwarding note
- CFS / port gate-in
- stuffing
- **VGM** (number, weight, date)
- LEO
- **shipped on board**

Each stage takes its date from the job, or from the container's milestone if the job field is empty.

**Cut-off alerts** on the dashboard:
- *past the cut-off without the cargo gated in or shipped*
- *cut-off within 2 days and the cargo not yet gated in*

**Sea export milestones**:
1. Carrier booking confirmed
2. Empty container pickup
3. Stuffing / loading completed
4. CFS / port gate-in
5. Customs clearance (LEO)
6. Shipped on board (records the B/L no.)
7. Vessel sailed
8. Arrival at port of discharge
9. Delivered at destination

Starter trade lanes: India → Sri Lanka, Singapore and Netherlands.

## 3. Containers (units)

Each container is a **unit** on the job's Units tab. Units can be added in bulk. Each unit has:
- container no. (`unit_ref`), type and size, seal no.
- weight and packages
- **equipment out** (empty picked up / container left) and **equipment in** (returned) dates, and the depot
- its own milestones, status and proof of delivery

## 4. Import: from arrival to delivery

**Import clearance panel** on the job:
- IGM no. and date, discharge date
- bill of entry, **duty amount** and paid date. "Book duty" posts the duty as a pass-through cost
- examination date, **out of charge**, delivery order no. and date
- CFS name, CFS in and out dates

**Port demurrage clock**: free days from discharge (discharge day is day one), then a daily rate per container. Free days come from the **Port free time** master unless typed on the job. Dashboard alerts: *demurrage running*, *free time ending within 2 days*.

**Sea import milestones**:
1. Vessel sailed from origin
2. Vessel arrived at port
3. Delivery order received
4. Bill of entry filed
5. Customs clearance (OOC)
6. Port / CFS gate-out
7. Delivered to consignee
8. Empty container returned

## 5. Container detention (shipping line equipment)

- Free days and a daily rate per container, from the **shipping line's rule** or typed on the job (Equipment terms).
- Counted from the day the container left until it came back.
- Dashboard alerts: *containers out past free days* and *to be returned within 2 days*.
- **Detention recovery** report.

## 6. Bill of lading life cycle

- **Types**: original set, telex / express release, sea waybill.
- **Steps**: not issued → issued → released → surrendered. "Surrendered" applies to originals only.
- A release can be **held until the job's invoices are paid**. Someone with invoice Finalise rights can override it with a written reason.
- Dashboard alerts: *import landed with B/L not surrendered*, *bill issued 3+ days ago and not released*.

## 7. Master shipments (consolidation)

**Master [Sea/Air/Rail]** in the menu creates a master with:
- master no.
- carrier, vessel, voyage
- port of loading and port of discharge
- ETD, ETA, cut-off
- status

House jobs of the same mode are **attached** to it. The master's carrier, vessel, voyage, ports and dates **flow down** to every house job; a blank master field never wipes a job's own value.

## 8. Multimodal legs

**Add leg** creates a linked job in another mode, e.g. road to the port, then sea. The leg copies the customer, parties and cargo, but has its own ports, dates and units.

## 9. Documents

Generated from the job (view and PDF):
- **B/L draft**
- **shipping instruction**
- **packing list**
- **cargo declaration**
- **delivery order**
- AWB draft (air)

Other document features:
- Job documents tab: upload, a checklist of required documents, download all, requests to the customer through the portal.
- Billing gate: invoicing waits until the required documents are in.
- Expiring documents alert.

## 10. Rates, quoting and money

| Area | Built |
|---|---|
| **Freight rates** master | Per mode, vendor, lane, origin and destination port, basis, currency, buy and sell rate, surcharge buy/sell (+ note), minimum charge, transit days, validity |
| **Quotations** | Converts to a job. Quotation lines carry the rates |
| **Cost and sell** on the job | Cost sheet, cost estimate, expenses, sell rate changes with reasons, extra charges, loss-billing approval |
| **Billing** | Tax invoices with categories (GST process, SAC), proforma, credit notes, e-invoice reference, job statement |
| **Vendor bills** | For shipping line, CFS and transporter bills |
| **Duty estimate** | Duty rates master, estimate applied to the job |
| **Insurance, licences** | Cargo insurance; Advance Authorisation / EPCG licence tracking |
| **Export realisation** | Export proceeds due and received (BRC) |
| **Agent ledger** | Running ledger per overseas agent |

## 11. Alerts, emails and portal

- **Consignee pre-alert** email: sent when the job is confirmed, in transit or under clearance.
- Delay alerts and the daily status report (DSR).
- **Customer portal**: shipment tracking, documents, queries, invoices and disputes.

---

## 12. Not built yet (searched for in code; not found)

| Missing | Why it matters for forwarding |
|---|---|
| **Carrier booking record** (booking / SO no., booking date, equipment requested, booking validity) | Every forwarding shipment starts with the carrier booking. Today only the milestone "Carrier booking confirmed" exists |
| **Separate cut-offs** (SI / documentation, VGM, gate / CY) | Carriers give 3–4 cut-offs. The job has only one `cut_off_on` |
| **FCL / LCL load type** | Changes the whole flow: LCL needs CBM per house, CFS consolidation and cost sharing |
| **House B/L numbering** | The house B/L no. is typed by hand. There's no series, and duplicates aren't stopped |
| **Freight terms for sea** (prepaid / collect) | Exists only on road LRs. Sea needs it on the house B/L and for agent settlement |
| **Arrival notice** to the import consignee | No document or email |
| **Pre-alert to the overseas agent** | Only the consignee pre-alert exists |
| **Per-shipment agent settlement** (profit share, debit/credit note to agent in USD) | The agent ledger exists, but there's no shipment-level agent P&L |
| **LCL cost allocation** inside a master | Masters group house jobs but don't split the master's freight between them |
| **Final (non-draft) house B/L print** | Only a B/L *draft* is generated |
| **Vessel schedule** | ETD and ETA are typed per job or master |
| **Container tracking with the carrier** | Not connected to any carrier or port system |
