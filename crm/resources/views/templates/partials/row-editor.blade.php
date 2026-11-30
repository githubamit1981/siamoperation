{{-- Shared by the template editors: add, remove, reorder rows and keep field names indexed. --}}
<script>
    (function () {
        const body = document.querySelector('[data-rows]');
        const add = document.getElementById('add-row');
        if (!body || !add) return;

        function renumber() {
            [...body.querySelectorAll('[data-row]')].forEach((row, index) => {
                const seq = row.querySelector('[data-seq]');
                if (seq) seq.textContent = index + 1;
                row.querySelectorAll('[name^="items["]').forEach((el) => {
                    el.name = el.name.replace(/^items\[\d+\]/, 'items[' + index + ']');
                });
            });
        }

        add.addEventListener('click', () => {
            const rows = body.querySelectorAll('[data-row]');
            const copy = rows[rows.length - 1].cloneNode(true);
            copy.querySelectorAll('input').forEach((el) => {
                if (el.type === 'checkbox') { el.checked = el.name.endsWith('[is_mandatory]'); el.disabled = false; }
                else el.value = '';
            });
            copy.querySelectorAll('button[data-remove]').forEach((b) => b.disabled = false);
            copy.querySelectorAll('.text-muted-2.mt-1').forEach((n) => n.remove());
            body.appendChild(copy);
            renumber();
            copy.querySelector('input[type=text]')?.focus();
        });

        body.addEventListener('click', (event) => {
            const row = event.target.closest('[data-row]');
            if (!row) return;

            if (event.target.closest('[data-remove]')) {
                if (body.querySelectorAll('[data-row]').length > 1) { row.remove(); renumber(); }
                return;
            }

            const move = event.target.closest('[data-move]');
            if (move) {
                const direction = Number(move.dataset.move);
                const sibling = direction < 0 ? row.previousElementSibling : row.nextElementSibling;
                if (sibling) { direction < 0 ? body.insertBefore(row, sibling) : body.insertBefore(sibling, row); renumber(); }
            }
        });

        // Only one step starts the detention clock and only one ends it.
        body.addEventListener('change', (event) => {
            const box = event.target.closest('[data-exclusive]');
            if (!box || !box.checked) return;
            body.querySelectorAll('[data-exclusive="' + box.dataset.exclusive + '"]').forEach((other) => {
                if (other !== box) other.checked = false;
            });
        });
    })();
</script>
