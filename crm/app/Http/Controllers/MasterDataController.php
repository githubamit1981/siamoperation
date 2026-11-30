<?php

namespace App\Http\Controllers;

use App\Models\MasterShipment;
use App\Support\MasterRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Serves every master-data screen from MasterRegistry, so list, create, edit
 * and delete behave identically across all of them.
 */
class MasterDataController extends Controller
{
    public function index(): View
    {
        $user = request()->user();

        // A role only sees the groups it has been given (masters_parties.view, masters_fleet.view, ...).
        $groups = collect(MasterRegistry::grouped())
            ->filter(fn ($masters, $group) => $user->hasPermission(MasterRegistry::PERMISSION_GROUPS[$group] . '.view'))
            ->all();

        $masterBills = $this->masterBills($user);

        abort_if(empty($groups) && ! $masterBills, 403);

        // Row counts make the index useful as a data-health overview.
        $summary = ['masters' => 0, 'records' => 0, 'empty' => 0, 'inactive' => 0];

        foreach ($groups as $group => $masters) {
            foreach ($masters as $key => $master) {
                $count = $master['model']::count();
                $inactive = array_key_exists('is_active', $master['fields'])
                    ? $master['model']::where('is_active', false)->count()
                    : 0;

                $groups[$group][$key]['count'] = $count;
                $groups[$group][$key]['inactive'] = $inactive;

                $summary['masters']++;
                $summary['records'] += $count;
                $summary['inactive'] += $inactive;
                $summary['empty'] += $count === 0 ? 1 : 0;
            }
        }

        $canImportAny = self::anyMasterPermission($user, 'create');

        return view('masters.index', compact('groups', 'summary', 'canImportAny', 'masterBills'));
    }

    /**
     * The Sea / Air / Rail master bills (MBL / MAWB) card: not reference data, but kept on this page in its own area.
     * Shown to whoever may see jobs, counted per mode the user works in; null when there is nothing for them.
     */
    private function masterBills($user): ?array
    {
        if (! $user->hasPermission('jobs.view')) {
            return null;
        }

        $modes = MasterShipment::MODES;
        if ($user->isOperationScoped()) {
            $modes = array_intersect_key($modes, array_flip($user->allowedOperationTypes()));
        }
        if ($modes === []) {
            return null;
        }

        $counts = MasterShipment::query()->visibleTo($user)
            ->selectRaw('mode, COUNT(*) AS total, SUM(status = ?) AS open_count', ['open'])
            ->groupBy('mode')->get()->keyBy('mode');

        return collect($modes)->map(fn ($label, $mode) => [
            'label' => $label,
            'total' => (int) ($counts[$mode]->total ?? 0),
            'open' => (int) ($counts[$mode]->open_count ?? 0),
        ])->all();
    }

    public function list(Request $request, string $master): View
    {
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.view');

        $query = $config['model']::query()->with($config['with'] ?? []);

        if ($request->filled('q') && ! empty($config['search'])) {
            $term = trim($request->input('q'));

            $query->where(function ($q) use ($config, $term) {
                foreach ($config['search'] as $column) {
                    $q->orWhere($column, 'like', "%{$term}%");
                }
            });
        }

        if (! empty($config['approvable']) && in_array($request->input('status'), ['pending', 'rejected'], true)) {
            $query->where('approval_status', $request->input('status'));
        }

        $sortable = array_keys($config['fields']);
        $sort = in_array($request->input('sort'), $sortable, true) ? $request->input('sort') : null;

        $records = $query
            ->when($sort, fn ($q) => $q->orderBy($sort, $request->input('dir') === 'desc' ? 'desc' : 'asc'))
            // Reference lists read best alphabetically; fall back to newest first.
            ->when(! $sort && isset($config['order']), fn ($q) => $q->orderBy(...$config['order']))
            ->when(! $sort && ! isset($config['order']), function ($q) use ($config) {
                foreach (['name', 'code', 'vehicle_no', 'text'] as $column) {
                    if (array_key_exists($column, $config['fields'])) {
                        return $q->orderBy($column);
                    }
                }

                return $q->latest('id');
            })
            ->paginate(\App\Support\Pager::size(25))
            ->withQueryString();

        return view('masters.list', [
            'master' => $master,
            'config' => $config,
            'records' => $records,
        ]);
    }

    public function create(string $master): View|RedirectResponse
    {
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.create');

        if (! MasterRegistry::allows($config, 'create')) {
            return redirect()->route('masters.list', $master)->with('warning', $config['restricted_note'] ?? 'New records cannot be added to this list by hand.');
        }

        return view('masters.form', [
            'master' => $master,
            'config' => $config,
            'record' => new $config['model'],
            'options' => $this->options($config),
            'countryIso' => $this->countryIso($config),
        ]);
    }

    public function store(Request $request, string $master): RedirectResponse
    {
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.create');

        if (! MasterRegistry::allows($config, 'create')) {
            return redirect()->route('masters.list', $master)->with('warning', $config['restricted_note'] ?? 'New records cannot be added to this list by hand.');
        }
        $data = $this->validated($request, $config);

        // Rates and similar records remember who entered them.
        if (in_array('created_by', (new $config['model'])->getFillable(), true)) {
            $data['created_by'] = $request->user()->id;
        }

        $config['model']::create($data);

        return redirect()->route('masters.list', $master)
            ->with('success', "{$config['singular']} created.");
    }

    /** The masters the job, LR and quotation forms can add to from their "+" buttons, without leaving the half-filled form. */
    public const QUICK_ADD = ['customers', 'consignees', 'projects', 'cargoes', 'vehicle-types', 'charge-heads', 'vendors', 'locations', 'incoterms'];

    /**
     * The "+" beside a job form picker: the same rules, numbering and approval as the master's own form, answered
     * as JSON so the browser can add the new record to the picker and keep everything already typed on the job.
     * A name already on the list is offered back instead of being entered twice.
     */
    public function quickStore(Request $request, string $master): JsonResponse
    {
        abort_unless(in_array($master, self::QUICK_ADD, true), 404);
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.create');

        $existing = $config['model']::whereRaw('LOWER(name) = ?', [mb_strtolower(trim((string) $request->input('name')))])->first();

        if ($existing && $request->filled('name')) {
            return $existing->is_active
                ? response()->json(['message' => "\"{$existing->name}\" is already on the list, so it has been selected.", 'option' => $this->quickOption($existing), 'created' => false])
                : response()->json(['message' => "\"{$existing->name}\" is already on the list but is not active yet (waiting for approval, or switched off), so it cannot be picked."], 409);
        }

        if ($master === 'incoterms' && $request->filled('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }

        $data = $this->validated($request, $config);

        if (in_array('created_by', (new $config['model'])->getFillable(), true)) {
            $data['created_by'] = $request->user()->id;
        }

        $record = $config['model']::create($data);

        if (! $record->is_active) {
            return response()->json([
                'message' => "{$config['singular']} \"{$record->name}\" has been saved and sent for approval. It can be picked here once it is approved.",
                'option' => null,
                'created' => true,
            ], 201);
        }

        return response()->json([
            'message' => "{$config['singular']} \"{$record->name}\" added and selected.",
            'option' => $this->quickOption($record),
            'created' => true,
        ], 201);
    }

    /**
     * The picker text matches the job form's own options; a charge head also carries its default basis, which a quotation
     * line takes when the head is picked.
     *
     * @return array{id: int, label: string, name: string, basis?: string}
     */
    private function quickOption(Model $record): array
    {
        // An incoterm reads as its pickers show it: "FOB — Free On Board".
        $label = $record instanceof \App\Models\Incoterm ? strtoupper((string) $record->code) . ' — ' . $record->name : $record->name;

        if (filled($record->sanction_status ?? null) && $record->sanction_status !== 'clear') {
            $label .= ' — ' . strtoupper($record->sanction_status);
        } elseif (filled($record->policy ?? null) && $record->policy !== 'free') {
            $label .= ' — ' . strtoupper($record->policy);
        }

        return ['id' => $record->id, 'label' => $label, 'name' => $record->name]
            + (filled($record->default_basis ?? null) ? ['basis' => $record->default_basis] : []);
    }

    public function edit(string $master, int $id): View|RedirectResponse
    {
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.edit');

        if (! MasterRegistry::allows($config, 'edit')) {
            return redirect()->route('masters.list', $master)->with('warning', $config['restricted_note'] ?? 'The records in this list cannot be edited.');
        }

        $record = $config['model']::findOrFail($id);

        return view('masters.form', [
            'master' => $master,
            'config' => $config,
            'record' => $record,
            'options' => $this->options($config),
            'countryIso' => $this->countryIso($config),
            'partyDocuments' => ! empty($config['documents']) ? $record->documents()->with(['documentType', 'uploader'])->latest()->get() : null,
            'partyDocumentTypes' => ! empty($config['documents']) ? \App\Models\DocumentType::where('for_parties', true)->where('is_active', true)->orderBy('name')->pluck('name', 'id') : null,
        ]);
    }

    public function update(Request $request, string $master, int $id): RedirectResponse
    {
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.edit');

        if (! MasterRegistry::allows($config, 'edit')) {
            return redirect()->route('masters.list', $master)->with('warning', $config['restricted_note'] ?? 'The records in this list cannot be edited.');
        }
        $record = $config['model']::findOrFail($id);

        $record->update($this->validated($request, $config, $record));

        return redirect()->route('masters.list', $master)
            ->with('success', "{$config['singular']} updated.");
    }

    /** Masters soft-delete, so an archived row keeps its history on old jobs. */
    public function destroy(string $master, int $id): RedirectResponse
    {
        $config = $this->config($master);
        $this->authorize($config['permission'] . '.delete');

        if (! MasterRegistry::allows($config, 'delete')) {
            return redirect()->route('masters.list', $master)->with('warning', $config['restricted_note'] ?? 'Records in this list are never deleted. Untick Active instead.');
        }

        if ($usedBy = $this->deleteBlockedBy($config, $id)) {
            return redirect()->route('masters.list', $master)
                ->with('warning', "This {$config['singular']} cannot be deleted: it is still used by {$usedBy}. " . ($config['restricted_note'] ?? 'Untick Active instead.'));
        }

        $config['model']::findOrFail($id)->delete();

        return redirect()->route('masters.list', $master)
            ->with('success', "{$config['singular']} archived.");
    }

    /**
     * For a master that names dependent tables in 'delete_guard' (e.g. Company Entities: jobs, invoices,
     * quotations, ...), refuses to delete a row that anything still points to, naming what is still using
     * it - rather than either always refusing (even once nothing depends on it any more) or silently
     * orphaning whatever referenced it.
     */
    private function deleteBlockedBy(array $config, int $id): ?string
    {
        $using = [];

        foreach ($config['delete_guard'] ?? [] as $guard) {
            $count = \Illuminate\Support\Facades\DB::table($guard['table'])->where($guard['column'], $id)->count();

            if ($count > 0) {
                $using[] = $count . ' ' . \Illuminate\Support\Str::plural($guard['label'], $count);
            }
        }

        return $using ? implode(', ', $using) : null;
    }

    // ------------------------------------------------------------------ helpers

    /** Whether the user holds `{action}` on any Master Data group at all, e.g. to show the Import button. */
    public static function anyMasterPermission($user, string $action): bool
    {
        foreach (MasterRegistry::PERMISSION_GROUPS as $permission) {
            if ($user->hasPermission("{$permission}.{$action}")) {
                return true;
            }
        }

        return false;
    }

    private function config(string $master): array
    {
        $config = MasterRegistry::find($master);

        abort_if(! $config, 404, 'Unknown master.');

        return $config;
    }

    private function validated(Request $request, array $config, ?Model $record = null): array
    {
        $data = $request->validate(MasterRegistry::rules($config, $record));

        foreach (['gstin', 'pan'] as $id) {
            if (isset($data[$id])) {
                $data[$id] = strtoupper(trim($data[$id]));
            }
        }

        // A party's Udyam number is kept in one form; a billing entity's is free text printed as typed.
        if (isset($data['udyam_no']) && str_contains($config['fields']['udyam_no']['rules'] ?? '', 'udyam')) {
            $data['udyam_no'] = \App\Support\TaxIds::normaliseUdyam($data['udyam_no']);
        }

        // Unchecked boxes are absent from the payload, so they are normalised here.
        foreach ($config['fields'] as $field => $meta) {
            if (($meta['type'] ?? null) === 'checkbox') {
                $data[$field] = $request->boolean($field);
            }

            // Typed as a plain state name (so it can be entered freely, or picked from a suggestion), but the
            // column is a foreign key: matched to an existing state for that country, or a new one is added
            // to the States & Provinces master. Never blocks the save over a state nobody has entered yet.
            if (($meta['type'] ?? null) === 'geo-state' && array_key_exists($field, $data)) {
                $countryField = $meta['country_field'] ?? 'country_id';
                $countryId = $data[$countryField] ?? $record?->{$countryField};
                $geoCode = $request->input("{$field}_geocode");
                $data[$field] = \App\Models\CountryState::resolveByName($data[$field], $countryId, $geoCode);
            }

            // A new record's code (Customer, Vendor, Agent) is assigned from its own numbering series -
            // read-only on screen, so this only ever fires on create, and only when nothing was already
            // given (e.g. an imported sheet may still carry a real code from a legacy system).
            if (($meta['type'] ?? null) === 'auto-code' && ! $record && blank($data[$field] ?? null)) {
                $sequence = $meta['sequence'];
                $data[$field] = \App\Models\NumberSequence::nextFor($sequence['type'], null, null, null, [
                    'prefix' => $sequence['prefix'], 'format' => $sequence['format'], 'padding' => $sequence['padding'],
                ]);
            }
        }

        if (! empty($config['approvable'])) {
            $data = $this->applyApproval($request, $data, $config, $record);
        }

        return $this->withColumnDefaults($data, $config, $record);
    }

    /**
     * Only someone with `{permission}.approve` may finalise a Customer, Vendor, Consignee, Agent or Project
     * (F-PARTY-APPROVE). Adding or changing one is otherwise fine for anyone with edit rights, but a record
     * that is not yet approved cannot be active - every picker across the app already filters on
     * `is_active`, so it is simply not offered anywhere until approved.
     *
     * Whoever can approve finalises a record the moment they touch it, on create or edit alike - that is
     * also PartyApprovalController's Approve button, just reached through the ordinary save instead of a
     * separate click. Editing an already-approved record never revisits its approval; anyone who cannot
     * approve just cannot switch a still-pending or rejected one active through the ordinary edit form.
     */
    private function applyApproval(Request $request, array $data, array $config, ?Model $record): array
    {
        $canApprove = $request->user()->hasPermission($config['permission'] . '.approve');

        if ($canApprove && (! $record || ! $record->isApproved())) {
            $data['approval_status'] = 'approved';
            $data['approved_by'] = $request->user()->id;
            $data['approved_at'] = now();
            $data['rejection_reason'] = null;
            // Finalising always switches it on too - the Active box is not shown to build suspense over,
            // only shown at all so an approver can deactivate an already-approved record later if they want to.
            $data['is_active'] = true;

            return $data;
        }

        if (! $record) {
            $data['approval_status'] = 'pending';
            $data['is_active'] = false;

            return $data;
        }

        if (! $record->isApproved()) {
            $data['is_active'] = false;
        }

        return $data;
    }

    /**
     * A field marked "nullable" here is only ever nullable on the *form* - left blank, it validates fine.
     * Several underlying columns are NOT NULL with their own default (e.g. a credit limit defaults to 0,
     * never to no value at all), so passing an explicit null for one of those fails at the database with
     * "column cannot be null", even though the form accepted it. This finds every such column generically
     * (so a future field with the same shape is covered automatically) and, for a blank one: on create,
     * drops it from the insert so the database's own default applies, exactly as if never on the form; on
     * edit, sets it to that same default explicitly, so clearing a field resets it rather than being ignored.
     */
    private function withColumnDefaults(array $data, array $config, ?Model $record): array
    {
        $table = (new $config['model'])->getTable();

        foreach (\Illuminate\Support\Facades\Schema::getColumns($table) as $column) {
            $field = $column['name'];

            if (! array_key_exists($field, $data) || $data[$field] !== null || $column['nullable'] || $column['default'] === null) {
                continue;
            }

            if ($record) {
                $data[$field] = preg_match("/^'(.*)'$/s", (string) $column['default'], $m) ? $m[1] : $column['default'];
            } else {
                unset($data[$field]);
            }
        }

        return $data;
    }

    /** Resolves select options that the registry declares as a model class. */
    private function options(array $config): array
    {
        $options = [];

        foreach ($config['fields'] as $field => $meta) {
            if (($meta['type'] ?? null) !== 'select' || ! isset($meta['options'])) {
                continue;
            }

            $model = $meta['options'];
            $labelColumn = MasterRegistry::labelColumn($model, $meta['label_column'] ?? null);

            $options[$field] = $model::query()
                // A field may narrow its list, e.g. an account manager is chosen from active staff only.
                ->when(isset($meta['where']), fn ($q) => $q->where($meta['where']))
                ->when(
                    in_array('is_active', (new $model)->getFillable(), true),
                    fn ($q) => $q->orderByDesc('is_active')
                )
                ->orderBy($labelColumn)
                ->limit(2000)
                ->pluck($labelColumn, 'id');
        }

        return $options;
    }

    /**
     * Every country's ISO2 code by id, for the country_id select's options - the state/city suggestion boxes
     * need the 2-letter code GeoNames expects, not the local row id. Only fetched when the form has that select.
     */
    private function countryIso(array $config): ?\Illuminate\Support\Collection
    {
        $hasCountrySelect = collect($config['fields'])->contains(
            fn ($meta, $field) => $field === 'country_id' && ($meta['type'] ?? null) === 'select'
        );

        return $hasCountrySelect ? \App\Models\Country::pluck('iso2', 'id') : null;
    }
}
