@extends('layouts.admin')

@section('title', 'Official Boundary Datasets')
@section('page-heading', 'Boundary Datasets')

@section('content')
<div class="max-w-5xl space-y-6">
    <x-ui.page-header
        title="Official Boundary Datasets"
        subtitle="Manage official barangay and purok boundary datasets. Compliant with Gate D-5b (provisional fallback until authoritative administrative activation).">
        <x-slot:actions>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.puroks.index') }}" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 transition shadow-sm">
                    <i class="fa-solid fa-map-pin"></i>
                    <span>Puroks & Zones</span>
                </a>
                <a href="{{ route('admin.boundaries.create') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition shadow-sm">
                    <i class="fa-solid fa-cloud-arrow-up"></i>
                    <span>Import GeoJSON</span>
                </a>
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

    <!-- Active Boundary Status Card -->
    <x-ui.card>
        <div class="p-5">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Current Boundary Mode</span>
                        @if($activeDataset)
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                <i class="fa-solid fa-shield-halved text-[10px]"></i> Authoritative Official
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                <i class="fa-solid fa-triangle-exclamation text-[10px]"></i> Provisional / Prototype
                            </span>
                        @endif
                    </div>

                    @if($activeDataset)
                        <h3 class="text-base font-bold text-slate-900 mt-1">
                            {{ $activeDataset->version }}
                            <span class="text-xs font-normal text-slate-500 ml-1">({{ $activeDataset->source_authority }})</span>
                        </h3>
                        <p class="text-xs text-slate-600 mt-1">
                            Activated on {{ $activeDataset->activated_at?->format('M d, Y h:i A') ?? 'N/A' }}
                            @if($activeDataset->activatedBy)
                                by <span class="font-medium text-slate-800">{{ $activeDataset->activatedBy->name }}</span>
                            @endif
                            &bull; Contains <span class="font-semibold">{{ $activeDataset->feature_count }} features</span> (CRS: {{ $activeDataset->crs }})
                        </p>
                    @else
                        <h3 class="text-base font-bold text-slate-800 mt-1">No Official Dataset Activated</h3>
                        <p class="text-xs text-slate-600 mt-1">
                            The system is currently operating in provisional boundary mode (Gate D-5b). Reports and resident submissions function normally using baseline coordinates, but official spatial verification requires an activated official dataset.
                        </p>
                    @endif
                </div>

                @if($activeDataset)
                    <div>
                        <a href="{{ route('admin.boundaries.show', $activeDataset) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 hover:text-indigo-800 bg-indigo-50 px-3 py-1.5 rounded-lg border border-indigo-100">
                            View Active Dataset &rarr;
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </x-ui.card>

    <!-- Datasets Inventory Table -->
    <x-ui.card>
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h4 class="text-sm font-bold text-slate-900">Boundary Dataset History & Versions</h4>
            <span class="text-xs text-slate-500">{{ $datasets->total() }} version(s) recorded</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-sm responsive-card-table">
                <thead>
                    <tr class="border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase tracking-wider bg-slate-50/50">
                        <th class="py-3 px-4">Version & File</th>
                        <th class="py-3 px-4">Authority & Received</th>
                        <th class="py-3 px-4 text-center">Features</th>
                        <th class="py-3 px-4">Validation</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($datasets as $dataset)
                        <tr class="hover:bg-slate-50/80 transition-colors {{ $dataset->is_active ? 'bg-indigo-50/30' : '' }}">
                            <td data-label="Version & File" class="py-3.5 px-4">
                                <div class="font-semibold text-slate-900 flex items-center gap-1.5">
                                    {{ $dataset->version }}
                                    @if($dataset->is_active)
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                            ACTIVE
                                        </span>
                                    @endif
                                </div>
                                <div class="text-xs text-slate-500 font-mono mt-0.5">
                                    {{ $dataset->source_filename }}
                                </div>
                            </td>
                            <td data-label="Authority & Received" class="py-3.5 px-4 text-xs text-slate-700">
                                <div class="font-medium text-slate-900">{{ $dataset->source_authority }}</div>
                                <div class="text-slate-500 text-[11px]">Received: {{ $dataset->received_date->format('M d, Y') }}</div>
                            </td>
                            <td data-label="Features" class="py-3.5 px-4 text-center text-xs">
                                <span class="font-semibold text-slate-800">{{ $dataset->feature_count }}</span>
                                <div class="text-[10px] text-slate-400 font-mono">{{ $dataset->crs }}</div>
                            </td>
                            <td data-label="Validation" class="py-3.5 px-4 text-xs">
                                @if($dataset->isValid())
                                    <span class="inline-flex items-center gap-1 text-emerald-700 font-medium">
                                        <i class="fa-solid fa-circle-check text-xs"></i> Validated
                                    </span>
                                    @if(count($dataset->getWarnings()) > 0)
                                        <div class="text-[10px] text-amber-600 mt-0.5">
                                            {{ count($dataset->getWarnings()) }} warning(s)
                                        </div>
                                    @endif
                                @else
                                    <span class="inline-flex items-center gap-1 text-rose-700 font-medium">
                                        <i class="fa-solid fa-circle-xmark text-xs"></i> {{ count($dataset->getBlockingErrors()) }} Error(s)
                                    </span>
                                @endif
                            </td>
                            <td data-label="Status" class="py-3.5 px-4 text-center text-xs">
                                @if($dataset->is_active)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                        Active
                                    </span>
                                @elseif($dataset->status === 'superseded')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600">
                                        Superseded
                                    </span>
                                @elseif($dataset->status === 'rejected')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-rose-100 text-rose-800">
                                        Rejected
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800">
                                        Pending Review
                                    </span>
                                @endif
                            </td>
                            <td data-label="Action" class="py-3.5 px-4 text-right text-xs">
                                <a href="{{ route('admin.boundaries.show', $dataset) }}" class="inline-flex items-center gap-1 font-semibold text-indigo-600 hover:text-indigo-800 bg-indigo-50/80 hover:bg-indigo-100 px-2.5 py-1 rounded-md transition">
                                    <span>Inspect</span>
                                    <i class="fa-solid fa-chevron-right text-[10px]"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 text-center text-slate-500">
                                <div class="max-w-sm mx-auto space-y-2">
                                    <i class="fa-solid fa-draw-polygon text-3xl text-slate-300"></i>
                                    <p class="font-medium text-slate-700">No boundary datasets uploaded yet.</p>
                                    <p class="text-xs text-slate-500">
                                        Import an official GeoJSON file from the city/municipal planning office to activate official boundaries.
                                    </p>
                                    <div class="pt-2">
                                        <a href="{{ route('admin.boundaries.create') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition">
                                            <i class="fa-solid fa-cloud-arrow-up"></i>
                                            <span>Upload First Dataset</span>
                                        </a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($datasets->hasPages())
            <div class="p-4 border-t border-slate-100">
                {{ $datasets->links() }}
            </div>
        @endif
    </x-ui.card>
</div>
@endsection
