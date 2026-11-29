<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Purok;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PurokController extends Controller
{
    public function __construct(
        protected AuditLogger $audit
    ) {}

    public function index(): View
    {
        $puroks = Purok::query()
            ->withCount('reports')
            ->selectRaw('id, name, is_active, code, boundary_geometry IS NOT NULL AS has_boundary')
            ->orderBy('is_active', 'desc')
            ->orderBy('name')
            ->get();

        return view('admin.settings.puroks.index', compact('puroks'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:puroks,name'],
        ]);

        $purok = Purok::create([
            'name' => trim($validated['name']),
        ]);

        $this->audit->log($request->user(), 'purok.created', $purok, [], $purok->toArray());

        return redirect()->route('admin.puroks.index')->with('success', "Purok / Zone \"{$purok->name}\" added.");
    }

    public function update(Request $request, Purok $purok): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('puroks', 'name')->ignore($purok->id)],
        ]);

        $old = $purok->only(['name']);
        $purok->update(['name' => trim($validated['name'])]);

        $this->audit->log($request->user(), 'purok.updated', $purok, $old, $purok->only(['name']));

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
