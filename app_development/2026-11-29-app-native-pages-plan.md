# Every page native in the app: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans (the client chose inline execution for
> the previous plan). Steps use checkbox (`- [ ]`) syntax.

**Goal:** Inside the app, page actions, chip groups, filters, tables, form buttons and tabs look like a native app.

**Architecture:** `crm/resources/js/app-bridge/native-look.js` exports one pure DOM function per piece
(`liftPageActions`, `chipRows`, `filterSheets`, `tableCards`, `stickyFormActions`, `swipeTabs`), each taking a root
element and returning how many things it changed. `app-bridge.js` (app only) runs them on `DOMContentLoaded`.
Styles go in the `body.in-app` block of `crm/resources/scss/app.scss`.

**Tech Stack:** vanilla JS (ES modules via Vite), Bootstrap 5 offcanvas for sheets, Vitest + jsdom for tests.

**Spec:** [2026-11-29-app-native-pages-design.md](2026-11-29-app-native-pages-design.md)

## Global Constraints

- Browser unchanged: transforms only in `app-bridge.js`; styles only under `body.in-app`.
- Every transform skips anything inside `[data-no-app]` and anything it does not recognise; never throws (each call
  wrapped so one failing transform cannot stop the others).
- Each transform is idempotent (marks what it processed with `data-app-done`).
- Tests: `npm run test:js` (from `crm/`) green; `php artisan test` stays at the known 6 failures.
- Manual deploy package; never deploy over SSH.

## Review Focus

1. A table whose rows hold form inputs (editable lines) → still usable as cards; inputs keep their names and values.
2. A filter form with no search field → the bar shows only the Filter button; submitting from the sheet keeps all values.
3. A page-head with only a dropdown ("Actions") and no main action → no FAB, the dropdown goes into the ⋮ sheet and still opens.
4. A table row whose only link is in the last column → the whole card opens it, but taps on buttons/inputs/links inside still do their own thing.
5. Pages already handled by the previous work (portal tab bar, dashboard stacked tables) → untouched (`.table-stack`, `data-app-done`).

---

### Task 1: Test setup and table cards
- Add devDependencies `vitest`, `jsdom`; script `"test:js": "vitest run"`; `vitest.config.js` with `environment: 'jsdom'`, include `resources/js/**/*.test.js`.
- `tableCards(root)`: for each qualifying table add `table-stack inapp-cards`, give each `td` a `data-label` from its column's `th` text (account for `colspan`), mark cells with no heading text `stack-full`, make a row with an `a[href]` a tap target (`data-app-href` + click handler ignoring clicks on `a, button, input, select, textarea, label, .dropdown`).
- Tests: labels set from headings; colspan respected; table without thead untouched; `[data-no-app]` untouched; row tap navigates via an injectable `navigate` callback; idempotent.
- CSS: the stacked-card rules (as in `partials/responsive-sections`) under `body.in-app table.inapp-cards`, plus card spacing.

### Task 2: Page actions → FAB and ⋮ sheet
- `liftPageActions(root, doc)`: find `.page-head` action area; main action → `a.inapp-fab` (same href, icon, aria-label = its text; buttons/forms are not made FABs); remaining `.btn`, `.dropdown`, `form` nodes moved into an offcanvas-bottom sheet `#inappActions`; a `⋮` button `[data-app-actions]` appended to `.inapp-top__actions`. No actions → nothing added.
- Tests: FAB from `.btn-accent`; FAB from `.btn-primary` with plus icon; no FAB from a submit button; others moved into the sheet; page with no `.inapp-top` keeps its buttons; idempotent.
- CSS: FAB 56px round, orange, bottom-right above the tab bar; sheet rows full width.

### Task 3: Chip rows and swipeable tabs
- `chipRows(root)`: qualifying groups get `inapp-chips` (CSS: nowrap, overflow-x auto, compact pill buttons, hidden scrollbar).
- `swipeTabs(root)`: `.nav-tabs, .nav-pills, .job-tabs` get `inapp-segments` (CSS: one row, swipe, active pill).
- Tests: 3+ small buttons → chips; 2 → untouched; tabs class added.

### Task 4: Filter sheets
- `filterSheets(root, doc)`: qualifying GET forms → a bar `.inapp-filterbar` before the form with the search field (moved, `form` attribute set to the form's id, id generated if missing) and a `Filter` button showing the number of non-empty fields (excluding the search field and hidden inputs); the form gets `inapp-filter-sheet` (CSS: hidden; when `.open`, fixed bottom sheet with a backdrop and a close button).
- Tests: search moved and still submits with the form (`form` attribute); count of active filters; form without search → bar has only the button; fewer than 3 fields → untouched.

### Task 5: Sticky form actions and button polish
- `stickyFormActions(root, viewportHeight)`: POST forms taller than the viewport, whose last element containing a `[type=submit]` is found → that element gets `inapp-sticky-actions` (CSS: sticky bottom above tab bar, white, top shadow, full-width buttons).
- Button polish CSS: consistent radius, weights, `btn-outline-secondary` softer, `.btn-sm` 36px.
- Tests: tall form → class added to the submit block; short form untouched; GET forms untouched.

### Task 6: Wire up, check every main screen, package
- `app-bridge.js` runs all transforms (each in try/catch) after DOMContentLoaded.
- Screenshots per role (spec list); fix what looks off; browser screenshots unchanged.
- Full suite; deploy package (diff each changed file against the server first); README.
