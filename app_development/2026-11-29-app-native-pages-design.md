# Example Logistics app: every page looks like a native app

Date: 29 Nov 2026. Follows [2026-11-29-app-look-design.md](2026-11-29-app-look-design.md) (app bars, tabs, sign-in).

## Why

After the app bars, the client tested real pages in the app and found they still look like a website: rows of
small outline buttons wrapping line after line ("Waiting to load 1", "On the road 0"…), big filter forms, wide
tables, action buttons scattered in page headers. They want every page in the app to look and feel like a native
app, in the style of Porter. Approved in conversation ("yes") on 29 Nov.

## Goals (inside the app only)

1. **Page actions:** the page's main action ("New job", "New quotation") becomes a round floating **+** button above
   the tab bar; the other header actions (Excel, Email, Actions…) move into a **⋮** menu in the top bar (a sheet).
2. **Chips:** a group of small buttons with counts becomes one horizontally swipeable row of compact chips.
3. **Filters:** a GET filter form becomes a search field plus a **Filter** button (with the number of active
   filters) that slides the full form up as a sheet.
4. **Lists:** data tables become stacked cards (each cell labelled from its column heading); a row with a link opens
   on tap; nothing scrolls sideways.
5. **Forms:** the Save / Create buttons of a long form stick to the bottom, above the tab bar.
6. **Tabs:** tab rows (job page tabs, nav-tabs) become one swipeable segmented row.

## Non-goals / constraints

- No change in a normal browser: the transforms run only in `app-bridge.js` (loaded only in the app) and the styles
  sit under `body.in-app`.
- No change to the 244 page files' meaning or permissions: the script rearranges what the server already rendered.
- A transform that does not recognise a page's markup leaves it alone (never break a page to restyle it).
- Pages can opt out: `data-no-app` on an element skips it (for any page that needs its table or form as is).

## Approaches

1. **One script + shared styles that recognise the common pieces (chosen).** Covers all pages at once; each piece
   is a small, separately tested function.
2. Rewrite each page's Blade for the app. Most control, but 244 files and two versions of each page to maintain.
   Rejected.
3. Styles only. Cannot move buttons into a FAB / menu or build the filter sheet. Rejected.

## How the pieces are recognised

- Page actions: the last child of `.page-head` holding `.btn` / `.dropdown` / forms. Main action = the first
  `.btn-accent`, else a `.btn-primary` link with a `bi-plus*` icon. Only when the page has a header action area.
- Chips: a `.d-flex.flex-wrap` (or `[role=group]`) whose children are 3 or more `.btn-sm`.
- Filters: `form[method=GET]` with 3 or more fields, inside `.app-content` / `.pp-content`. The search field is the
  first `input[type=search]` or `[name=q]`; it stays visible (moved out, kept in the form with the `form` attribute).
- Tables: `table.table` with a `<thead>`, not already `.table-stack`, not inside `[data-no-app]`.
- Sticky actions: a POST form taller than the screen whose last block holds its submit button.
- Tabs: `.nav-tabs`, `.nav-pills`, `.job-tabs`.

## Verification

Vitest + jsdom unit tests per transform (sample markup → expected DOM); phone screenshots (390×844, app
User-Agent) of the main screens per role before handing over: staff Dashboard, Jobs, Job page, Vehicle movement /
Update, LR, Billing, Expenses, a long form; customer Home, Shipments, Shipment, Invoices, Track; transporter Trips,
Bills. Browser screenshots unchanged.
