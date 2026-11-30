import { beforeEach, describe, expect, it, vi } from 'vitest';
import { chipRows, filterSheets, liftPageActions, stickyFormActions, swipeTabs, tableCards } from './native-look.js';

const html = (markup) => {
    document.body.innerHTML = markup;
    return document.body;
};

describe('tableCards', () => {
    beforeEach(() => { document.body.innerHTML = ''; });

    const jobsTable = `
        <table class="table">
            <thead><tr><th>Job no</th><th>Customer</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <tr><td><a href="/jobs/14" class="table-link">SLSE2627/0002</a></td><td>ACME</td><td>Draft</td>
                    <td><button type="button" class="btn btn-sm">Edit</button></td></tr>
            </tbody>
        </table>`;

    it('labels each cell from its column heading and marks the table as cards', () => {
        const root = html(jobsTable);
        expect(tableCards(root)).toBe(1);

        const table = root.querySelector('table');
        expect(table.classList.contains('table-stack')).toBe(true);
        expect(table.classList.contains('inapp-cards')).toBe(true);
        const cells = [...root.querySelectorAll('tbody td')];
        expect(cells.map((td) => td.dataset.label)).toEqual(['Job no', 'Customer', 'Status', undefined]);
        expect(cells[3].classList.contains('stack-full')).toBe(true);
    });

    it('follows colspan when matching cells to headings', () => {
        const root = html(`<table class="table"><thead><tr><th colspan="2">Route</th><th>Amount</th></tr></thead>
            <tbody><tr><td>From</td><td>To</td><td>100</td></tr></tbody></table>`);
        tableCards(root);
        expect([...root.querySelectorAll('td')].map((td) => td.dataset.label)).toEqual(['Route', 'Route', 'Amount']);
    });

    it('leaves tables without a heading row, stacked tables and opted-out tables alone', () => {
        const root = html(`
            <table class="table" id="a"><tbody><tr><th>GST</th><td>19AB</td></tr></tbody></table>
            <table class="table table-stack" id="b"><thead><tr><th>X</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table>
            <div data-no-app><table class="table" id="c"><thead><tr><th>X</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table></div>`);
        expect(tableCards(root)).toBe(0);
        expect(root.querySelector('#a').classList.contains('inapp-cards')).toBe(false);
        expect(root.querySelector('#b').classList.contains('inapp-cards')).toBe(false);
        expect(root.querySelector('#c').classList.contains('inapp-cards')).toBe(false);
    });

    it('opens the row link when the card is tapped, but not when a control inside it is', () => {
        const root = html(jobsTable);
        const navigate = vi.fn();
        tableCards(root, navigate);

        root.querySelector('tbody td:nth-child(2)').click();
        expect(navigate).toHaveBeenCalledWith('http://localhost:3000/jobs/14');

        navigate.mockClear();
        root.querySelector('button').click();
        expect(navigate).not.toHaveBeenCalled();
    });

    it('treats a cell spanning the whole row (an empty-list message) as plain full-width text', () => {
        const root = html(`<table class="table"><thead><tr><th>Job no</th><th>Customer</th></tr></thead>
            <tbody><tr><td colspan="2">No jobs found.</td></tr></tbody></table>`);
        tableCards(root);
        const td = root.querySelector('td');
        expect(td.dataset.label).toBeUndefined();
        expect(td.classList.contains('stack-full')).toBe(true);
    });

    it('does nothing the second time', () => {
        const root = html(jobsTable);
        expect(tableCards(root)).toBe(1);
        expect(tableCards(root)).toBe(0);
    });
});

describe('liftPageActions', () => {
    const page = (actions) => html(`
        <header class="inapp-top"><div class="inapp-top__actions"></div></header>
        <main class="app-content">
            <div class="page-head"><div><h1>Jobs</h1></div><div class="d-flex gap-2">${actions}</div></div>
        </main>`);

    it('turns the main action into a floating + button and moves the rest into the ⋮ sheet', () => {
        const root = page(`<a href="/jobs/export" class="btn btn-outline-secondary">Excel</a>
            <a href="/jobs/create" class="btn btn-accent"><i class="bi bi-plus-lg"></i> New job</a>`);
        expect(liftPageActions(root.querySelector('.app-content'), document)).toBe(2);

        const fab = document.querySelector('a.inapp-fab');
        expect(fab.getAttribute('href')).toBe('/jobs/create');
        expect(fab.getAttribute('aria-label')).toBe('New job');
        expect(document.querySelector('.page-head a[href="/jobs/create"]')).toBeNull();

        const sheet = document.querySelector('#inappActions');
        expect(sheet.querySelector('a[href="/jobs/export"]')).not.toBeNull();
        expect(document.querySelector('.inapp-top__actions [data-app-actions]').dataset.bsTarget).toBe('#inappActions');
    });

    it('uses a primary link with a plus icon as the main action', () => {
        const root = page(`<a href="/quotations/create" class="btn btn-primary"><i class="bi bi-plus-circle"></i> New quotation</a>`);
        liftPageActions(root.querySelector('.app-content'), document);
        expect(document.querySelector('a.inapp-fab').getAttribute('href')).toBe('/quotations/create');
        expect(document.querySelector('[data-app-actions]')).toBeNull();
    });

    it('never makes a submit button or a dropdown the floating button', () => {
        const root = page(`<form method="POST" action="/x"><button type="submit" class="btn btn-primary"><i class="bi bi-plus"></i> Add</button></form>
            <div class="dropdown"><button class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">Actions</button><ul class="dropdown-menu"></ul></div>`);
        liftPageActions(root.querySelector('.app-content'), document);
        expect(document.querySelector('.inapp-fab')).toBeNull();
        const sheet = document.querySelector('#inappActions');
        expect(sheet.querySelector('form[action="/x"]')).not.toBeNull();
        expect(sheet.querySelector('.dropdown')).not.toBeNull();
    });

    it('leaves the page alone without the app top bar, and only acts once', () => {
        const plain = html(`<div class="page-head"><div><h1>X</h1></div><div><a href="/n" class="btn btn-accent">New</a></div></div>`);
        expect(liftPageActions(plain, document)).toBe(0);
        expect(plain.querySelector('a.btn-accent')).not.toBeNull();

        const root = page(`<a href="/n" class="btn btn-accent"><i class="bi bi-plus-lg"></i> New</a>`);
        expect(liftPageActions(root.querySelector('.app-content'), document)).toBe(1);
        expect(liftPageActions(root.querySelector('.app-content'), document)).toBe(0);
        expect(document.querySelectorAll('.inapp-fab').length).toBe(1);
    });
});

describe('chipRows and swipeTabs', () => {
    it('turns a wrapping group of 3+ small buttons into a swipeable chip row, not 2', () => {
        const root = html(`
            <div class="d-flex flex-wrap gap-2" id="three"><a class="btn btn-sm">A</a><a class="btn btn-sm">B</a><a class="btn btn-sm">C</a></div>
            <div class="d-flex flex-wrap gap-2" id="two"><a class="btn btn-sm">A</a><a class="btn btn-sm">B</a></div>`);
        expect(chipRows(root)).toBe(1);
        expect(root.querySelector('#three').classList.contains('inapp-chips')).toBe(true);
        expect(root.querySelector('#two').classList.contains('inapp-chips')).toBe(false);
    });

    it('makes tab rows swipeable segments', () => {
        const root = html(`<ul class="nav nav-tabs" id="t"><li><a class="nav-link active">A</a></li></ul><div class="job-tabs" id="j"></div>`);
        expect(swipeTabs(root)).toBe(2);
        expect(root.querySelector('#t').classList.contains('inapp-segments')).toBe(true);
        expect(root.querySelector('#j').classList.contains('inapp-segments')).toBe(true);
    });
});

describe('filterSheets', () => {
    const form = (fields) => html(`<div class="app-content"><div class="card"><div class="card-body">
        <form method="GET" action="/jobs" class="row g-2">${fields}<button type="submit" class="btn btn-primary">Filter</button></form>
        </div></div></div>`);

    it('keeps the search field in a bar, puts the rest in a sheet, and counts active filters', () => {
        const root = form(`<input type="search" name="q" value="abc">
            <select name="status"><option value="">All</option><option value="open" selected>Open</option></select>
            <select name="mode"><option value="" selected>All</option></select>
            <input type="date" name="from" value="">
            <input type="hidden" name="work" value="x">`);
        expect(filterSheets(root, document)).toBe(1);

        const f = root.querySelector('form');
        const bar = root.querySelector('.inapp-filterbar');
        const q = bar.querySelector('input[name=q]');
        expect(q).not.toBeNull();
        expect(q.getAttribute('form')).toBe(f.id);
        expect(f.id).not.toBe('');
        expect(f.classList.contains('inapp-filter-sheet')).toBe(true);
        expect(bar.querySelector('[data-app-filter]').textContent).toContain('1');
        expect(new FormData(f).get('status')).toBe('open');
    });

    it('opens and closes the sheet from the Filter button', () => {
        const root = form(`<input type="search" name="q"><select name="a"><option value="">x</option></select><select name="b"><option value="">x</option></select>`);
        filterSheets(root, document);
        root.querySelector('[data-app-filter]').click();
        expect(root.querySelector('form').classList.contains('open')).toBe(true);
        root.querySelector('form [data-app-filter-close]').click();
        expect(root.querySelector('form').classList.contains('open')).toBe(false);
    });

    it('works without a search field, and leaves small forms alone', () => {
        const root = form(`<select name="a"><option value="">x</option></select><select name="b"><option value="">x</option></select><select name="c"><option value="">x</option></select>`);
        filterSheets(root, document);
        expect(root.querySelector('.inapp-filterbar input')).toBeNull();
        expect(root.querySelector('.inapp-filterbar [data-app-filter]')).not.toBeNull();

        const small = form(`<input type="search" name="q"><select name="a"><option value="">x</option></select>`);
        expect(filterSheets(small, document)).toBe(0);
    });
});

describe('stickyFormActions', () => {
    const page = (method, height) => {
        const root = html(`<form method="${method}" id="f"><input name="a"><div class="text-end" id="actions">
            <a class="btn">Cancel</a><button type="submit" class="btn btn-primary">Save</button></div></form>`);
        Object.defineProperty(root.querySelector('#f'), 'offsetHeight', { value: height });
        return root;
    };

    it('pins the submit buttons of a long POST form to the bottom', () => {
        const root = page('POST', 2000);
        expect(stickyFormActions(root, 844)).toBe(1);
        expect(root.querySelector('#actions').classList.contains('inapp-sticky-actions')).toBe(true);
    });

    it('leaves short forms and GET forms alone', () => {
        expect(stickyFormActions(page('POST', 300), 844)).toBe(0);
        expect(stickyFormActions(page('GET', 2000), 844)).toBe(0);
    });
});

describe('stickyFormActions with a plain button', () => {
    it('treats a button without a type as the submit button', () => {
        document.body.innerHTML = `<form method="post" id="f"><input name="a"><div id="actions"><button class="btn btn-primary">Save</button></div></form>`;
        Object.defineProperty(document.querySelector('#f'), 'offsetHeight', { value: 2000 });
        expect(stickyFormActions(document.body, 844)).toBe(1);
        expect(document.querySelector('#actions').classList.contains('inapp-sticky-actions')).toBe(true);
    });
});

describe('liftPageActions with a button placed directly in the header', () => {
    it('lifts a main action that is the header\'s own last child', () => {
        document.body.innerHTML = `<header class="inapp-top"><div class="inapp-top__actions"></div></header>
            <main class="app-content"><div class="page-head"><div><h1>Quotations</h1></div>
            <a href="/quotations/create" class="btn btn-accent"><i class="bi bi-plus-lg"></i> New quotation</a></div></main>`;
        expect(liftPageActions(document.querySelector('.app-content'), document)).toBe(1);
        expect(document.querySelector('a.inapp-fab').getAttribute('href')).toBe('/quotations/create');
        expect(document.querySelector('.page-head h1')).not.toBeNull();
    });
});

describe('liftPageActions on customer pages', () => {
    it('keeps the main action in the header where the tab bar already has the orange Book button', () => {
        document.body.innerHTML = `<header class="inapp-top"><div class="inapp-top__actions"></div></header>
            <main class="pp-content"><div class="page-head"><div><h1>Quotations</h1></div>
            <div><a href="/portal/requests/create" class="btn btn-accent"><i class="bi bi-plus-lg"></i> Request</a>
            <a href="/portal/quotations/export" class="btn btn-outline-secondary">Excel</a></div></div></main>
            <nav data-app-tabbar="customer"></nav>`;
        liftPageActions(document.querySelector('.pp-content'), document);
        expect(document.querySelector('.inapp-fab')).toBeNull();
        expect(document.querySelector('.page-head a[href="/portal/requests/create"]')).not.toBeNull();
        expect(document.querySelector('#inappActions a[href="/portal/quotations/export"]')).not.toBeNull();
    });
});

describe('final-review fixes', () => {
    it('never makes a card tappable inside a form or when it holds inputs', () => {
        document.body.innerHTML = `
            <form method="post"><table class="table" id="inform"><thead><tr><th>Invoice</th><th>Balance</th></tr></thead>
              <tbody><tr><td><a href="/invoices/7" class="table-link">INV7</a></td><td>500</td></tr></tbody></table></form>
            <table class="table" id="inputs"><thead><tr><th>Invoice</th><th>Pay</th></tr></thead>
              <tbody><tr><td><a href="/invoices/8" class="table-link">INV8</a></td><td><input name="pay[]"></td></tr></tbody></table>`;
        const navigate = vi.fn();
        tableCards(document.body, navigate);
        document.querySelector('#inform td:nth-child(2)').click();
        document.querySelector('#inputs td:nth-child(2)').click();
        expect(navigate).not.toHaveBeenCalled();
    });

    it('opens only the row subject: never downloads, new tabs, mail/phone links, menus or empty-list links', () => {
        document.body.innerHTML = `<table class="table"><thead><tr><th>A</th><th>B</th></tr></thead><tbody>
            <tr id="dl"><td>Backup 1</td><td><a href="/backups/1/download" data-download>Download</a></td></tr>
            <tr id="tab"><td>Doc</td><td><a href="/docs/1" target="_blank">Open</a></td></tr>
            <tr id="tel"><td>Call</td><td><a href="tel:123">123</a></td></tr>
            <tr id="menu"><td>Row</td><td><div class="dropdown"><ul class="dropdown-menu"><li><a href="/x/edit">Edit</a></li></ul></div></td></tr>
            <tr id="empty"><td colspan="2">No jobs match. <a href="/jobs/create">Book a job</a></td></tr>
            <tr id="subject"><td>Plain</td><td><a href="/jobs/9" class="table-link">J9</a></td></tr>
            </tbody></table>`;
        tableCards(document.body, () => {});
        for (const id of ['dl', 'tab', 'tel', 'menu', 'empty']) expect(document.querySelector(`#${id}`).dataset.appHref).toBeUndefined();
        expect(document.querySelector('#subject').dataset.appHref).toBe('http://localhost:3000/jobs/9');
    });

    it('wraps a submit button that sits straight in the form, and never styles the button itself', () => {
        document.body.innerHTML = `<form method="post" id="f"><input name="a"><button class="btn btn-primary">Create account</button></form>`;
        Object.defineProperty(document.querySelector('#f'), 'offsetHeight', { value: 2000 });
        stickyFormActions(document.body, 844);
        const btn = document.querySelector('button');
        expect(btn.classList.contains('inapp-sticky-actions')).toBe(false);
        expect(btn.parentElement.classList.contains('inapp-sticky-actions')).toBe(true);
        expect(btn.closest('form').id).toBe('f');
    });

    it('wraps only the buttons when their parent holds other content', () => {
        document.body.innerHTML = `<form method="post" id="f"><div class="card-body" id="cb"><table><tr><td>preview</td></tr></table>
            <button class="btn btn-primary">Save</button><p>help text</p></div></form>`;
        Object.defineProperty(document.querySelector('#f'), 'offsetHeight', { value: 2000 });
        stickyFormActions(document.body, 844);
        expect(document.querySelector('#cb').classList.contains('inapp-sticky-actions')).toBe(false);
        expect(document.querySelector('button').parentElement.classList.contains('inapp-sticky-actions')).toBe(true);
        expect(document.body.classList.contains('has-inapp-sticky')).toBe(true);
    });

    it('keeps non-button content of the header action area', () => {
        document.body.innerHTML = `<header class="inapp-top"><div class="inapp-top__actions"></div></header>
            <main class="app-content"><div class="page-head"><div><h1>Masters</h1></div>
            <div class="d-flex"><label class="master-search"><input id="master-search" type="search"></label>
            <a href="/masters/import" class="btn btn-outline-secondary">Import from Excel</a></div></div></main>`;
        liftPageActions(document.querySelector('.app-content'), document);
        expect(document.querySelector('#master-search')).not.toBeNull();
        expect(document.querySelector('#inappActions a[href="/masters/import"]')).not.toBeNull();
    });

    it('makes a floating + only for a create action; other main actions stay in the header', () => {
        document.body.innerHTML = `<header class="inapp-top"><div class="inapp-top__actions"></div></header>
            <main class="app-content"><div class="page-head"><div><h1>Job</h1></div>
            <div><a href="/invoices/create?job=1" class="btn btn-accent"><i class="bi bi-receipt"></i> Raise invoice</a></div></div></main>`;
        liftPageActions(document.querySelector('.app-content'), document);
        expect(document.querySelector('.inapp-fab')).toBeNull();
        expect(document.querySelector('.page-head a[href="/invoices/create?job=1"]')).not.toBeNull();
    });

    it('holds back auto-submitting selects inside the filter sheet until Filter is tapped', () => {
        document.body.innerHTML = `<div class="app-content"><form method="GET" action="/jobs">
            <input type="search" name="q"><select name="status" data-autosubmit><option value="">All</option><option value="open">Open</option></select>
            <select name="mode"><option value="">All</option></select><button type="submit">Filter</button></form></div>`;
        const submitted = vi.fn();
        document.querySelector('select[name=status]').addEventListener('change', submitted);
        filterSheets(document.querySelector('.app-content'), document);
        const status = document.querySelector('select[name=status]');
        status.value = 'open';
        status.dispatchEvent(new Event('change', { bubbles: true }));
        expect(submitted).not.toHaveBeenCalled();
    });
});

describe('row menus', () => {
    it('keeps a card tappable when its only form sits in the row\'s ⋮ menu', () => {
        document.body.innerHTML = `<table class="table"><thead><tr><th>Job</th><th></th></tr></thead><tbody>
            <tr id="r"><td><a href="/jobs/5" class="table-link">J5</a></td><td><div class="dropdown"><button data-bs-toggle="dropdown">⋮</button>
            <ul class="dropdown-menu"><li><form method="post" action="/jobs/5"><input type="hidden" name="_method" value="DELETE"><button>Delete</button></form></li></ul></div></td></tr>
            </tbody></table>`;
        tableCards(document.body, () => {});
        expect(document.querySelector('#r').dataset.appHref).toBe('http://localhost:3000/jobs/5');
    });
});
