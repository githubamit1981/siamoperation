# Example Logistics app: an app look (Porter style)

Date: 29 Nov 2026. Builds on [2026-11-28-mobile-app-design.md](2026-11-28-mobile-app-design.md).

## Why

The client installed the first test APK. Inside the app the CRM still looks like a website on a phone: website headers,
a customer menu that scrolls sideways off the screen, website footers, and one unreadable button. They want it to look
and feel like a professional phone app, with a branded splash screen. Their reference: **Porter** (clean white
surfaces, rounded cards, big full-width buttons, a simple top bar with a back arrow, tabs along the bottom).

## Goals

- Inside the app, every signed-in screen has an app top bar and a bottom tab bar suited to the user type.
- Sign-in screens look like an app's, not a website's, and every button is readable.
- A branded splash screen while the app opens, with no white flash before the first page.
- A crisp app icon and splash made from the client's existing logo (traced to vector; no new logo exists).

## Non-goals

- No change in a normal browser. Everything here applies only when the layout has `body.in-app`.
- No redesign of the content of individual pages (job forms, reports, tables). They get the general polish
  (cards, spacing, tap sizes) through shared styles only.
- No new screens or permissions. Menus link to the same routes as today; `PortalGate` and roles are untouched.
- No push, fingerprint or downloads work here (that is the bridge, Task 10).

## Anti-goals

- A menu that hides something a user can reach today (every current menu item stays reachable within two taps).
- Menu changes that need a new store release.

## Approaches

1. **CSS-only skin in the app.** Cheapest, but cannot add a back arrow, page titles or a portal tab bar. Rejected: it
   cannot get close to the reference.
2. **App top bar and bottom tabs drawn by the site, only in the app.** *Chosen (client: "make you", i.e. go with
   the recommendation).* The layouts render extra partials when `$inApp` is set; CSS under `body.in-app` hides the
   website parts. Ships with a server upload; no app release needed for menu changes.
3. **Native tab bar in the Capacitor shell.** Most native feel, but menus would be baked into the app (store release
   for every change) and the shell would need to know each user's type. Rejected.

## Design

### Look (all in-app only)

White surfaces, 16px rounded cards with soft shadow, 48px full-width primary buttons, bold page titles, generous
spacing. Brand colours stay the company's: navy `#0f2342` primary, teal accent, orange for the active state. System font
stack is fine; Inter is already loaded.

### Top bar (all signed-in pages)

```
 ┌─────────────────────────────────────────┐
 │  ←   Jobs & Bookings          🔍   🔔 3 │   back arrow on inner pages
 └─────────────────────────────────────────┘
 ┌─────────────────────────────────────────┐
 │  [S]  Good afternoon, Preview      🔔 3 │   home pages: logo mark + greeting
 └─────────────────────────────────────────┘
```

- Title = the page's existing `@section('title')`.
- Back arrow = `history.back()`; with no history, go to the user's home.
- Staff: search + bell (the existing "Needs attention" list). Customer: bell (notifications). Transporter: none.
- The website top bar / portal header and the sideways portal tab row are hidden in the app.

### Bottom tabs

```
 Staff:        Home   Jobs   Update   Vehicles   More
 Customer:     Home   Shipments   (+ Book)   Invoices   More
 Transporter:  Home   My trips   Bills   Account
```

- **Staff "More"** opens the existing side menu (every staff screen, with the same permission checks), plus
  profile, change password, theme and sign out at its foot.
- **Customer "More"** opens a bottom sheet: Track, Quotations, Queries, Statement, Reports, Notifications,
  My profile, Sign out. "Book" is the existing "Book a shipment" page.
- **Transporter "Account"**: My profile, Sign out.
- Safe-area padding for phones with a home bar.

### Sign-in screens (start, staff sign-in, customer sign-in, forgot / reset password, 2-step)

```
 ┌─────────────────────────────┐
 │                             │
 │        [ company logo ]        │
 │                             │
 │  Welcome back               │
 │  Sign in to continue        │
 │                             │
 │  Email   [               ]  │
 │  Password[               ]  │
 │  [ ] Keep me signed in      │
 │  [        Sign in        ]  │   48px, full width
 │                             │
 │  Forgot password?           │
 └─────────────────────────────┘
```

- Hidden in the app: the ship illustration, website footers, the "Create account" header link (the "Create a
  customer account" button on the form stays), the mode chips (Road / Sea / Air / Rail).
- Fix: the "Company staff" button text on `/app/start` (dark on navy).
- "Change saved choice" shows only when a choice is saved.

### Splash and icon

- Logo traced to vector from `crm/public/images/logo.png` (colour layers traced separately), so it renders sharp
  at any size. The "S" mark alone becomes the app icon (white background, adaptive icon on Android).
- Splash: white background with the full logo centred. Android 12+ shows the system splash (the "S" mark on white);
  older Android shows the full logo.
- The splash stays until the first page has loaded: the app hides it from the page (bridge), and it hides itself
  after 3 seconds anyway, so an offline start still reaches the offline page.

## Constraints

- Server side ships as a deploy package (manual upload); app side as a new test APK.
- Feature tests: app requests get the app bars; browser requests get none of them (same page, different
  User-Agent).
- Verify by phone-sized screenshots of staff, customer and transporter screens before handing over.

## Left to the builder

Exact spacing, shadows and icons; the bottom-sheet implementation (Bootstrap offcanvas is fine); how the title is
shortened when long; the transporter's home greeting.
