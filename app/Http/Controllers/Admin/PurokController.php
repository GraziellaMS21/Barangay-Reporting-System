<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BoundaryDataset;
use App\Models\Purok;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PurokController extends Controller
{
    public function __construct(
        protected AuditLogger $audit
    ) {}

    public function index(Request $request): View
    {
        $puroks = Purok::query()
            ->withCount('reports')
            ->selectRaw('id, name, is_active, code, updated_at, boundary_geometry IS NOT NULL AS has_boundary')
            ->orderBy('is_active', 'desc')
            ->orderBy('name')
            ->get();

        $activeDataset = BoundaryDataset::with(['activatedBy', 'createdBy'])
            ->where('is_active', true)
            ->first();

        $datasets = BoundaryDataset::with(['activatedBy', 'createdBy'])
            ->latest()
            ->get();

        $selectedDataset = $request->filled('dataset')
            ? $datasets->firstWhere('id', (int) $request->input('dataset'))
            : ($activeDataset ?? $datasets->first());

        $tab = $request->input('tab', $request->filled('dataset') ? 'boundaries' : 'puroks');

        $barangayBoundaryJson = '';
        $path = config('reports.gis.barangay_boundary_path');
        if (is_string($path) && trim($path) !== '' && is_file($path) && is_readable($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                $geom = ($decoded['type'] ?? null) === 'FeatureCollection'
                    ? ($decoded['features'][0]['geometry'] ?? null)
                    : (($decoded['type'] ?? null) === 'Feature' ? ($decoded['geometry'] ?? null) : $decoded);
                if (is_array($geom)) {
                    $barangayBoundaryJson = (string) json_encode($geom, JSON_UNESCAPED_SLASHES);
                }
            }
        }

        return view('admin.settings.puroks.index', compact('puroks', 'activeDataset', 'datasets', 'selectedDataset', 'tab', 'barangayBoundaryJson'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:puroks,name'],
            'code' => ['nullable', 'string', 'max:50', 'alpha_dash', 'unique:puroks,code'],
        ]);

        $payload = ['name' => trim($validated['name'])];
        if (! empty($validated['code'])) {
            $payload['code'] = Str::slug($validated['code']);
        }

        $purok = Purok::create($payload);

        $this->audit->log($request->user(), 'purok.created', $purok, [], $purok->toArray());

        return redirect()->route('admin.puroks.index')->with('success', "Purok / Zone \"{$purok->name}\" added.");
    }

    public function update(Request $request, Purok $purok): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('puroks', 'name')->ignore($purok->id)],
            'code' => ['nullable', 'string', 'max:50', 'alpha_dash', Rule::unique('puroks', 'code')->ignore($purok->id)],
        ]);

        $old = $purok->only(['name', 'code']);
        $updateData = ['name' => trim($validated['name'])];
        if (! empty($validated['code'])) {
            $updateData['code'] = Str::slug($validated['code']);
        }

        $purok->update($updateData);

        $this->audit->log($request->user(), 'purok.updated', $purok, $old, $purok->only(['name', 'code']));

        return redirect()->route('admin.puroks.index')->with('success', "Purok / Zone updated to \"{$purok->name}\".");
    }

    public function toggleActive(Request $request, Purok $purok): RedirectResponse
    {
        $old = ['is_active' => $purok->is_active];
        $newState = ! $purok->is_active;
        $purok->update(['is_active' => $newState]);

        $this->audit->log($request->user(), 'purok.toggled_active', $purok, $old, ['is_active' => $newState]);

        $label = $newState ? 'activated' : 'deactivated';

        return redirect()->route('admin.puroks.index')
            ->with('success', "Purok / Zone \"{$purok->name}\" {$label}.");
    }

    public function destroy(Request $request, Purok $purok): RedirectResponse
    {
        $blocking = [];

        if ($purok->reports()->exists()) {
            $blocking[] = 'reports';
        }

        if (DB::table('reports')->where('resident_purok_id', $purok->id)->exists()) {
            $blocking[] = 'resident review reports';
        }

        if (DB::table('cases')->where('purok_id', $purok->id)->exists()) {
            $blocking[] = 'cases';
        }

        if (DB::table('parties')->where('purok_id', $purok->id)->exists()) {
            $blocking[] = 'parties';
        }

        if (DB::table('blotters')->where('purok_id', $purok->id)->exists()) {
            $blocking[] = 'blotters';
        }

        if (DB::table('complaint_intakes')->where('purok_id', $purok->id)->exists()) {
            $blocking[] = 'complaint intakes';
        }

        if (! empty($blocking)) {
            $details = implode(', ', $blocking);

            return back()->with('error', "Cannot delete \"{$purok->name}\" because it is linked to existing {$details}. Consider deactivating it instead.");
        }

        $old = $purok->toArray();
        $name = $purok->name;
        $purok->delete();

        $this->audit->log($request->user(), 'purok.deleted', $purok, $old, []);

        return redirect()->route('admin.puroks.index')->with('success', "Purok / Zone \"{$name}\" removed.");
    }
}
