@extends('layouts.admin')

@section('title', 'Puroks & Zones')
@section('page-heading', 'Puroks & Zones')

@section('content')
<div class="w-full min-w-0 space-y-6">
    <x-ui.page-header
        title="Puroks & Zones"
        subtitle="Manage the official barangay puroks, zones, and GIS boundary polygons used on reports and maps.">
        <x-slot:actions>
            <x-ui.button type="button" variant="primary" onclick="document.getElementById('modal-add-purok').showModal()">
                <i class="fa-solid fa-plus text-xs mr-1.5"></i>
                <span>Add Purok / Zone</span>
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $activeTab = $tab ?? 'puroks';
        $activeDataset = $activeDataset ?? null;
        $datasets = $datasets ?? collect();
        $selectedDataset = $selectedDataset ?? null;
    @endphp

    {{-- Section Tabs --}}
    <div class="flex items-center gap-1 border-b border-slate-200" role="tablist">
        <button type="button" role="tab"
            data-purok-tab="puroks"
            aria-selected="{{ $activeTab === 'puroks' ? 'true' : 'false' }}"
            class="purok-tab-btn px-4 py-2.5 text-sm font-semibold border-b-2 transition-colors {{ $activeTab === 'puroks' ? 'border-blue-600 text-blue-700' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            <i class="fa-solid fa-map-pin mr-1.5 text-xs"></i> Puroks &amp; Zones ({{ $puroks->count() }})
        </button>
        <button type="button" role="tab"
            data-purok-tab="boundaries"
            aria-selected="{{ $activeTab === 'boundaries' ? 'true' : 'false' }}"
            class="purok-tab-btn px-4 py-2.5 text-sm font-semibold border-b-2 transition-colors {{ $activeTab === 'boundaries' ? 'border-blue-600 text-blue-700' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
            <i class="fa-solid fa-draw-polygon mr-1.5 text-xs"></i> Boundary Data
            @if($activeDataset)
                <span class="ml-1.5 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ $activeDataset->version }}</span>
            @else
                <span class="ml-1.5 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">Provisional</span>
            @endif
        </button>
    </div>

    <div id="panel-puroks" class="{{ $activeTab !== 'puroks' ? 'hidden' : '' }}">
    <x-ui.card>
        <div class="overflow-hidden">
            <table class="w-full text-left border-collapse text-sm responsive-card-table">
                <thead>
                    <tr class="border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase tracking-wider bg-slate-50/50">
                        <th class="py-3 px-4 w-36">Canonical Code</th>
                        <th class="py-3 px-4">Purok / Zone Name</th>
                        <th class="py-3 px-4 w-28">Status</th>
                        <th class="py-3 px-4 w-32">Boundary</th>
                        <th class="py-3 px-4 w-24">Reports</th>
                        <th class="py-3 px-4 w-28">Last Updated</th>
                        <th class="py-3 px-4 w-44 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($puroks as $purok)
                        <tr class="hover:bg-slate-50/80 transition-colors {{ $purok->is_active ? '' : 'opacity-60' }}">
                            <td data-label="Canonical Code" class="py-3.5 px-4 font-mono text-xs">
                                <span class="bg-slate-100 text-slate-700 px-2 py-0.5 rounded border border-slate-200 font-bold">
                                    {{ $purok->code }}
                                </span>
                            </td>
                            <td data-label="Purok / Zone Name" class="py-3.5 px-4 font-semibold text-slate-900">
                                {{ $purok->name }}
                            </td>
                            <td data-label="Status" class="py-3.5 px-4 text-xs">
                                @if($purok->is_active)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">
                                        <i class="fa-solid fa-circle text-[8px]"></i> Active
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-500">
                                        <i class="fa-solid fa-circle text-[8px]"></i> Inactive
                                    </span>
                                @endif
                            </td>
                            <td data-label="Boundary" class="py-3.5 px-4 text-xs text-slate-500">
                                {{-- "Provisional" = geometry is present but sourced from mock prototype.
                                     Official GIS boundaries will activate via TR6.3 dataset import. --}}
                                @if($purok->has_boundary)
                                    @if($activeDataset)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200" title="Official boundary from {{ $activeDataset->version }}">
                                            <i class="fa-solid fa-draw-polygon text-emerald-600"></i> Official
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200" title="Provisional GIS geometry">
                                            <i class="fa-solid fa-draw-polygon text-amber-600"></i> Provisional
                                        </span>
                                    @endif
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-500 border border-slate-200">
                                        <i class="fa-solid fa-ban text-slate-400"></i> None
                                    </span>
                                @endif
                            </td>
                            <td data-label="Reports" class="py-3.5 px-4 text-xs text-slate-600 font-medium">
                                {{ $purok->reports_count }}
                            </td>
                            <td data-label="Last Updated" class="py-3.5 px-4 text-xs text-slate-500">
                                {{ $purok->updated_at?->format('M d, Y') ?? '—' }}
                            </td>
                            <td data-label="Actions" class="py-3.5 px-4 text-right space-x-2.5">
                                <button type="button"
                                    onclick="openEditPurok({{ $purok->id }}, @js($purok->name), @js($purok->code))"
                                    class="text-xs font-semibold text-blue-600 hover:text-blue-800 hover:underline">
                                    Edit
                                </button>

                                {{-- Deactivate/Activate with confirmation. Deactivating stops new
                                     auto-detection (BoundaryService filters is_active=true only). --}}
                                <form method="POST"
                                      action="{{ route('admin.puroks.toggle-active', $purok) }}"
                                      class="inline"
                                      onsubmit="return confirm(@js(($purok->is_active ? 'Deactivate' : 'Activate').' "'.$purok->name.'"? '.($purok->is_active ? 'New reports will no longer be auto-tagged to this Purok.' : 'This Purok will be selectable again and auto-tagging will resume.')))">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="text-xs font-semibold {{ $purok->is_active ? 'text-amber-600 hover:text-amber-800' : 'text-emerald-600 hover:text-emerald-800' }} hover:underline">
                                        {{ $purok->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </form>

                                @if($purok->reports_count === 0)
                                    <form method="POST" action="{{ route('admin.puroks.destroy', $purok) }}" class="inline" onsubmit="return confirm('Permanently remove this purok?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-semibold text-rose-600 hover:text-rose-800 hover:underline">
                                            Delete
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400 text-sm">
                                No puroks or zones configured yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
    </div>

    {{-- Boundary Data Tab --}}
    <div id="panel-boundaries" class="space-y-6 {{ $activeTab !== 'boundaries' ? 'hidden' : '' }}">
        {{-- Active Status Banner --}}
        <div class="rounded-xl border p-4 flex flex-wrap items-center justify-between gap-3 {{ $activeDataset ? 'bg-emerald-50/70 border-emerald-200' : 'bg-amber-50/70 border-amber-200' }}">
            <div class="flex items-start gap-3">
                <div class="mt-0.5 flex h-9 w-9 items-center justify-center rounded-lg {{ $activeDataset ? 'bg-emerald-600 text-white' : 'bg-amber-500 text-white' }}">
                    <i class="fa-solid {{ $activeDataset ? 'fa-shield-check' : 'fa-draw-polygon' }}"></i>
                </div>
                <div>
                    @if($activeDataset)
                        <div class="text-sm font-bold text-emerald-950">Active Boundary Dataset: {{ $activeDataset->version }}</div>
                        <p class="text-xs text-emerald-800 m-0">
                            Source: {{ $activeDataset->source_authority }} · {{ $activeDataset->feature_count }} feature(s) · Activated {{ $activeDataset->activated_at?->format('M d, Y h:i A') ?? '—' }}
                        </p>
                    @else
                        <div class="text-sm font-bold text-amber-950">Provisional / Prototype Boundaries Active</div>
                        <p class="text-xs text-amber-800 m-0">
                            Upload a GeoJSON or CSV boundary dataset below and activate it to replace provisional polygons.
                        </p>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.puroks.boundaries.template.csv', ['mode' => 'blank']) }}"
                   data-turbo="false" data-no-loading data-boundary-download="purok-boundaries-blank-template.csv"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-white text-slate-700 border border-slate-300 hover:bg-slate-50 shadow-xs">
                    <i class="fa-solid fa-file-csv text-slate-500"></i> Download Blank CSV Template
                </a>
                <a href="{{ route('admin.puroks.boundaries.template.csv') }}"
                   data-turbo="false" data-no-loading data-boundary-download="purok-boundaries-template.csv"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-white text-slate-700 border border-slate-300 hover:bg-slate-50 shadow-xs">
                    <i class="fa-solid fa-file-export text-emerald-600"></i> Download CSV Template (Current)
                </a>
                <a href="{{ route('admin.puroks.boundaries.template.geojson') }}"
                   data-turbo="false" data-no-loading data-boundary-download="purok-boundaries-template.geojson"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-white text-slate-700 border border-slate-300 hover:bg-slate-50 shadow-xs">
                    <i class="fa-solid fa-code text-indigo-600"></i> Download GeoJSON Template
                </a>
            </div>
        </div>

        {{-- Upload Form --}}
        <x-ui.card>
            <div class="border-b border-slate-100 pb-3 mb-4">
                <h2 class="text-base font-bold text-slate-900">Upload Boundary Dataset</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Accepts <strong>GeoJSON</strong> (<code>.geojson</code>, <code>.json</code>, WGS84 <code>[lng, lat]</code>) or <strong>CSV</strong> (<code>.csv</code>).
                    CSV supports either <code>purok_name, zone_code, boundary_wkt</code> (WKT Polygon) or vertex rows <code>purok_name, vertex_order, latitude, longitude</code>.
                </p>
            </div>

            <form action="{{ route('admin.puroks.boundaries.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div class="md:col-span-2">
                        <label for="boundary_file" class="block text-xs font-bold text-slate-700 mb-1">Boundary File (.geojson, .json, .csv) <span class="text-rose-600">*</span></label>
                        <input id="boundary_file" type="file" name="boundary_file" accept=".geojson,.json,.csv" required
                               class="w-full text-xs text-slate-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 border border-slate-300 rounded-lg p-1 bg-white">
                    </div>
                    <div>
                        <label for="boundary_version" class="block text-xs font-bold text-slate-700 mb-1">Version Label</label>
                        <input id="boundary_version" type="text" name="version" value="{{ old('version') }}" placeholder="Auto (e.g. v{{ now()->format('Ymd') }})"
                               class="w-full rounded-lg border-slate-300 text-xs">
                    </div>
                    <div>
                        <label for="boundary_source" class="block text-xs font-bold text-slate-700 mb-1">Source Authority</label>
                        <input id="boundary_source" type="text" name="source_authority" value="{{ old('source_authority', 'Barangay Calarian GIS') }}"
                               class="w-full rounded-lg border-slate-300 text-xs">
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2">
                    <x-ui.button type="submit" variant="primary">
                        <i class="fa-solid fa-upload text-xs mr-1.5"></i> Upload &amp; Validate
                    </x-ui.button>
                </div>
            </form>
        </x-ui.card>

        {{-- Preview & Validation Panel for Selected Dataset --}}
        @if($selectedDataset)
            @php
                $report = $selectedDataset->validation_report ?? [];
                $blocking = $report['blocking_errors'] ?? [];
                $warnings = $report['warnings'] ?? [];
                $summary = $selectedDataset->features_summary ?? [];
                $unmatchedCount = (int) ($report['unmatched_purok_count'] ?? 0);
            @endphp
            <x-ui.card>
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3 mb-4">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">
                            Preview: {{ $selectedDataset->version }}
                            <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $selectedDataset->is_active ? 'bg-emerald-100 text-emerald-800' : ($selectedDataset->hasBlockingErrors() ? 'bg-rose-100 text-rose-800' : 'bg-blue-100 text-blue-800') }}">
                                {{ $selectedDataset->is_active ? 'Active' : ($selectedDataset->hasBlockingErrors() ? 'Invalid' : ucfirst(str_replace('_', ' ', $selectedDataset->status))) }}
                            </span>
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            File: {{ $selectedDataset->source_filename }} · {{ $selectedDataset->feature_count }} feature(s) · Matched: {{ $report['matched_purok_count'] ?? 0 }} · Unmatched: {{ $unmatchedCount }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if(! $selectedDataset->is_active && ! $selectedDataset->hasBlockingErrors())
                            @if($selectedDataset->status === 'superseded')
                                <form method="POST" action="{{ route('admin.puroks.boundaries.rollback', $selectedDataset) }}">
                                    @csrf
                                    <x-ui.button type="submit" variant="secondary">
                                        <i class="fa-solid fa-rotate-left text-xs mr-1"></i> Rollback to This Version
                                    </x-ui.button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.puroks.boundaries.activate', $selectedDataset) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    @if($unmatchedCount > 0)
                                        <select name="unmatched_action" class="rounded-lg border-slate-300 text-xs py-1.5">
                                            <option value="skip">Skip {{ $unmatchedCount }} unmatched purok(s)</option>
                                            <option value="create">Create new Purok(s) for unmatched</option>
                                        </select>
                                    @endif
                                    <x-ui.button type="submit" variant="primary">
                                        <i class="fa-solid fa-check text-xs mr-1"></i> Activate &amp; Apply Boundaries
                                    </x-ui.button>
                                </form>
                            @endif
                        @endif

                        <form method="POST" action="{{ route('admin.puroks.boundaries.destroy', $selectedDataset) }}"
                              onsubmit="return confirm('Delete boundary dataset {{ $selectedDataset->version }}?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-semibold text-rose-600 border border-rose-200 hover:bg-rose-50">
                                <i class="fa-solid fa-trash-can mr-1"></i> Delete
                            </button>
                        </form>
                    </div>
                </div>

                @if(! empty($blocking))
                    <div class="mb-4 rounded-xl bg-rose-50 border border-rose-200 p-3.5 text-xs text-rose-900">
                        <div class="font-bold mb-1"><i class="fa-solid fa-circle-xmark mr-1"></i> Blocking Validation Errors</div>
                        <ul class="list-disc list-inside space-y-0.5 m-0">
                            @foreach($blocking as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if(! empty($warnings))
                    <div class="mb-4 rounded-xl bg-amber-50 border border-amber-200 p-3.5 text-xs text-amber-900">
                        <div class="font-bold mb-1"><i class="fa-solid fa-triangle-exclamation mr-1"></i> Warnings</div>
                        <ul class="list-disc list-inside space-y-0.5 m-0">
                            @foreach($warnings as $warn)
                                <li>{{ $warn }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div>
                        <div id="boundary-preview-map" style="height: 288px; min-height: 288px;" class="w-full h-72 rounded-xl border border-slate-200 bg-slate-50"
                             data-geojson="{{ $selectedDataset->hasBlockingErrors() ? '' : $selectedDataset->raw_geojson }}"
                             data-barangay-geojson="{{ $barangayBoundaryJson ?? '' }}"></div>
                    </div>
                    <div class="overflow-x-auto max-h-72 border border-slate-200 rounded-xl">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold">
                                <tr>
                                    <th class="py-2 px-3">Feature</th>
                                    <th class="py-2 px-3">Matched Purok</th>
                                    <th class="py-2 px-3">Type</th>
                                    <th class="py-2 px-3 text-right">Vertices</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($summary as $feat)
                                    <tr>
                                        <td class="py-2 px-3 font-medium text-slate-800">{{ $feat['declared_name'] ?? $feat['declared_code'] ?? '#'.$feat['index'] }}</td>
                                        <td class="py-2 px-3">
                                            @if(! empty($feat['matched_purok_name']))
                                                <span class="text-emerald-700 font-semibold">{{ $feat['matched_purok_name'] }}</span>
                                            @else
                                                <span class="text-amber-700 italic">Unmatched</span>
                                            @endif
                                        </td>
                                        <td class="py-2 px-3 text-slate-500">{{ $feat['geometry_type'] ?? '—' }}</td>
                                        <td class="py-2 px-3 text-right font-mono text-slate-600">{{ $feat['vertex_count'] ?? 0 }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="py-6 text-center text-slate-400">No valid features parsed.</td></tr>
                                @endforelse
                                @foreach($report['missing_puroks'] ?? [] as $missing)
                                    <tr class="bg-amber-50/70">
                                        <td class="py-2 px-3 font-medium text-amber-900">{{ $missing['name'] }}</td>
                                        <td class="py-2 px-3"><span class="text-amber-700 font-semibold">Missing boundary</span></td>
                                        <td class="py-2 px-3 text-amber-700">—</td>
                                        <td class="py-2 px-3 text-right font-mono text-amber-700">0</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </x-ui.card>
        @endif

        {{-- Dataset History --}}
        @if($datasets->isNotEmpty())
            <x-ui.card>
                <h3 class="text-sm font-bold text-slate-900 mb-3">Uploaded Boundary Datasets</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-500 uppercase font-semibold">
                            <tr>
                                <th class="py-2.5 px-3">Version</th>
                                <th class="py-2.5 px-3">File</th>
                                <th class="py-2.5 px-3">Features</th>
                                <th class="py-2.5 px-3">Status</th>
                                <th class="py-2.5 px-3">Uploaded</th>
                                <th class="py-2.5 px-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($datasets as $ds)
                                <tr class="hover:bg-slate-50 {{ $selectedDataset && $selectedDataset->id === $ds->id ? 'bg-blue-50/40' : '' }}">
                                    <td class="py-2.5 px-3 font-bold text-slate-900">{{ $ds->version }}</td>
                                    <td class="py-2.5 px-3 text-slate-600">{{ $ds->source_filename }}</td>
                                    <td class="py-2.5 px-3">{{ $ds->feature_count }}</td>
                                    <td class="py-2.5 px-3">
                                        @if($ds->is_active)
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-semibold">Active</span>
                                        @elseif($ds->hasBlockingErrors())
                                            <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-semibold">Invalid</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 font-semibold">{{ ucfirst(str_replace('_', ' ', $ds->status)) }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-3 text-slate-500">{{ $ds->created_at?->format('M d, Y') }}</td>
                                    <td class="py-2.5 px-3 text-right space-x-2">
                                        <a href="{{ route('admin.puroks.index', ['tab' => 'boundaries', 'dataset' => $ds->id]) }}"
                                           class="font-semibold text-blue-600 hover:underline">Preview</a>
                                        <form method="POST" action="{{ route('admin.puroks.boundaries.destroy', $ds) }}" class="inline"
                                              onsubmit="return confirm('Delete dataset {{ $ds->version }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="font-semibold text-rose-600 hover:underline">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.card>
        @endif
    </div>
</div>

<!-- Add Modal -->
<dialog id="modal-add-purok" class="rounded-xl shadow-2xl p-0 w-full max-w-md backdrop:bg-slate-900/40">
    <div class="p-6">
        <div class="flex items-center justify-between pb-4 border-b border-slate-100">
            <h3 class="text-lg font-bold text-slate-900">Add Purok / Zone</h3>
            <button type="button" onclick="document.getElementById('modal-add-purok').close()" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form method="POST" action="{{ route('admin.puroks.store') }}" class="mt-4 space-y-4">
            @csrf
            <x-ui.form-field label="Purok / Sitio Name" name="name" required>
                <input type="text" name="name" required placeholder="e.g. Purok 8 - Maharlika"
                    class="w-full rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500" />
            </x-ui.form-field>
            <x-ui.form-field label="Canonical Identifier (Optional)" name="code">
                <input type="text" name="code" placeholder="e.g. purok-8 (auto-generated if empty)"
                    class="w-full rounded-lg border-slate-300 text-sm font-mono focus:border-blue-500 focus:ring-blue-500" />
            </x-ui.form-field>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="secondary" onclick="document.getElementById('modal-add-purok').close()">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary">Save Purok</x-ui.button>
            </div>
        </form>
    </div>
</dialog>

<!-- Edit Modal -->
<dialog id="modal-edit-purok" class="rounded-xl shadow-2xl p-0 w-full max-w-md backdrop:bg-slate-900/40">
    <div class="p-6">
        <div class="flex items-center justify-between pb-4 border-b border-slate-100">
            <h3 class="text-lg font-bold text-slate-900">Edit Purok / Zone</h3>
            <button type="button" onclick="document.getElementById('modal-edit-purok').close()" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form id="form-edit-purok" method="POST" action="" class="mt-4 space-y-4">
            @csrf
            @method('PUT')
            <x-ui.form-field label="Purok / Sitio Name" name="name" required>
                <input type="text" name="name" id="edit-purok-name" required
                    class="w-full rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500" />
            </x-ui.form-field>
            <x-ui.form-field label="Canonical Identifier" name="code">
                <input type="text" name="code" id="edit-purok-code"
                    class="w-full rounded-lg border-slate-300 text-sm font-mono focus:border-blue-500 focus:ring-blue-500" />
            </x-ui.form-field>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="secondary" onclick="document.getElementById('modal-edit-purok').close()">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary">Save Changes</x-ui.button>
            </div>
        </form>
    </div>
</dialog>

<script>
function openEditPurok(id, name, code) {
    const form = document.getElementById('form-edit-purok');
    form.action = "{{ url('/admin/settings/puroks') }}/" + id;
    document.getElementById('edit-purok-name').value = name;
    document.getElementById('edit-purok-code').value = code || '';
    document.getElementById('modal-edit-purok').showModal();
}

(() => {
    function initPuroksPage() {
        const panelPuroks = document.getElementById('panel-puroks');
        const panelBoundaries = document.getElementById('panel-boundaries');
        if (!panelPuroks || !panelBoundaries) return;

        // Safe blob download for CSV/GeoJSON buttons (never leaves loading overlay stuck)
        document.querySelectorAll('[data-boundary-download]').forEach((link) => {
            if (link.dataset.downloadBound) return;
            link.dataset.downloadBound = 'true';
            link.addEventListener('click', async (event) => {
                event.preventDefault();
                if (link.getAttribute('aria-disabled') === 'true') return;
                link.setAttribute('aria-disabled', 'true');
                link.classList.add('opacity-60', 'pointer-events-none');
                try {
                    const res = await fetch(link.href, { headers: { Accept: '*/*' } });
                    if (!res.ok) throw new Error('Download failed (' + res.status + ').');
                    const blob = await res.blob();
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = link.dataset.boundaryDownload || 'purok-boundaries.csv';
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    URL.revokeObjectURL(url);
                } catch (err) {
                    if (typeof window.showToast === 'function') {
                        window.showToast('error', err.message || 'Could not download boundary file.');
                    }
                } finally {
                    if (typeof window.hideLoadingOverlay === 'function') window.hideLoadingOverlay();
                    link.removeAttribute('aria-disabled');
                    link.classList.remove('opacity-60', 'pointer-events-none');
                }
            });
        });

        document.querySelectorAll('.purok-tab-btn').forEach((btn) => {
            if (btn.dataset.tabBound) return;
            btn.dataset.tabBound = 'true';
            btn.addEventListener('click', () => {
                const target = btn.dataset.purokTab;
                document.querySelectorAll('.purok-tab-btn').forEach((b) => {
                    const active = b.dataset.purokTab === target;
                    b.setAttribute('aria-selected', active ? 'true' : 'false');
                    b.classList.toggle('border-blue-600', active);
                    b.classList.toggle('text-blue-700', active);
                    b.classList.toggle('border-transparent', !active);
                    b.classList.toggle('text-slate-500', !active);
                });
                panelPuroks.classList.toggle('hidden', target !== 'puroks');
                panelBoundaries.classList.toggle('hidden', target !== 'boundaries');
                if (target === 'boundaries' && typeof window.refreshBoundaryPreviewMap === 'function') {
                    setTimeout(() => window.refreshBoundaryPreviewMap(), 50);
                }
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initPuroksPage);
    } else {
        initPuroksPage();
    }
    document.addEventListener('turbo:load', initPuroksPage);
})();
</script>
@endsection
