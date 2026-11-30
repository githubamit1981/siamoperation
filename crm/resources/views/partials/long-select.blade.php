{{--
    A dropdown with a long list (customers, vendors: thousands once the business grows) gets a "type to find" box above
    it. Typing narrows the list and opens it as a short list box; a click or Enter picks, and the usual change event fires
    so auto-submitting filters and dependent fields keep working. Short lists, multi-selects, selects inside an input group
    and any marked data-no-search are left alone.
--}}
<script>
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('select:not([multiple]):not([data-no-search])').forEach((select) => {
            if (select.options.length < 60 || select.closest('.input-group')) {
                return;
            }

            const box = document.createElement('input');
            box.type = 'search';
            box.className = 'form-control form-control-sm mb-1';
            box.placeholder = 'Type to find in ' + select.options.length.toLocaleString() + ' entries';
            box.setAttribute('aria-label', 'Find in the list below');
            box.autocomplete = 'off';
            // A picker with a "+" beside it keeps the box above the pair, not squeezed in between.
            const anchor = select.parentNode.classList.contains('quick-add-row') ? select.parentNode : select;
            anchor.parentNode.insertBefore(box, anchor);

            let options = Array.from(select.options).map((option) => [option, option.text.toLowerCase()]);
            const close = () => { select.size = 0; select.style.position = ''; };
            const visible = () => options.filter(([option]) => !option.hidden).map(([option]) => option);

            box.addEventListener('input', () => {
                // An entry added without a reload (the "+" dialogs) is found too.
                if (options.length !== select.options.length) {
                    options = Array.from(select.options).map((option) => [option, option.text.toLowerCase()]);
                }
                const term = box.value.trim().toLowerCase();
                options.forEach(([option, text]) => { option.hidden = term !== '' && option.value !== '' && !text.includes(term); });
                const shown = visible().filter((option) => option.value !== '');
                select.size = term ? Math.max(2, Math.min(8, shown.length + 1)) : 0;
            });

            box.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    const first = visible().find((option) => option.value !== '');
                    if (first) {
                        select.value = first.value;
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    box.value = '';
                    box.dispatchEvent(new Event('input'));
                } else if (event.key === 'ArrowDown' && select.size > 1) {
                    event.preventDefault();
                    select.focus();
                }
            });

            select.addEventListener('change', () => {
                if (box.value) {
                    box.value = '';
                    options.forEach(([option]) => { option.hidden = false; });
                }
                close();
            });
            select.addEventListener('blur', () => { if (!box.value) close(); });
        });
    });
</script>
