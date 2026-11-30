<?php

namespace App\Http\Controllers;

use App\Models\ImportBatch;
use App\Services\Imports\MasterImporter;
use App\Support\MasterRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Loading masters from an Excel or CSV sheet, with a per-row report of what went in and what did not. */
class ImportController extends Controller
{
    public function __construct(private MasterImporter $importer)
    {
    }

    public function index(): View
    {
        $user = request()->user();

        abort_unless(MasterDataController::anyMasterPermission($user, 'create'), 403);

        // Only the masters this user may create are offered, matching the Master Data index.
        $masters = collect(MasterImporter::importable())
            ->filter(fn ($c) => $user->hasPermission("{$c['permission']}.create"))
            ->map(fn ($c, $key) => ['key' => $key, 'label' => $c['label'], 'group' => $c['group']])
            ->groupBy('group');

        return view('imports.index', [
            'masters' => $masters,
            'batches' => ImportBatch::with('user')->latest('id')->limit(15)->get(),
        ]);
    }

    public function template(string $master)
    {
        abort_unless(isset(MasterImporter::importable()[$master]), 404);
        $this->authorize(MasterRegistry::find($master)['permission'] . '.create');

        $path = tempnam(sys_get_temp_dir(), 'tpl');
        $this->importer->templateTo($master, $path);

        return response()->download($path, "{$master}-import-template.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'master' => ['required', 'string'],
            'file' => ['required', 'file', 'max:200', 'mimes:xlsx,csv,txt'],
        ]);

        abort_unless(isset(MasterImporter::importable()[$data['master']]), 404);
        $this->authorize(MasterRegistry::find($data['master'])['permission'] . '.create');

        $file = $request->file('file');
        $batch = $this->importer->import(
            $data['master'],
            $file->getRealPath(),
            $file->getClientOriginalName(),
            $request->boolean('check_only'),
            $request->user()->id
        );

        return redirect()->route('imports.show', $batch);
    }

    public function show(ImportBatch $batch): View
    {
        $config = MasterRegistry::find($batch->master);
        $this->authorize(($config['permission'] ?? 'masters_reference') . '.create');

        return view('imports.show', [
            'batch' => $batch->load('user'),
            'config' => $config,
        ]);
    }
}
