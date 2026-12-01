@extends('layouts.admin')

@section('title', 'Pending Confirmations Register')
@section('page-heading', 'Pending Confirmations Register')

@section('content')
<div class="space-y-6">
    <x-ui.page-header
        title="Pending Confirmations Register"
        subtitle="Review baseline assumptions and unconfirmed placeholder configurations awaiting official verification from the Barangay.">
        <x-slot:actions>
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button href="{{ route('admin.setup-guide.index') }}" variant="secondary">
                    <i class="fa-solid fa-list-check text-xs mr-1.5"></i>
                    <span>Guided Setup</span>
                </x-ui.button>
                <x-ui.button href="{{ route('admin.pending.export') }}" variant="secondary" data-turbo="false">
                    <i class="fa-solid fa-file-csv text-xs mr-1.5"></i>
                    <span>Export Register (CSV)</span>
                </x-ui.button>
                @if($totalPending > 0)
                    <form method="POST" action="{{ route('admin.pending.confirm-all') }}" class="inline">
                        @csrf
                        <x-ui.button type="submit" variant="primary">
                            <i class="fa-solid fa-check-double text-xs mr-1.5"></i>
                            <span>Confirm All Baseline Defaults</span>
                        </x-ui.button>
                    </form>
                @endif
            </div>
        </x-slot:actions>
    </x-ui.page-header>

    
    <!-- Alert Banner -->
    @if($totalPending > 0)
        <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 flex items-start gap-3">
            <i class="fa-solid fa-triangle-exclamation text-amber-600 mt-0.5 text-base"></i>
            <div class="text-xs leading-relaxed">
                <strong class="font-semibold text-sm block mb-0.5">{{ $totalPending }} items currently use placeholder assumptions.</strong>
                Placeholder values are functional defaults. Once verified by the Punong Barangay or Barangay Secretary, confirm them individually or by section to remove the pending badges and unconfirmed watermarks.
            </div>
        </div>
    @else
        <div class="p-6 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-center">
            <i class="fa-solid fa-circle-check text-emerald-600 text-3xl mb-2"></i>
            <h3 class="text-base font-bold text-emerald-900">All System Configurations Confirmed</h3>
            <p class="text-xs text-emerald-700 mt-1">Zero unconfirmed placeholders remain. The barangay operational profile is officially signed off.</p>
        </div>
    @endif

    <!-- 1. Settings Section -->
    @if($pendingSettings->isNotEmpty())
        <x-ui.card>
            <x-slot:headerActions>
                <div class="flex items-center justify-between w-full">
                    <span class="font-bold text-slate-900 text-sm">General Settings ({{ $pendingSettings->count() }})</span>
                    <form method="POST" action="{{ route('admin.pending.confirm-group') }}">
                        @csrf
                        <input type="hidden" name="group" value="settings">
                        <x-ui.button type="submit" variant="ghost" size="sm">
                            <i class="fa-solid fa-check-double text-xs mr-1"></i>
                            <span>Confirm All Settings</span>
                        </x-ui.button>
                    </form>
                </div>
            </x-slot:headerActions>

            <div class="overflow-hidden">
                <table class="w-full text-left border-collapse text-sm table-fixed responsive-card-table">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase bg-slate-50/50">
                            <th class="py-2.5 px-4 w-[28%]">Setting</th>
                            <th class="py-2.5 px-4 w-[32%]">Current Value</th>
                            <th class="py-2.5 px-4 w-[22%]">Question Reference</th>
                            <th class="py-2.5 px-4 w-[18%] text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingSettings as $s)
                            @php
                                $affects = match (true) {
                                    str_starts_with($s->key, 'barangay.') => 'Official headers, referral letters, and resident portal branding.',
                                    $s->key === 'calendar.holidays' => 'Statutory working-day and KP deadline calculations.',
                                    str_starts_with($s->key, 'cases.') => 'Katarungang Pambarangay mediation, hearing, and repudiation deadlines.',
                                    $s->key === 'records.lookback_years' => 'Historical search and legacy import lookback range.',
                                    default => $s->description ?? 'General barangay operational behavior.',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/80">
                                <td data-label="Setting" class="py-3 px-4 font-medium text-slate-900 text-xs">
                                    <div>{{ $s->label ?? $s->key }}</div>
                                    <div class="text-[11px] text-slate-500 font-normal mt-0.5">What this affects: {{ $affects }}</div>
                                </td>
                                <td data-label="Current Value" class="py-3 px-4 font-mono text-xs text-blue-700 break-all">
                                    {{ $s->value }}
                                </td>
                                <td data-label="Question Reference" class="py-3 px-4 text-xs text-slate-500">
                                    {{ $s->source_question ?? 'N/A' }}
                                </td>
                                <td data-label="Action" class="py-3 px-4 text-right">
                                    <form method="POST" action="{{ route('admin.pending.confirm') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="type" value="setting">
                                        <input type="hidden" name="id" value="{{ $s->id }}">
                                        <button type="submit" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 hover:underline">
                                            Confirm
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    @endif

    <!-- 2. Official Signatories -->
    @if($pendingSignatories->isNotEmpty())
        <x-ui.card id="group-signatories">
            <x-slot:headerActions>
                <div class="flex items-center justify-between w-full">
                    <span class="font-bold text-slate-900 text-sm">Official Signatories ({{ $pendingSignatories->count() }})</span>
                    <div class="flex items-center gap-2">
                        <form method="POST" action="{{ route('admin.pending.confirm-group') }}">
                            @csrf
                            <input type="hidden" name="group" value="signatories">
                            <x-ui.button type="submit" variant="ghost" size="sm">Confirm Signatories</x-ui.button>
                        </form>
                    </div>
                </div>
            </x-slot:headerActions>

            <div class="overflow-hidden">
                <table class="w-full text-left border-collapse text-sm table-fixed responsive-card-table">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase bg-slate-50/50">
                            <th class="py-2.5 px-4 w-[28%]">Document &amp; Signatory Block</th>
                            <th class="py-2.5 px-4 w-[32%]">Assigned User / Position</th>
                            <th class="py-2.5 px-4 w-[22%]">Scope</th>
                            <th class="py-2.5 px-4 w-[18%] text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingSignatories as $sa)
                            <tr class="hover:bg-slate-50/80">
                                <td data-label="Document & Signatory Block" class="py-3 px-4 font-medium text-slate-900 text-xs">
                                    Signatory: {{ ucwords(str_replace('_', ' ', $sa->document_type)) }} ({{ $sa->role_label }})
                                </td>
                                <td data-label="Assigned User / Position" class="py-3 px-4 text-xs text-blue-700 font-semibold">
                                    @if($sa->user)
                                        {{ $sa->user->name }}
                                        @if($sa->user->position_label)
                                            <span class="text-slate-500 font-normal">({{ $sa->user->position_label }})</span>
                                        @endif
                                    @elseif($sa->position_label)
                                        {{ $sa->position_label }} <span class="text-slate-400 font-normal">(auto-resolved from User Accounts)</span>
                                    @else
                                        Unassigned
                                    @endif
                                </td>
                                <td data-label="Scope" class="py-3 px-4 text-xs text-slate-500">
                                    <div>Legal Transmittal Signer</div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">What this affects: Removes DRAFT watermark on {{ ucwords(str_replace('_', ' ', $sa->document_type)) }} printables.</div>
                                </td>
                                <td data-label="Action" class="py-3 px-4 text-right">
                                    <form method="POST" action="{{ route('admin.pending.confirm') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="type" value="signatory">
                                        <input type="hidden" name="id" value="{{ $sa->id }}">
                                        <button type="submit" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 hover:underline">
                                            Confirm
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    @endif

    <!-- 3. Case Types & Destinations -->
    @if($pendingCaseTypes->isNotEmpty() || $pendingDestinations->isNotEmpty())
        <x-ui.card>
            <x-slot:headerActions>
                <div class="flex items-center justify-between w-full">
                    <span class="font-bold text-slate-900 text-sm">Dispute Categories & Escalation Venues</span>
                    <div class="flex items-center gap-2">
                        @if($pendingCaseTypes->isNotEmpty())
                            <form method="POST" action="{{ route('admin.pending.confirm-group') }}">
                                @csrf
                                <input type="hidden" name="group" value="case_types">
                                <x-ui.button type="submit" variant="ghost" size="sm">Confirm Case Types</x-ui.button>
                            </form>
                        @endif
                        @if($pendingDestinations->isNotEmpty())
                            <form method="POST" action="{{ route('admin.pending.confirm-group') }}">
                                @csrf
                                <input type="hidden" name="group" value="destinations">
                                <x-ui.button type="submit" variant="ghost" size="sm">Confirm Venues</x-ui.button>
                            </form>
                        @endif
                    </div>
                </div>
            </x-slot:headerActions>

            <div class="overflow-hidden">
                <table class="w-full text-left border-collapse text-sm table-fixed responsive-card-table">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase bg-slate-50/50">
                            <th class="py-2.5 px-4 w-[28%]">Entity</th>
                            <th class="py-2.5 px-4 w-[32%]">Name / System Key</th>
                            <th class="py-2.5 px-4 w-[22%]">Scope</th>
                            <th class="py-2.5 px-4 w-[18%] text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingCaseTypes as $ct)
                            <tr class="hover:bg-slate-50/80">
                                <td data-label="Entity" class="py-3 px-4 font-medium text-slate-900 text-xs">
                                    Dispute: {{ $ct->name }}
                                </td>
                                <td data-label="Name / System Key" class="py-3 px-4 font-mono text-xs text-slate-600">
                                    {{ $ct->slug }}
                                </td>
                                <td data-label="Scope" class="py-3 px-4 text-xs text-slate-500">
                                    <div>Katarungang Pambarangay</div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">What this affects: Dispute classification options when docketing KP cases.</div>
                                </td>
                                <td data-label="Action" class="py-3 px-4 text-right">
                                    <form method="POST" action="{{ route('admin.pending.confirm') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="type" value="case_type">
                                        <input type="hidden" name="id" value="{{ $ct->id }}">
                                        <button type="submit" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 hover:underline">
                                            Confirm
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach

                        @foreach($pendingDestinations as $dest)
                            <tr class="hover:bg-slate-50/80">
                                <td data-label="Entity" class="py-3 px-4 font-medium text-slate-900 text-xs">
                                    Escalation: {{ $dest->name }}
                                </td>
                                <td data-label="Name / System Key" class="py-3 px-4 text-xs text-slate-600">
                                    Court / Prosecutor / Police
                                </td>
                                <td data-label="Scope" class="py-3 px-4 text-xs text-slate-500">
                                    <div>CFA Referral Destination</div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">What this affects: External court/agency destinations on Certificate to File Action escalations.</div>
                                </td>
                                <td data-label="Action" class="py-3 px-4 text-right">
                                    <form method="POST" action="{{ route('admin.pending.confirm') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="type" value="destination">
                                        <input type="hidden" name="id" value="{{ $dest->id }}">
                                        <button type="submit" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 hover:underline">
                                            Confirm
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    @endif

    <!-- 4. Report Templates -->
    @if($pendingTemplates->isNotEmpty())
        <x-ui.card id="group-templates">
            <x-slot:headerActions>
                <div class="flex items-center justify-between w-full">
                    <span class="font-bold text-slate-900 text-sm">Report Templates</span>
                    <form method="POST" action="{{ route('admin.pending.confirm-group') }}">
                        @csrf
                        <input type="hidden" name="group" value="templates">
                        <x-ui.button type="submit" variant="ghost" size="sm">Confirm Templates</x-ui.button>
                    </form>
                </div>
            </x-slot:headerActions>

            <div class="overflow-hidden">
                <table class="w-full text-left border-collapse text-sm table-fixed responsive-card-table">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase bg-slate-50/50">
                            <th class="py-2.5 px-4 w-[28%]">Template</th>
                            <th class="py-2.5 px-4 w-[32%]">Key</th>
                            <th class="py-2.5 px-4 w-[22%]">Source</th>
                            <th class="py-2.5 px-4 w-[18%] text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pendingTemplates as $tpl)
                            <tr class="hover:bg-slate-50/80">
                                <td data-label="Template" class="py-3 px-4 font-medium text-slate-900 text-xs">
                                    {{ $tpl->title }}
                                </td>
                                <td data-label="Key" class="py-3 px-4 font-mono text-xs text-slate-600">
                                    {{ $tpl->key }}
                                </td>
                                <td data-label="Source" class="py-3 px-4 text-xs text-slate-500">
                                    <div>{{ ucfirst($tpl->source) }}</div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">What this affects: Removes DRAFT watermark in Reports Center for {{ $tpl->title }}.</div>
                                </td>
                                <td data-label="Action" class="py-3 px-4 text-right">
                                    <form method="POST" action="{{ route('admin.pending.confirm') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="type" value="template">
                                        <input type="hidden" name="id" value="{{ $tpl->id }}">
                                        <button type="submit" class="text-xs font-semibold text-emerald-600 hover:text-emerald-800 hover:underline">
                                            Confirm
                                        </button>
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
@endsection
