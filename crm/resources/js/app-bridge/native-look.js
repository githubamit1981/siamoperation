// Inside the phone app only (loaded by app-bridge.js): reshape what the server rendered so pages look like a native
// app. Each transform takes a root element, changes only markup it recognises, skips anything inside [data-no-app],
// marks what it handled with data-app-done, and returns how many things it changed.

const SKIP = '[data-no-app]';
const done = (el, key) => (el.dataset.appDone || '').split(' ').includes(key);
const markDone = (el, key) => { el.dataset.appDone = `${el.dataset.appDone || ''} ${key}`.trim(); };
const usable = (el, key) => !el.closest(SKIP) && !done(el, key);

// Taps on these inside a card keep their own meaning.
const CONTROLS = 'a, button, input, select, textarea, label, summary, .dropdown, [data-bs-toggle]';

/**
 * The link a whole card may open: the row's subject (a .table-link, else the first cell's link), and only a plain
 * page link. Rows with inputs, empty-list rows (one cell across the table), downloads, new tabs, mail/phone links and
 * menu items never make the card tappable.
 */
function subjectLink(row, columns) {
    if (row.cells.length === 1 && (row.cells[0].colSpan || 1) >= columns) return null;
    // Fields in the row itself (an editable line) — a form tucked in the row's ⋮ menu does not count.
    if ([...row.querySelectorAll('input:not([type="hidden"]), select, textarea, form')].some((el) => !el.closest('.dropdown-menu'))) return null;
    const candidate = row.querySelector('a.table-link[href]') || row.cells[0]?.querySelector('a[href]');
    if (!candidate || candidate.closest('.dropdown-menu')) return null;
    if (candidate.hasAttribute('data-download') || candidate.hasAttribute('target') || candidate.hasAttribute('data-bs-toggle')) return null;
    const href = candidate.getAttribute('href') || '';
    if (href.startsWith('#') || !/^https?:$/.test(candidate.protocol)) return null;
    return candidate;
}

/**
 * Data tables become stacked cards: each cell is labelled with its column heading (shown above the value on the
 * card), cells without a heading span the card, and a row that has a link opens it when the card is tapped.
 */
export function tableCards(root, navigate = (href) => window.location.assign(href)) {
    let changed = 0;
    root.querySelectorAll('table.table').forEach((table) => {
        if (!usable(table, 'cards') || table.classList.contains('table-stack')) return;
        const headRow = table.tHead?.rows[table.tHead.rows.length - 1];
        if (!headRow) return;

        // Inside a form a stray tap must never leave the page (whatever was typed would be lost).
        const tappable = !table.closest('form');

        // Column index -> heading text, following colspan.
        const labels = [];
        [...headRow.cells].forEach((th) => {
            for (let i = 0; i < (th.colSpan || 1); i++) labels.push(th.textContent.trim());
        });

        [...table.tBodies].concat(table.tFoot ? [table.tFoot] : []).forEach((section) => {
            [...section.rows].forEach((row) => {
                let col = 0;
                [...row.cells].forEach((cell) => {
                    // A cell spanning the whole row ("No jobs found.") is plain text, not a labelled value.
                    const label = (cell.colSpan || 1) >= labels.length ? '' : labels[col];
                    if (label) cell.dataset.label = label; else cell.classList.add('stack-full');
                    col += cell.colSpan || 1;
                });

                const link = section !== table.tFoot && tappable ? subjectLink(row, labels.length) : null;
                if (link) {
                    row.dataset.appHref = link.href;
                    row.addEventListener('click', (ev) => {
                        if (ev.target.closest(CONTROLS)) return;
                        navigate(row.dataset.appHref);
                    });
                }
            });
        });

        table.classList.add('table-stack', 'inapp-cards');
        markDone(table, 'cards');
        changed++;
    });
    return changed;
}

const PLUS_ICON = 'i.bi-plus, i.bi-plus-lg, i.bi-plus-circle, i.bi-plus-square, i.bi-plus-circle-fill';

/** A bottom sheet (Bootstrap offcanvas) appended to the page, returned with its body to fill. */
function sheet(doc, id, title) {
    const el = doc.createElement('div');
    el.className = 'offcanvas offcanvas-bottom inapp-sheet';
    el.id = id;
    el.tabIndex = -1;
    el.setAttribute('aria-labelledby', `${id}Title`);
    el.innerHTML = `<div class="inapp-sheet__grab" aria-hidden="true"></div>
        <div class="inapp-sheet__head"><h2 id="${id}Title"></h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button></div>
        <div class="inapp-sheet__body"></div>`;
    el.querySelector('h2').textContent = title;
    doc.body.appendChild(el);
    return el;
}

/**
 * The page header's buttons: the main action ("New job") becomes a round floating + button above the tab bar, and
 * every other header action (Excel, Email, Actions…) moves, unchanged, into a ⋮ sheet opened from the app top bar.
 */
export function liftPageActions(root, doc = document) {
    const bar = doc.querySelector('.inapp-top__actions');
    const head = root.querySelector('.page-head');
    if (!bar || !head || !usable(head, 'actions')) return 0;
    if (head.children.length < 2) return 0;

    // The action area is the header's last child: either a wrapper holding the buttons, or (on some pages) the
    // buttons sit straight in the header next to the title block.
    const isAction = (el) => el.matches('.btn, .dropdown, form, .btn-group');
    const direct = isAction(head.lastElementChild);
    const area = direct ? head : head.lastElementChild;
    const items = direct
        ? [...head.children].filter(isAction)
        : [...area.children].filter((el) => isAction(el) || el.querySelector('.btn'));
    if (!items.length) return 0;
    markDone(head, 'actions');

    let changed = 0;
    const within = (sel) => items.flatMap((el) => (el.matches(sel) ? [el] : [...el.querySelectorAll(sel)]));
    // Customers already have an orange + (Book) in their tab bar: a second floating + would compete with it, so on
    // their pages the main action stays in the header and only the other actions move.
    // Only a create action ("New job": a + icon) becomes the floating +. A main action that is not a create
    // ("Raise invoice", "Convert to job") stays in the header, labelled, where it reads for what it is.
    const fabAllowed = !doc.querySelector('[data-app-tabbar="customer"]');
    const main = fabAllowed
        ? within('a.btn-accent[href], a.btn-primary[href]').find((a) => a.querySelector(PLUS_ICON)) || null
        : null;
    const kept = within('a.btn-accent[href]').find((a) => a !== main) || null;
    if (main) {
        const fab = doc.createElement('a');
        fab.className = 'inapp-fab';
        fab.href = main.getAttribute('href');
        fab.setAttribute('aria-label', main.textContent.trim().replace(/\s+/g, ' '));
        fab.innerHTML = '<i class="bi bi-plus-lg" aria-hidden="true"></i>';
        doc.body.appendChild(fab);
        doc.body.classList.add('has-inapp-fab');
        main.remove();
        changed++;
    }

    // Everything else in the action area, as it is (dropdowns and forms keep working inside the sheet).
    const rest = items.filter((el) => el !== main && el !== kept && el.isConnected && (isAction(el) || el.querySelector('.btn')));
    if (rest.length) {
        const actions = sheet(doc, 'inappActions', 'Actions');
        const body = actions.querySelector('.inapp-sheet__body');
        rest.forEach((el) => { body.appendChild(el); changed++; });

        const open = doc.createElement('button');
        open.type = 'button';
        open.className = 'inapp-top__icon';
        open.dataset.appActions = '';
        open.dataset.bsToggle = 'offcanvas';
        open.dataset.bsTarget = '#inappActions';
        open.setAttribute('aria-label', 'More actions');
        open.innerHTML = '<i class="bi bi-three-dots-vertical" aria-hidden="true"></i>';
        bar.prepend(open);
    }
    // The emptied wrapper goes; anything else it holds (a search box, a note) stays where it was.
    if (!direct && !area.children.length && !area.textContent.trim()) area.remove();
    return changed;
}

/** A wrapping group of 3+ small buttons (work queues, quick filters) becomes one swipeable row of chips. */
export function chipRows(root) {
    let changed = 0;
    root.querySelectorAll('.d-flex.flex-wrap, [role="group"]').forEach((group) => {
        if (!usable(group, 'chips')) return;
        const small = [...group.children].filter((el) => el.matches('.btn.btn-sm'));
        if (small.length < 3 || small.length < group.children.length - 1) return;
        group.classList.add('inapp-chips');
        markDone(group, 'chips');
        changed++;
    });
    return changed;
}

/** Tab rows become one swipeable segmented row. */
export function swipeTabs(root) {
    let changed = 0;
    root.querySelectorAll('.nav-tabs, .nav-pills, .job-tabs').forEach((tabs) => {
        if (!usable(tabs, 'tabs')) return;
        tabs.classList.add('inapp-segments');
        markDone(tabs, 'tabs');
        changed++;
    });
    return changed;
}

const isFilled = (el) => (el.type === 'checkbox' || el.type === 'radio' ? el.checked : (el.value || '') !== '');

/**
 * A GET filter form (3+ fields) becomes a search field plus a "Filter" button showing how many filters are set; the
 * whole form slides up as a sheet from that button. The search field moves into the bar but stays part of the form
 * (the `form` attribute), so Enter still searches with every other filter kept.
 */
export function filterSheets(root, doc = document) {
    let changed = 0;
    root.querySelectorAll('form').forEach((form, n) => {
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get' || !usable(form, 'filters')) return;
        if (form.closest('.modal, .offcanvas, .dropdown-menu')) return;
        const fields = [...form.elements].filter((el) => el.name && !['hidden', 'submit', 'button', 'reset'].includes(el.type));
        if (fields.length < 3) return;
        markDone(form, 'filters');
        if (!form.id) form.id = `inappFilter${n}`;

        const search = fields.find((el) => el.type === 'search' || el.name === 'q') || null;
        const active = fields.filter((el) => el !== search && isFilled(el)).length;

        const bar = doc.createElement('div');
        bar.className = 'inapp-filterbar';
        if (search) {
            const wrap = search.closest('[class*="col"]');
            search.setAttribute('form', form.id);
            bar.appendChild(search);
            if (wrap && !wrap.querySelector('input, select, textarea')) wrap.remove();
        }
        const button = doc.createElement('button');
        button.type = 'button';
        button.className = 'inapp-filterbar__btn';
        button.dataset.appFilter = '';
        button.innerHTML = '<i class="bi bi-sliders" aria-hidden="true"></i><span>Filter</span>';
        if (active) {
            const badge = doc.createElement('span');
            badge.className = 'inapp-filterbar__count';
            badge.textContent = String(active);
            button.appendChild(badge);
        }
        bar.appendChild(button);
        form.before(bar);

        const head = doc.createElement('div');
        head.className = 'inapp-filter-sheet__head';
        head.innerHTML = '<h2>Filters</h2><button type="button" class="btn-close" data-app-filter-close aria-label="Close"></button>';
        form.prepend(head);
        form.classList.add('inapp-filter-sheet');

        // Selects that submit on change (data-autosubmit) would close the sheet on the first pick: inside the sheet
        // the person sets every filter, then taps Filter. (Stopped while capturing, before the select's own handler.)
        form.addEventListener('change', (ev) => {
            if (ev.target.matches('[data-autosubmit]')) ev.stopPropagation();
        }, true);

        const backdrop = doc.createElement('div');
        backdrop.className = 'inapp-filter-backdrop';
        doc.body.appendChild(backdrop);
        const toggle = (open) => {
            form.classList.toggle('open', open);
            backdrop.classList.toggle('show', open);
        };
        button.addEventListener('click', () => toggle(true));
        head.querySelector('[data-app-filter-close]').addEventListener('click', () => toggle(false));
        backdrop.addEventListener('click', () => toggle(false));
        changed++;
    });
    return changed;
}

/** The submit buttons of a POST form taller than the screen stay pinned at the bottom, above the tab bar. */
export function stickyFormActions(root, viewportHeight = window.innerHeight) {
    let changed = 0;
    root.querySelectorAll('form').forEach((form) => {
        if ((form.getAttribute('method') || '').toLowerCase() !== 'post' || !usable(form, 'sticky')) return;
        if (form.closest('.modal, .offcanvas, .dropdown-menu, table') || form.offsetHeight <= viewportHeight) return;
        const submits = form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]');
        const last = submits[submits.length - 1];
        if (!last) return;
        // Pin a row that holds only buttons as it is; otherwise wrap just the button(s) in a new bar. Never restyle a
        // button itself or a container with other content (a card body, a table).
        const parent = last.parentElement;
        const onlyButtons = parent !== form
            && [...parent.children].every((el) => el.matches('.btn, button, input[type="submit"], input[type="hidden"]'));
        let block = parent;
        if (!onlyButtons) {
            block = form.ownerDocument.createElement('div');
            last.before(block);
            block.appendChild(last);
        }
        block.classList.add('inapp-sticky-actions');
        form.ownerDocument.body.classList.add('has-inapp-sticky');
        markDone(form, 'sticky');
        changed++;
    });
    return changed;
}
