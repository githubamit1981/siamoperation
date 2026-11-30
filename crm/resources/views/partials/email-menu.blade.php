{{-- An "Email" menu for a record: lists the emails that apply to it and opens a preview before anything is sent.
     Needs $context (job, vehicle, invoice, receipt, quotation, vendor_payment, customer) and $model. Optional: $label, $size. --}}
@php
    $mailOptions = auth()->user()->hasPermission(\App\Services\Mail\MailComposer::permission($context))
        ? app(\App\Services\Mail\MailComposer::class)->options($context, $model)
        : [];
    $audiences = ['customer' => 'the customer', 'consignee' => 'the consignee', 'vendor' => 'the supplier', 'internal' => 'staff'];
@endphp

@if ($mailOptions)
    <div class="dropdown d-inline-block no-print">
        <button class="btn btn-outline-secondary {{ $size ?? '' }} dropdown-toggle" type="button" data-bs-toggle="dropdown">
            <i class="bi bi-envelope me-1"></i> {{ $label ?? 'Email' }}
        </button>
        <div class="dropdown-menu dropdown-menu-end">
            @foreach ($mailOptions as $key => $def)
                <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#mail-compose"
                        data-mail-context="{{ $context }}" data-mail-id="{{ $model->getKey() }}" data-mail-key="{{ $key }}" data-mail-name="{{ $def['name'] }}">
                    {{ $def['name'] }}
                    <small class="d-block text-muted-2">To {{ $audiences[$def['audience']] ?? $def['audience'] }}</small>
                </button>
            @endforeach
        </div>
    </div>
@endif

@once
    @push('scripts')
        <div class="modal fade" id="mail-compose" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <form class="modal-content" method="POST" action="{{ route('emails.send') }}">
                    @csrf
                    <input type="hidden" name="context"><input type="hidden" name="id"><input type="hidden" name="key">
                    <div class="modal-header"><h5 class="modal-title" data-mail="title">Email</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body">
                        <div class="alert alert-warning py-2 d-none" data-mail="warning"></div>
                        <label class="form-label" for="mail-to">To</label>
                        <input id="mail-to" type="email" name="to" class="form-control mb-3" required maxlength="191">
                        <label class="form-label" for="mail-note">Your message (optional, added to the email)</label>
                        <textarea id="mail-note" name="note" rows="2" class="form-control mb-3" maxlength="1000"></textarea>
                        <div class="text-muted-2 mb-1" style="font-size: .76rem;">Subject</div>
                        <div class="fw-650 mb-3" data-mail="subject">&hellip;</div>
                        <div class="text-muted-2 mb-1" style="font-size: .76rem;">What the email says <span data-mail="attachment"></span></div>
                        <pre class="p-3 rounded" style="background: var(--surface-2); white-space: pre-wrap; font: inherit; font-size: .85rem;" data-mail="preview">&hellip;</pre>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-mail="send"><i class="bi bi-send me-1"></i> Send email</button>
                    </div>
                </form>
            </div>
        </div>
        <script>
            (() => {
                const modal = document.getElementById('mail-compose');
                const form = modal.querySelector('form');
                const el = (name) => modal.querySelector('[data-mail="' + name + '"]');
                let timer = null, touched = false, current = {};

                async function load() {
                    const query = new URLSearchParams({ context: current.context, id: current.id, key: current.key, note: form.note.value });
                    try {
                        const response = await fetch(@json(route('emails.draft')) + '?' + query, { headers: { Accept: 'application/json' } });
                        const data = await response.json();
                        if (!response.ok) { throw new Error(data.error || 'This email cannot be drawn up right now.'); }
                        el('subject').textContent = data.subject;
                        el('preview').textContent = data.preview;
                        el('attachment').textContent = data.attachment ? '(' + data.attachment + ' is attached)' : '';
                        if (!touched && data.to) { form.to.value = data.to; }
                        const warning = el('warning');
                        warning.classList.toggle('d-none', !!data.to || touched);
                        warning.textContent = data.to ? '' : 'There is no email address on file for ' + (data.name || 'this contact') + '. Type one above, and add it to their master record so it fills in next time.';
                        el('send').disabled = false;
                    } catch (error) {
                        el('subject').textContent = '-';
                        el('preview').textContent = error.message;
                        el('send').disabled = true;
                    }
                }

                modal.addEventListener('show.bs.modal', (event) => {
                    const button = event.relatedTarget;
                    current = { context: button.dataset.mailContext, id: button.dataset.mailId, key: button.dataset.mailKey };
                    form.context.value = current.context; form.id.value = current.id; form.key.value = current.key;
                    form.to.value = ''; form.note.value = ''; touched = false;
                    el('title').textContent = button.dataset.mailName;
                    el('subject').textContent = '...'; el('preview').textContent = '...';
                    el('send').disabled = true;
                    load();
                });
                form.to.addEventListener('input', () => { touched = true; });
                form.note.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 400); });
            })();
        </script>
    @endpush
@endonce
