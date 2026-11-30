{{-- Styles shared by the dashboard and tracking list: shipment cards, the welcome banner and stat cards. --}}
<style>
    .sc-card { display: block; background: #fff; border: 1px solid #dfe8ed; border-radius: 14px; padding: 16px; color: inherit; height: 100%; transition: border-color .15s, box-shadow .15s, transform .15s; }
    .sc-card:hover { border-color: #0e7c86; box-shadow: 0 8px 22px rgba(11, 42, 74, .10); transform: translateY(-1px); }
    .sc-card__no { font-weight: 800; color: #0b2a4a; font-size: .98rem; }
    .sc-card__no i { color: #0e7c86; }
    .sc-card__route { font-size: .84rem; color: #10283a; margin-top: 2px; }
    .sc-card__route i { color: #9ab0b9; font-size: .75rem; }
    .sc-card__meta { font-size: .76rem; color: #5b7280; }

    .db-hero { position: relative; overflow: hidden; border-radius: 18px; color: #fff; padding: 26px 28px; background: linear-gradient(110deg, #0b2a4a 0%, #12406b 55%, #0a5f67 100%); }
    .db-hero h1 { font-size: 1.65rem; font-weight: 800; margin: 0 0 4px; letter-spacing: -.02em; color: #fff; }
    .db-hero p { color: #c7dbe5; margin: 0 0 18px; }
    .db-hero__track { display: flex; gap: 8px; max-width: 560px; position: relative; z-index: 1; }
    .db-hero__track input { flex: 1; border: 0; border-radius: 12px; padding: 12px 16px; font-size: .92rem; }
    .db-hero__track button { border: 0; border-radius: 12px; padding: 0 20px; background: #f28c28; color: #fff; font-weight: 700; white-space: nowrap; }
    .db-hero__track button:hover { background: #d97a1d; }
    .db-hero__art { position: absolute; right: 0; bottom: 0; height: 100%; opacity: .9; pointer-events: none; }
    @media (max-width: 991px) { .db-hero__art { display: none; } }

    .db-stat { background: #fff; border: 1px solid #dfe8ed; border-radius: 14px; padding: 16px; display: flex; gap: 14px; align-items: center; height: 100%; text-decoration: none; color: inherit; transition: border-color .15s; }
    .db-stat:hover { border-color: #0e7c86; }
    .db-stat__icon { width: 46px; height: 46px; border-radius: 12px; display: grid; place-items: center; font-size: 1.25rem; flex-shrink: 0; }
    .db-stat__value { font-size: 1.45rem; font-weight: 800; line-height: 1.1; color: #0b2a4a; }
    .db-stat__label { font-size: .76rem; color: #5b7280; }
    .tone-teal { background: #e4f3f5; color: #0e7c86; } .tone-orange { background: #fdeedd; color: #d97a1d; } .tone-red { background: #fbe4e1; color: #c0392b; }
    .tone-green { background: #e1f4ea; color: #1f9d63; } .tone-navy { background: #e6edf4; color: #12406b; }

    .db-action { display: flex; align-items: center; gap: 12px; padding: 12px 16px; border-bottom: 1px solid #eef3f6; text-decoration: none; color: #10283a; font-size: .88rem; }
    .db-action:last-child { border-bottom: 0; }
    .db-action:hover { background: #f6fafb; color: #0e7c86; }
    .db-action__icon { width: 32px; height: 32px; border-radius: 9px; display: grid; place-items: center; flex-shrink: 0; }
</style>
