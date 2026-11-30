{{--
    Cascading State and City type-ahead (GeoNames, via GeoLookupController), shared by the master forms and the customer
    sign-up. Inputs opt in with data-geo="state|city", data-geo-country-field (a select whose options carry data-iso2),
    data-geo-state-field (city only) and a hidden [data-geo-code-for] beside the state box. $stateUrl / $cityUrl choose
    the endpoints (the signed-in ones by default).
--}}
{{-- Once per page: it binds every [data-geo] box when it runs, so a second copy would bind them twice. --}}
@once
<script>
    (() => {
        // State depends on the chosen Country; City depends on the chosen State (falling back to the
        // whole country when the State box holds something not yet matched to a real place). Both
        // boxes still take anything typed by hand - picking a suggestion only fills the box, and it
        // can be edited again afterwards like any other text field.
        const endpoints = { state: @json($stateUrl ?? route('geo.states')), city: @json($cityUrl ?? route('geo.cities')) };
        const geoInputs = document.querySelectorAll('[data-geo]');
        if (!geoInputs.length) return;

        geoInputs.forEach((input) => {
            const kind = input.dataset.geo;
            const countryField = document.getElementById(input.dataset.geoCountryField);
            const stateTextField = kind === 'city' ? document.getElementById(input.dataset.geoStateField) : null;
            const stateCodeField = stateTextField ? document.querySelector(`[data-geo-code-for="${stateTextField.id}"]`) : null;
            const ownCodeField = kind === 'state' ? document.querySelector(`[data-geo-code-for="${input.id}"]`) : null;

            let timer = null;
            let box = null;

            const closeList = () => { if (box) { box.remove(); box = null; } };

            const showList = (items) => {
                closeList();
                if (!items.length) return;

                box = document.createElement('div');
                box.className = 'list-group position-absolute shadow-sm';
                box.style.cssText = `z-index: 1050; max-height: 220px; overflow-y: auto; width: ${input.offsetWidth}px;`;

                items.forEach((item) => {
                    const name = typeof item === 'string' ? item : item.name;
                    const code = (typeof item === 'object' && item) ? (item.code || '') : '';

                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'list-group-item list-group-item-action py-1';
                    button.textContent = name;
                    button.addEventListener('mousedown', (event) => {
                        event.preventDefault();
                        input.value = name;
                        if (ownCodeField) ownCodeField.value = code;
                        closeList();
                        // Lets a City box waiting on this State refresh to the newly picked one.
                        input.dispatchEvent(new Event('change'));
                    });
                    box.appendChild(button);
                });

                input.parentElement.style.position = 'relative';
                input.insertAdjacentElement('afterend', box);
            };

            const fetchList = () => {
                const iso2 = countryField?.selectedOptions?.[0]?.dataset.iso2;
                if (!iso2) { closeList(); return; }

                const params = new URLSearchParams({ country: iso2 });
                const q = input.value.trim();
                if (q) params.set('q', q);
                if (kind === 'city' && stateCodeField?.value) params.set('state', stateCodeField.value);

                fetch(`${endpoints[kind]}?${params}`, { headers: { Accept: 'application/json' } })
                    .then((response) => response.ok ? response.json() : [])
                    .then(showList)
                    .catch(() => closeList());
            };

            const debouncedFetch = () => { clearTimeout(timer); timer = setTimeout(fetchList, 300); };

            // Clicking in shows the full list straight away, like a dropdown; typing narrows it.
            input.addEventListener('focus', fetchList);
            input.addEventListener('input', debouncedFetch);
            input.addEventListener('blur', () => setTimeout(closeList, 150));

            // The Country (for State) or State (for City) changing refreshes what is offered, without
            // touching anything already typed there - that only ever changes when the person does it.
            countryField?.addEventListener('change', () => { if (document.activeElement === input) fetchList(); });
            stateTextField?.addEventListener('change', () => { if (document.activeElement === input) fetchList(); });

            // Editing the State box by hand (not picking a suggestion) leaves its remembered GeoNames
            // code pointing at whatever was picked before, which would wrongly scope City - clear it.
            if (kind === 'state' && ownCodeField) {
                input.addEventListener('input', () => { ownCodeField.value = ''; });
            }
        });

        // A record edited before this feature existed (or a state typed by hand and never re-picked)
        // has a State but no remembered GeoNames code, so City would only offer the whole country.
        // Silently matches the existing name once on page load, so City is properly scoped from the
        // start - never shown as a suggestion list, and left alone if nothing matches.
        const stateInput = document.querySelector('[data-geo="state"]');
        if (stateInput) {
            const countryField = document.getElementById(stateInput.dataset.geoCountryField);
            const codeField = document.querySelector(`[data-geo-code-for="${stateInput.id}"]`);
            const iso2 = countryField?.selectedOptions?.[0]?.dataset.iso2;
            const name = stateInput.value.trim();

            if (iso2 && name && codeField && !codeField.value) {
                fetch(`${endpoints.state}?${new URLSearchParams({ country: iso2, q: name })}`, { headers: { Accept: 'application/json' } })
                    .then((response) => response.ok ? response.json() : [])
                    .then((items) => {
                        const match = items.find((item) => item.name.toLowerCase() === name.toLowerCase());
                        if (match) codeField.value = match.code || '';
                    })
                    .catch(() => {});
            }
        }
    })();
</script>
@endonce
