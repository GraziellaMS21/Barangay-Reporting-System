@extends('layouts.admin')

@section('title', 'Import Official Boundary GeoJSON')
@section('page-heading', 'Import Official Boundaries')

@section('content')
<div class="max-w-3xl space-y-6">
    <x-ui.page-header
        title="Import Official Boundary GeoJSON"
        subtitle="Upload authoritative barangay and purok boundaries from city or municipal GIS planning authorities (RFC 7946 EPSG:4326).">
        <x-slot:actions>
            <a href="{{ route('admin.boundaries.index') }}" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 transition shadow-sm">
                <i class="fa-solid fa-arrow-left"></i>
                <span>Back to Datasets</span>
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    @if($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <div class="font-semibold mb-1 flex items-center gap-1.5">
                <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
                <span>Please correct the errors below:</span>
            </div>
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-ui.card>
        <form action="{{ route('admin.boundaries.store') }}" method="POST" enctype="multipart/form-data" class="p-6 space-y-6">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="version" class="block text-xs font-semibold text-slate-700 mb-1">
                        Dataset Version / Release Identifier <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        name="version"
                        id="version"
                        required
                        placeholder="e.g. 2026.Q4-OFFICIAL, v2.1-CLUP"
                        value="{{ old('version') }}"
                        class="w-full text-sm rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500"
                    >
                    <p class="text-[11px] text-slate-500 mt-1">Unique version tag for auditability and rollback tracking.</p>
                </div>

                <div>
                    <label for="received_date" class="block text-xs font-semibold text-slate-700 mb-1">
                        Date Received / Issued <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="date"
                        name="received_date"
                        id="received_date"
                        required
                        value="{{ old('received_date', now()->format('Y-m-d')) }}"
                        class="w-full text-sm rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500"
                    >
                </div>
            </div>

            <div>
                <label for="source_authority" class="block text-xs font-semibold text-slate-700 mb-1">
                    Authoritative Sourcing Agency / Authority <span class="text-rose-500">*</span>
                </label>
                <input
                    type="text"
                    name="source_authority"
                    id="source_authority"
                    required
                    placeholder="e.g. City Planning and Development Office (CPDO), City Assessor's GIS Division"
                    value="{{ old('source_authority') }}"
                    class="w-full text-sm rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500"
                >
            </div>

            <div>
                <label for="geojson_file" class="block text-xs font-semibold text-slate-700 mb-1">
                    Authoritative GeoJSON File (.geojson or .json) <span class="text-rose-500">*</span>
                </label>
                <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-slate-300 border-dashed rounded-xl hover:border-indigo-400 transition bg-slate-50/50">
                    <div class="space-y-1 text-center">
                        <i class="fa-solid fa-file-code text-3xl text-slate-400 mb-2"></i>
                        <div class="flex text-xs text-slate-600 justify-center">
                            <label for="geojson_file" class="relative cursor-pointer bg-white rounded-md font-semibold text-indigo-600 hover:text-indigo-500 focus-within:outline-none focus-within:ring-2 focus-within:ring-offset-2 focus-within:ring-indigo-500 px-2 py-0.5 border border-slate-200 shadow-sm">
                                <span>Choose GeoJSON file</span>
                                <input id="geojson_file" name="geojson_file" type="file" accept=".geojson,.json,application/geo+json,application/json" class="sr-only" required>
                            </label>
                        </div>
                        <p class="text-[11px] text-slate-500">FeatureCollection with Polygon or MultiPolygon geometries (Up to 10MB)</p>
                    </div>
                </div>
            </div>

            <div>
                <label for="notes" class="block text-xs font-semibold text-slate-700 mb-1">
                    Administrative Notes / Remarks
                </label>
                <textarea
                    name="notes"
                    id="notes"
                    rows="3"
                    placeholder="Reference ordinance numbers, executive orders, or boundary survey notes..."
                    class="w-full text-sm rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500"
                >{{ old('notes') }}</textarea>
            </div>

            <div class="p-4 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 text-xs space-y-1">
                <div class="font-semibold flex items-center gap-1.5">
                    <i class="fa-solid fa-circle-info text-blue-600"></i>
                    <span>Pre-Activation Validation Rules (Pure-PHP GeoJSON Engine)</span>
                </div>
                <ul class="list-disc list-inside space-y-0.5 text-blue-800">
                    <li>Must be a valid GeoJSON <code>FeatureCollection</code> with coordinate system EPSG:4326 (WGS84).</li>
                    <li>Coordinates must be ordered as <code>[longitude, latitude]</code> and form closed rings.</li>
                    <li>Each feature should have <code>code</code> or <code>purok_code</code> matching canonical Purok codes in system administration.</li>
                    <li>Uploading will validate and preview the dataset; official activation is non-destructive and requires a subsequent confirmation step.</li>
                </ul>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
                <a href="{{ route('admin.boundaries.index') }}" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 transition">
                    Cancel
                </a>
                <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition shadow-sm">
                    <i class="fa-solid fa-upload"></i>
                    <span>Upload & Validate</span>
                </button>
            </div>
        </form>
    </x-ui.card>
</div>
@endsection
