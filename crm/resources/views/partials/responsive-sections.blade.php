{{-- Shared by the job page's tabs: sections that open and close (with their totals in the header, remembered per
     browser), tables that turn into cards on a phone instead of scrolling sideways, and readable "waiting" text.

     A section:   <details class="card sec" data-remember="key" open>
                    <summary class="sec-head"><h2>Title</h2><span class="sec-meta">3 · ₹ 1,000</span></summary> … </details>
     A table:     <table class="table table-stack"> with data-label="…" on each cell (shown as the label on a phone);
                  td.stack-full spans the card's width, td.stack-hide is left out on a phone. --}}
@once
    <style>
        details.sec > summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: .5rem .75rem; flex-wrap: wrap;
            padding: .85rem 1rem; border-bottom: 1px solid transparent; }
        details.sec[open] > summary { border-bottom-color: var(--border); }
        details.sec > summary::-webkit-details-marker { display: none; }
        details.sec > summary h2 { font-size: 1rem; margin: 0; }
        details.sec > summary::before { content: "\F285"; font-family: "bootstrap-icons"; font-size: .8rem; color: var(--text-muted); transition: transform .15s; }
        details.sec[open] > summary::before { transform: rotate(90deg); }
        details.sec > summary:focus-visible { outline: 2px solid var(--siam-navy); outline-offset: -2px; border-radius: .5rem; }
        details.sec > summary .sec-meta { color: var(--text-muted); font-size: .8rem; }
        details.sec > summary .sec-actions { margin-left: auto; display: flex; gap: .4rem; }
        .text-wait { color: #8a5a00 !important; }
        :root[data-theme='dark'] .text-wait { color: #f0b429 !important; }
        .sub-line { display: block; color: var(--text-muted); font-size: .74rem; font-weight: 400; }

        @media (max-width: 767.98px) {
            .table-stack thead { display: none; }
            .table-stack, .table-stack tbody, .table-stack tfoot { display: block; width: 100%; }
            .table-stack tr { display: grid; grid-template-columns: 1fr 1fr; gap: .45rem .9rem; padding: .8rem 1rem; border-bottom: 1px solid var(--border); }
            .table-stack td, .table-stack th { display: block; border: 0 !important; padding: 0 !important; text-align: left !important; background: none !important; }
            .table-stack td[data-label]::before, .table-stack th[data-label]::before { content: attr(data-label); display: block; font-size: .66rem;
                font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: var(--text-muted); margin-bottom: .1rem; }
            .table-stack .stack-full { grid-column: 1 / -1; }
            .table-stack .stack-hide { display: none !important; }
            .table-stack tfoot tr { background: var(--surface-2); }
            .table-stack td > .btn:only-child { width: 100%; }
            details.sec .btn-sm, .tab-pane .btn-sm { min-height: 38px; }
        }
    </style>
    <script>
        // A section opened or closed is remembered in this browser, so the page opens as it was left.
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('details.sec[data-remember]').forEach((el) => {
                const key = 'sec:' + el.dataset.remember;
                try {
                    const saved = localStorage.getItem(key);
                    if (saved !== null) el.open = saved === '1';
                } catch (e) {}
                el.addEventListener('toggle', () => { try { localStorage.setItem(key, el.open ? '1' : '0'); } catch (e) {} });
            });
            // A link to something inside a closed section (#cost-estimate) opens it.
            const target = location.hash ? document.getElementById(location.hash.slice(1)) : null;
            const sec = target?.closest('details.sec');
            if (sec) sec.open = true;
        });
    </script>
@endonce
