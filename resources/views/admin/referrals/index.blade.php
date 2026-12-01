@extends('layouts.admin')

@section('title', 'Referrals and routing')
@section('page-heading', 'Referrals and routing')

@section('content')
{{-- ── Page Header ───────────────────────────────────────────── --}}
<x-ui.queue-header title="Referrals & Routing Directory" subtitle="Track concerns assigned within the barangay and referrals sent to external partner agencies.">
  <x-slot:actions>
  @if(auth()->user()->isAdmin())
    <a href="{{ route('admin.agencies.index') }}" class="btn btn-navy btn-small">
      <i class="fa-solid fa-building-flag" aria-hidden="true"></i> Manage partner agencies
    </a>
  @endif
  </x-slot:actions>
</x-ui.queue-header>

{{-- ── KPI Row ───────────────────────────────────────────────── --}}
<section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-6 mb-6" aria-label="Routing metrics">
  {{-- Partner Agencies --}}
  <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between">
    <div class="min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500">Partner agencies</span>
      <div class="text-3xl font-bold tracking-tight text-slate-900 mt-1">{{ $metrics['totalAgencies'] }}</div>
      <span class="text-xs text-slate-400 mt-1 block">External referral destinations</span>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-blue-50 text-blue-600" aria-hidden="true">
      <i class="fa-solid fa-building text-lg"></i>
    </div>
  </div>

  {{-- Internal referrals --}}
  <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between">
    <div class="min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500">Internal referrals</span>
      <div class="text-3xl font-bold tracking-tight text-blue-700 mt-1">{{ $metrics['activeInternalReports'] }}</div>
      <span class="text-xs text-slate-400 mt-1 block">Active cases within barangay</span>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-blue-50 text-blue-600" aria-hidden="true">
      <i class="fa-solid fa-house-laptop text-lg"></i>
    </div>
  </div>

  {{-- External referrals --}}
  <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between">
    <div class="min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500">External referrals</span>
      <div class="text-3xl font-bold tracking-tight text-amber-700 mt-1">{{ $metrics['activeExternalReferrals'] }}</div>
      <span class="text-xs text-slate-400 mt-1 block">Active cases sent to agencies</span>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 bg-amber-50 text-amber-600" aria-hidden="true">
      <i class="fa-solid fa-building-flag text-lg"></i>
    </div>
  </div>

  {{-- Overdue --}}
  <div class="card rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex items-center justify-between">
    <div class="min-w-0 pr-3">
      <span class="text-xs font-medium text-slate-500">Overdue</span>
      <div class="text-3xl font-bold tracking-tight {{ $metrics['overdueCases'] > 0 ? 'text-red-600' : 'text-emerald-600' }} mt-1">
        {{ $metrics['overdueCases'] ?: 0 }}
      </div>
      <span class="text-xs text-slate-400 mt-1 block">Past follow-up or SLA due date</span>
    </div>
    <div class="w-12 h-12 rounded-full flex items-center justify-center flex-shrink-0 {{ $metrics['overdueCases'] > 0 ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-600' }}" aria-hidden="true">
      <i class="fa-solid {{ $metrics['overdueCases'] > 0 ? 'fa-triangle-exclamation' : 'fa-check-circle' }} text-lg"></i>
    </div>
  </div>
</section>

{{-- ── Tabs ───────────────────────────────────────────────────── --}}
<div class="flex items-center gap-1 mb-5 border-b border-slate-200" role="tablist">
  <button type="button" role="tab" class="ref-tab px-4 py-2.5 text-sm font-semibold transition-colors {{ ($tab ?? 'referrals') === 'referrals' ? 'text-blue-700 border-b-2 border-blue-600' : 'text-slate-500 hover:text-slate-800' }}"
          data-tab-target="tab-referrals" aria-selected="{{ ($tab ?? 'referrals') === 'referrals' ? 'true' : 'false' }}">
    Referrals
  </button>
  <button type="button" role="tab" class="ref-tab px-4 py-2.5 text-sm font-semibold transition-colors {{ ($tab ?? 'referrals') === 'agencies' ? 'text-blue-700 border-b-2 border-blue-600' : 'text-slate-500 hover:text-slate-800' }}"
          data-tab-target="tab-agencies" aria-selected="{{ ($tab ?? 'referrals') === 'agencies' ? 'true' : 'false' }}">
    Partner agencies
  </button>
</div>

{{-- ══════════════════════════════════════════════════════════════
     TAB 1 — REFERRALS (single card: filter bar + compact table)
     ══════════════════════════════════════════════════════════════ --}}
<div id="tab-referrals" class="ref-tab-panel {{ ($tab ?? 'referrals') !== 'referrals' ? 'hidden' : '' }}">
  <x-ui.queue-card>

    {{-- Filter bar (inside the card) --}}
    <x-ui.queue-toolbar :action="route('admin.referrals.index')">
      @if(($tab ?? 'referrals') === 'agencies')
        <input type="hidden" name="tab" value="agencies">
      @endif

      {{-- Partner agency chips (horizontal, scrollable on mobile) --}}
      <div class="flex w-full items-center gap-2 overflow-x-auto pb-2 scrollbar-thin" style="scrollbar-width:thin;">
        <a href="{{ route('admin.referrals.index', array_filter(['status' => $statusFilter !== 'all' ? $statusFilter : null, 'search' => $search])) }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold whitespace-nowrap border transition-colors {{ !$agencyFilter ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-700 border-slate-200 hover:border-slate-300' }}">
          All
          <span class="inline-flex items-center justify-center w-5 h-5 rounded-full text-[10px] font-bold {{ !$agencyFilter ? 'bg-blue-500 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $referrals->total() }}</span>
        </a>
        @foreach($partnerAgencies->where('is_active', true) as $agency)
          @php $ac = $agency->referrals_count; @endphp
          <a href="{{ route('admin.referrals.index', array_filter(['partner_agency_id' => $agency->id, 'status' => $statusFilter !== 'all' ? $statusFilter : null, 'search' => $search])) }}"
             class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold whitespace-nowrap border transition-colors {{ (int)$agencyFilter === $agency->id ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-700 border-slate-200 hover:border-slate-300' }}">
            {{ \Illuminate\Support\Str::limit($agency->name, 24) }}
            <span class="inline-flex items-center justify-center min-w-[1.25rem] h-5 rounded-full text-[10px] font-bold {{ (int)$agencyFilter === $agency->id ? 'bg-blue-500 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $ac }}</span>
          </a>
        @endforeach
      </div>

      {{-- Status + search + apply --}}
      <div class="flex w-full items-end gap-2 flex-wrap">
        <div class="w-44">
          <label for="status" class="block text-xs font-bold text-slate-600 mb-1">Status</label>
          <select id="status" name="status" class="w-full text-xs rounded-lg border-slate-300 py-1.5">
            <option value="all" @selected($statusFilter === 'all')>All statuses</option>
            @foreach($statusOptions as $groupLabel => $groupItems)
              <optgroup label="{{ $groupLabel }}">
                @foreach($groupItems as $k => $v)
                  <option value="{{ $k }}" @selected($statusFilter === $k)>{{ $v }}</option>
                @endforeach
              </optgroup>
            @endforeach
          </select>
        </div>
        <x-ui.queue-search id="search" name="search" :value="$search" placeholder="Tracking code or keyword..." />
        @if($agencyFilter)
          <input type="hidden" name="partner_agency_id" value="{{ $agencyFilter }}">
        @endif
        <div class="flex items-center gap-2">
          <button type="submit" class="btn btn-navy btn-small"><i class="fa-solid fa-filter" aria-hidden="true"></i> Apply</button>
          <a href="{{ route('admin.referrals.index') }}" class="btn btn-ghost btn-small text-xs py-1.5 px-2.5">Clear</a>
        </div>
      </div>
    </x-ui.queue-toolbar>

    {{-- Referrals table (5 columns, table-fixed, never scrolls horizontally) --}}
    <x-ui.queue-table class="table-fixed">
        <colgroup>
          <col style="width:22%;">{{-- Ref --}}
          <col style="width:22%;">{{-- Report --}}
          <col style="width:22%;">{{-- Destination --}}
          <col style="width:28%;">{{-- Status --}}
          <col style="width:6%;">{{-- View --}}
        </colgroup>
        <thead>
          <tr>
            <th class="text-left">Ref no.</th>
            <th class="text-left">Report</th>
            <th class="text-left">Destination</th>
            <th class="text-left">Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          @forelse($referrals as $row)
            @php
              $isOverdue = $row['is_overdue'] && $row['follow_up_at'];
              $isDueSoon = !$isOverdue && $row['follow_up_at'] && $row['follow_up_at']->isFuture() && $row['follow_up_at']->diffInDays(now()) <= 7;

              // Status pill color
              $pillClass = match ($row['status']) {
                'prepared', 'needs_info', 'awaiting_confirmation' => 'bg-amber-50 text-amber-800 border-amber-200',
                'sent', 'acknowledged', 'routed', 'in_progress' => 'bg-blue-50 text-blue-800 border-blue-200',
                'action_taken', 'resolved' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                default => 'bg-slate-50 text-slate-700 border-slate-200',
              };
              if ($isOverdue) $pillClass = 'bg-red-50 text-red-800 border-red-200';
            @endphp

            <tr class="ref-row {{ $isOverdue ? 'ref-row-overdue' : '' }}" data-href="{{ $row['url'] }}"
                data-drawer="{{ json_encode([
                  'ref' => $row['reference_no'],
                  'tracking' => $row['tracking_code'],
                  'kind' => $row['kind'],
                  'type_label' => $row['type_label'],
                  'office' => $row['agency_name'],
                  'category' => $row['category_name'],
                  'urgency' => $row['urgency'],
                  'status' => $row['status_label'],
                  'owner' => $row['owner_name'],
                  'routed_at' => $row['routed_or_sent_at']?->format('M d, Y') ?? $row['routed_or_sent_empty'],
                  'follow_up' => $row['follow_up_at']?->format('M d, Y') ?? 'Not scheduled',
                  'is_overdue' => $isOverdue,
                  'url' => $row['url'],
                ]) }}">

              {{-- 1. Ref no. --}}
              <td data-label="Ref no.">
                <span class="font-mono font-bold text-blue-700 text-sm truncate block">{{ $row['reference_no'] }}</span>
                @if($row['kind'] === 'external' && $row['tracking_code'])
                  <span class="text-[11px] text-slate-400 font-mono truncate block mt-0.5">{{ $row['tracking_code'] }}</span>
                @endif
              </td>

              {{-- 2. Report (category + urgency) --}}
              <td data-label="Report">
                <span class="text-sm font-medium text-slate-800 truncate block">{{ $row['category_name'] }}</span>
                @if(!empty($row['urgency']) && $row['urgency'] !== 'Normal')
                  <span class="mt-0.5 inline-block text-[10px] font-bold px-1.5 py-0.5 rounded {{ match($row['urgency']) {
                    'Critical' => 'bg-red-100 text-red-700',
                    'High' => 'bg-amber-100 text-amber-800',
                    default => 'bg-slate-100 text-slate-700',
                  } }}">{{ $row['urgency'] }}</span>
                @endif
              </td>

              {{-- 3. Destination --}}
              <td data-label="Destination">
                <span class="text-sm font-medium text-slate-800 truncate block">{{ $row['agency_name'] }}</span>
                <span class="text-[11px] font-semibold {{ $row['kind'] === 'external' ? 'text-amber-700' : 'text-blue-700' }}">{{ $row['type_label'] }}</span>
              </td>

              {{-- 4. Status + follow-up combined pill --}}
              <td data-label="Status">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border {{ $pillClass }}">
                  @if($isOverdue)
                    <i class="fa-solid fa-triangle-exclamation text-[10px]" aria-hidden="true"></i>
                    Overdue · due {{ $row['follow_up_at']->format('M d') }}
                  @elseif($isDueSoon)
                    {{ $row['status_label'] }} · due {{ $row['follow_up_at']->format('M d') }}
                  @else
                    {{ $row['status_label'] }}
                  @endif
                </span>
              </td>

              {{-- 5. Chevron --}}
              <td data-label="" class="text-right">
                <button type="button" class="ref-row-detail-btn text-slate-400 hover:text-blue-600 transition-colors p-1" aria-label="View details" onclick="event.stopPropagation(); openDrawer(this.closest('tr'))">
                  <i class="fa-solid fa-chevron-right text-xs"></i>
                </button>
              </td>
            </tr>
          @empty
            <x-ui.queue-empty :columns="5" message="No referrals match your filters." />
        @endforelse
        </tbody>
      </x-ui.queue-table>

    @if($referrals->hasPages())
      <x-ui.queue-pagination :records="$referrals" />
    @endif
  </x-ui.queue-card>
</div>

{{-- ══════════════════════════════════════════════════════════════
     TAB 2 — PARTNER AGENCIES (directory)
     ══════════════════════════════════════════════════════════════ --}}
<div id="tab-agencies" class="ref-tab-panel {{ ($tab ?? 'referrals') !== 'agencies' ? 'hidden' : '' }}">
  <x-ui.queue-card>
    <x-ui.queue-toolbar>
      <div class="text-xs font-semibold text-slate-600">
        {{ $partnerAgencies->count() }} external partner {{ Str::plural('agency', $partnerAgencies->count()) }}
      </div>
      <div class="flex-1"></div>
      <div class="relative w-full sm:w-56">
        <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-2.5 text-slate-400 text-xs" aria-hidden="true"></i>
        <input type="text" id="off-search" class="w-full text-xs rounded-lg border-slate-300 py-1.5 pl-7" placeholder="Search partner agencies…" autocomplete="off">
      </div>
    </x-ui.queue-toolbar>

    <x-ui.queue-table class="table-fixed">
        <colgroup>
          <col style="width:30%;">
          <col style="width:26%;">
          <col style="width:16%;">
          <col style="width:12%;">
          <col style="width:16%;">
        </colgroup>
        <thead>
          <tr>
            <th class="text-left">Partner Agency</th>
            <th class="text-left">Contact / Address</th>
            <th class="text-left">Receiving Accounts</th>
            <th class="text-center">Referrals</th>
            <th class="text-center">Status</th>
          </tr>
        </thead>
        <tbody>
          @forelse($partnerAgencies as $agency)
            @php
              $totalCases = $agency->referrals_count;
              $searchText = strtolower($agency->name . ' ' . $agency->description . ' ' . $agency->contact_person . ' ' . $agency->contact_email);
              $activeAccountsCount = $agency->users_count ?? 0;
            @endphp
            <tr class="off-row" data-off-search="{{ $searchText }}">
              <td data-label="Partner Agency">
                <a href="{{ route('admin.referrals.index', ['partner_agency_id' => $agency->id]) }}" class="text-sm font-bold text-slate-900 hover:text-blue-700 truncate block">{{ $agency->name }}</a>
                @if($agency->description)
                  <span class="text-[11px] text-slate-400 truncate block mt-0.5">{{ \Illuminate\Support\Str::limit($agency->description, 60) }}</span>
                @endif
              </td>
              <td data-label="Contact / Address">
                @if($agency->contact_person)
                  <span class="text-xs font-medium text-slate-800 truncate block">{{ $agency->contact_person }}</span>
                @endif
                @if($agency->contact_phone || $agency->contact_email)
                  <span class="text-[11px] text-slate-500 truncate block">
                    {{ collect([$agency->contact_phone, $agency->contact_email])->filter()->implode(' · ') }}
                  </span>
                @endif
                @if($agency->address)
                  <span class="text-[10px] text-slate-400 truncate block mt-0.5">
                    <i class="fa-solid fa-location-dot text-[9px] mr-0.5" aria-hidden="true"></i>{{ \Illuminate\Support\Str::limit($agency->address, 35) }}
                  </span>
                @endif
              </td>
              <td data-label="Receiving Accounts">
                @if($activeAccountsCount > 0)
                  <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                    <i class="fa-solid fa-user-check text-[10px]" aria-hidden="true"></i> {{ $activeAccountsCount }} account{{ $activeAccountsCount === 1 ? '' : 's' }}
                  </span>
                @else
                  <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-slate-100 text-slate-600 border border-slate-200">
                    <i class="fa-solid fa-envelope-open-text text-[9px]" aria-hidden="true"></i> Manual dispatch
                  </span>
                @endif
              </td>
              <td data-label="Referrals" class="text-center">
                @if($totalCases > 0)
                  <a href="{{ route('admin.referrals.index', ['partner_agency_id' => $agency->id]) }}" class="text-sm font-bold text-blue-700 hover:underline">{{ $totalCases }}</a>
                @else
                  <span class="text-sm text-slate-400">0</span>
                @endif
              </td>
              <td data-label="Status" class="text-center">
                @if($agency->is_active)
                  <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">Active</span>
                @else
                  <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-300">Inactive</span>
                @endif
              </td>
            </tr>
          @empty
            <x-ui.queue-empty :columns="5" message="No partner agencies configured." />
          @endforelse
        </tbody>
      </x-ui.queue-table>
  </x-ui.queue-card>
</div>

{{-- ── Detail Drawer (right-side, shared for all rows) ───────── --}}
<div id="ref-drawer-backdrop" class="fixed inset-0 bg-slate-900/40 z-[1040] hidden" onclick="closeDrawer()"></div>
<aside id="ref-drawer" class="fixed top-0 right-0 h-full w-full sm:w-96 bg-white shadow-xl z-[1050] transform translate-x-full transition-transform duration-200 ease-in-out overflow-y-auto" aria-label="Case details">
  <div class="p-5">
    {{-- Drawer header --}}
    <div class="flex items-center justify-between mb-4">
      <h3 class="text-base font-bold text-slate-900 tracking-tight" id="drawer-title">Case details</h3>
      <button type="button" onclick="closeDrawer()" class="text-slate-400 hover:text-slate-600 p-1" aria-label="Close"><i class="fa-solid fa-xmark text-lg"></i></button>
    </div>

    {{-- Drawer body — filled by JS --}}
    <dl class="space-y-3 text-sm" id="drawer-body"></dl>

    {{-- Go to report --}}
    <a id="drawer-link" href="#" class="btn btn-navy btn-small w-full mt-6 text-center text-xs py-2">
      <i class="fa-solid fa-arrow-right" aria-hidden="true"></i> Open full report
    </a>
  </div>
</aside>

{{-- ── Scripts ───────────────────────────────────────────────── --}}
<script>
document.addEventListener('DOMContentLoaded', function () {
  /* ── Tabs ─────────────────────────────────────────────── */
  document.querySelectorAll('.ref-tab').forEach(btn => {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.ref-tab').forEach(t => {
        t.classList.remove('text-blue-700', 'border-b-2', 'border-blue-600');
        t.classList.add('text-slate-500');
        t.setAttribute('aria-selected', 'false');
      });
      this.classList.remove('text-slate-500');
      this.classList.add('text-blue-700', 'border-b-2', 'border-blue-600');
      this.setAttribute('aria-selected', 'true');
      document.querySelectorAll('.ref-tab-panel').forEach(p => p.classList.add('hidden'));
      document.getElementById(this.dataset.tabTarget).classList.remove('hidden');
    });
  });

  /* ── Offices tab: segmented filter + search ──────────── */
  let offSeg = 'all';
  document.querySelectorAll('.off-seg').forEach(btn => {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.off-seg').forEach(b => { b.classList.remove('bg-white', 'text-slate-800', 'shadow-sm', 'font-bold'); b.classList.add('text-slate-600', 'font-semibold'); });
      this.classList.remove('text-slate-600', 'font-semibold'); this.classList.add('bg-white', 'text-slate-800', 'shadow-sm', 'font-bold');
      offSeg = this.dataset.seg; filterOffices();
    });
  });
  const offSearch = document.getElementById('off-search');
  if (offSearch) offSearch.addEventListener('input', filterOffices);
  function filterOffices() {
    const q = (offSearch ? offSearch.value : '').toLowerCase();
    document.querySelectorAll('.off-row').forEach(r => {
      const matchType = offSeg === 'all' || r.dataset.offType === offSeg;
      const matchSearch = !q || (r.dataset.offSearch || '').includes(q);
      r.style.display = matchType && matchSearch ? '' : 'none';
    });
  }

  /* ── Referral row click → open drawer ────────────────── */
  document.querySelectorAll('.ref-row').forEach(row => {
    row.style.cursor = 'pointer';
    row.addEventListener('click', function (e) {
      if (e.target.closest('a') || e.target.closest('button')) return;
      openDrawer(this);
    });
  });
});

/* ── Drawer ──────────────────────────────────────────────── */
function openDrawer(row) {
  const data = JSON.parse(row.dataset.drawer || '{}');
  const body = document.getElementById('drawer-body');
  const fields = [
    ['Reference', data.ref],
    ['Tracking code', data.tracking || '—'],
    ['Type', data.type_label],
    ['Office / Agency', data.office],
    ['Category', data.category],
    ['Urgency', data.urgency],
    ['Status', data.status],
    ['Assignee / Owner', data.owner],
    ['Routed / Sent', data.routed_at],
    ['Follow-up due', data.follow_up + (data.is_overdue ? ' (overdue)' : '')],
  ];
  body.innerHTML = fields.map(([label, value]) =>
    '<div class="flex justify-between gap-4 py-2 border-b border-slate-100">' +
    '<dt class="text-slate-500 font-medium text-xs whitespace-nowrap">' + label + '</dt>' +
    '<dd class="text-slate-900 font-semibold text-xs text-right">' + (value || '—') + '</dd></div>'
  ).join('');
  const link = document.getElementById('drawer-link');
  link.href = data.url || '#';
  link.innerHTML = '<i class="fa-solid fa-arrow-right" aria-hidden="true"></i> Open full report';
  document.getElementById('drawer-title').textContent = data.ref || 'Case details';
  document.getElementById('ref-drawer').classList.remove('translate-x-full');
  document.getElementById('ref-drawer-backdrop').classList.remove('hidden');
  document.body.style.overflow = 'hidden';
}

function openOfficeDrawer(data) {
  const body = document.getElementById('drawer-body');
  const fields = [
    ['Name', data.name],
    ['Type', data.type_label],
    ['Scope / Description', data.description || '—'],
    ['Referral Eligibility', data.eligibility],
    ['Contact Person', data.contact_person || '—'],
    ['Contact Phone', data.contact_phone || '—'],
    ['Contact Email', data.contact_email || '—'],
    ['Office Address', data.address || '—'],
    ['Receiving Accounts', data.receiving_accounts],
    ['Reports Handled', data.reports_count + ' report(s)'],
    ['Referrals Received', data.referrals_count + ' referral(s)'],
  ];
  body.innerHTML = fields.map(([label, value]) =>
    '<div class="flex justify-between gap-4 py-2 border-b border-slate-100">' +
    '<dt class="text-slate-500 font-medium text-xs whitespace-nowrap">' + label + '</dt>' +
    '<dd class="text-slate-900 font-semibold text-xs text-right">' + (value || '—') + '</dd></div>'
  ).join('');
  const link = document.getElementById('drawer-link');
  link.href = data.url || '#';
  link.innerHTML = '<i class="fa-solid fa-filter" aria-hidden="true"></i> View referrals for this office';
  document.getElementById('drawer-title').textContent = data.name + ' (Directory Details)';
  document.getElementById('ref-drawer').classList.remove('translate-x-full');
  document.getElementById('ref-drawer-backdrop').classList.remove('hidden');
  document.body.style.overflow = 'hidden';
}
function closeDrawer() {
  document.getElementById('ref-drawer').classList.add('translate-x-full');
  document.getElementById('ref-drawer-backdrop').classList.add('hidden');
  document.body.style.overflow = '';
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeDrawer(); });
</script>
@endsection
