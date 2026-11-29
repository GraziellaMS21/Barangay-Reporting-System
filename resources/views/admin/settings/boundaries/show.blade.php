@extends('layouts.admin')

@section('title', 'Inspect Boundary Dataset: ' . $dataset->version)
@section('page-heading', 'Boundary Dataset: ' . $dataset->version)

@section('content')
<div class="max-w-5xl space-y-6">
    <x-ui.page-header
        title="Dataset: {{ $dataset->version }}"
        subtitle="Sourced from {{ $dataset->source_authority }} on {{ $dataset->received_date->format('M d, Y') }}.">
        <x-slot:actions>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.boundaries.index') }}" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 transition shadow-sm">
                    <i class="fa-solid fa-arrow-left"></i>
                    <span>All Datasets</span>
                </a>

                @if(! $dataset->is_active && $dataset->isValid())
                    <form action="{{ route('admin.boundaries.activate', $dataset) }}" method="POST" onsubmit="return confirm('Are you sure you want to officially ACTIVATE dataset \'{{ $dataset->version }}\'? This will atomically replace existing purok boundary polygons in the live system.');">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-emerald-600 rounded-lg hover:bg-emerald-700 transition shadow-sm">
                            <i class="fa-solid fa-shield-check"></i>
                            <span>{{ $dataset->status === 'superseded' ? 'Rollback / Activate This Version' : 'Activate Boundary Dataset' }}</span>
                        </button>
                    </form>
                @endif
            </div>
        </x-slot:actions>
    </x-ui.page-header>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-center gap-2">
            <i class="fa-solid fa-circle-check text-emerald-600"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if(session('warning'))
        <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm flex items-center gap-2">
            <i class="fa-solid fa-triangle-exclamation text-amber-600"></i>
            <span>{{ session('warning') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm flex items-center gap-2">
            <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <!-- Metadata & Activation Status Banner -->
    <x-ui.card>
        <div class="p-6">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-4 border-b border-slate-100">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Lifecycle Status</span>
                        @if($dataset->is_active)
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                <i class="fa-solid fa-circle text-[8px]"></i> Active Official Boundaries
                            </span>
                        @elseif($dataset->status === 'superseded')
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">
                                <i class="fa-solid fa-clock-rotate-left text-[10px]"></i> Superseded (Historical / Rollback Candidate)
                            </span>
                        @elseif($dataset->status === 'rejected')
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-800">
                                <i class="fa-solid fa-ban text-[10px]"></i> Rejected (Blocking Errors)
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                <i class="fa-solid fa-hourglass-half text-[10px]"></i> Pending Review
                            </span>
                        @endif
                    </div>
                    <div class="text-lg font-bold text-slate-900">{{ $dataset->version }}</div>
                    <div class="text-xs text-slate-500 font-mono">{{ $dataset->source_filename }}</div>
                </div>

                @if($dataset->is_active)
                    <div class="p-3 bg-emerald-50 rounded-xl border border-emerald-100 text-xs text-emerald-900 space-y-0.5">
                        <div class="font-semibold flex items-center gap-1">
                            <i class="fa-solid fa-shield-halved text-emerald-600"></i>
                            <span>Currently Serving Live Spatial Operations</span>
                        </div>
                        <div class="text-[11px] text-emerald-700">
                            Activated on {{ $dataset->activated_at?->format('M d, Y h:i A') }}
                            @if($dataset->activatedBy)
                                by {{ $dataset->activatedBy->name }}
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 pt-4 text-xs">
                <div>
                    <span class="text-slate-400 block font-medium">Source Authority</span>
                    <span class="text-slate-800 font-semibold">{{ $dataset->source_authority }}</span>
                </div>
                <div>
                    <span class="text-slate-400 block font-medium">Received Date</span>
                    <span class="text-slate-800 font-semibold">{{ $dataset->received_date->format('M d, Y') }}</span>
                </div>
                <div>
                    <span class="text-slate-400 block font-medium">CRS / Coordinate Space</span>
                    <span class="font-mono text-slate-800 font-semibold">{{ $dataset->crs }}</span>
                </div>
                <div>
                    <span class="text-slate-400 block font-medium">Features Detected</span>
                    <span class="text-slate-800 font-semibold">{{ $dataset->feature_count }} features</span>
                </div>
            </div>

            @if($dataset->notes)
                <div class="mt-4 pt-4 border-t border-slate-100 text-xs">
                    <span class="text-slate-400 block font-medium mb-0.5">Administrative Notes</span>
                    <p class="text-slate-700 italic">{{ $dataset->notes }}</p>
                </div>
            @endif
        </div>
    </x-ui.card>

    <!-- Validation Report Card -->
    <x-ui.card>
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h4 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-list-check text-slate-500"></i>
                <span>Automated Validation Report</span>
            </h4>
            @if($dataset->isValid())
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                    <i class="fa-solid fa-circle-check"></i> Clean Validation
                </span>
            @else
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-800">
                    <i class="fa-solid fa-triangle-exclamation"></i> Blocking Errors Found
                </span>
            @endif
        </div>

        <div class="p-5 space-y-4 text-xs">
            <!-- Blocking Errors Section -->
            @if($dataset->hasBlockingErrors())
                <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 space-y-2">
                    <div class="font-bold flex items-center gap-1.5 text-rose-800">
                        <i class="fa-solid fa-circle-xmark"></i>
                        <span>Blocking Validation Errors (Activation Prevented)</span>
                    </div>
                    <ul class="list-disc list-inside space-y-1 text-rose-700">
                        @foreach($dataset->getBlockingErrors() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Warnings Section -->
            @if(count($dataset->getWarnings()) > 0)
                <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 space-y-2">
                    <div class="font-bold flex items-center gap-1.5 text-amber-800">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <span>Validation Warnings (Non-Blocking)</span>
                    </div>
                    <ul class="list-disc list-inside space-y-1 text-amber-700">
                        @foreach($dataset->getWarnings() as $warn)
                            <li>{{ $warn }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(! $dataset->hasBlockingErrors() && count($dataset->getWarnings()) === 0)
                <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2">
                    <i class="fa-solid fa-circle-check text-emerald-600 text-base"></i>
                    <span>All geometries, coordinate boundaries, ring closures, and canonical purok codes passed automated validation with 0 errors and 0 warnings.</span>
                </div>
            @endif
        </div>
    </x-ui.card>

    <!-- Features Summary Breakdown -->
    <x-ui.card>
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h4 class="text-sm font-bold text-slate-900">Extracted Boundary Features ({{ count($dataset->features_summary ?? []) }})</h4>
            <span class="text-xs text-slate-500">Matched to Canonical Purok Codes</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm responsive-card-table">
                <thead>
                    <tr class="border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase tracking-wider bg-slate-50/50">
                        <th class="py-3 px-4 w-12 text-center">#</th>
                        <th class="py-3 px-4">Declared In GeoJSON</th>
                        <th class="py-3 px-4">Canonical Purok Match</th>
                        <th class="py-3 px-4">Geometry Type</th>
                        <th class="py-3 px-4 text-center">Vertices</th>
                        <th class="py-3 px-4">Bounding Box (WGS84)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($dataset->features_summary ?? [] as $feat)
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td data-label="#" class="py-3 px-4 text-center text-xs font-mono text-slate-400">
                                {{ $feat['index'] + 1 }}
                            </td>
                            <td data-label="Declared In GeoJSON" class="py-3 px-4 text-xs">
                                <div class="font-semibold text-slate-900">{{ $feat['declared_name'] ?? 'Unnamed' }}</div>
                                @if(!empty($feat['declared_code']))
                                    <div class="text-[11px] font-mono text-slate-500">Code: {{ $feat['declared_code'] }}</div>
                                @endif
                            </td>
                            <td data-label="Canonical Purok Match" class="py-3 px-4 text-xs">
                                @if(!empty($feat['matched_purok_name']))
                                    <div class="font-medium text-emerald-800 flex items-center gap-1">
                                        <i class="fa-solid fa-link text-[10px] text-emerald-600"></i>
                                        <span>{{ $feat['matched_purok_name'] }}</span>
                                    </div>
                                    <div class="font-mono text-[10px] text-slate-500">[{{ $feat['matched_purok_code'] }}]</div>
                                @else
                                    <span class="inline-flex items-center gap-1 text-slate-400 text-xs italic">
                                        <i class="fa-solid fa-unlink text-[10px]"></i> Unmatched
                                    </span>
                                @endif
                            </td>
                            <td data-label="Geometry Type" class="py-3 px-4 text-xs font-mono text-slate-700">
                                {{ $feat['geometry_type'] ?? 'N/A' }}
                            </td>
                            <td data-label="Vertices" class="py-3 px-4 text-center text-xs font-mono text-slate-800">
                                {{ $feat['vertex_count'] ?? 0 }}
                            </td>
                            <td data-label="Bounding Box" class="py-3 px-4 text-[11px] font-mono text-slate-500">
                                @if(!empty($feat['bbox']))
                                    [{{ $feat['bbox']['min_lng'] }}, {{ $feat['bbox']['min_lat'] }}] to [{{ $feat['bbox']['max_lng'] }}, {{ $feat['bbox']['max_lat'] }}]
                                @else
                                    N/A
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-400 text-xs">
                                No feature summary available.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
