@extends('layouts.admin')

@section('title', 'Partner Agencies')
@section('page-heading', 'Partner Agencies')

@section('content')

{{-- Page Header --}}
<x-ui.queue-header title="Partner Agencies" subtitle="Manage external agencies, referral capabilities, and agency accounts.">
  <x-slot:actions>
  <div class="flex items-center gap-3">
    <button type="button" onclick="document.getElementById('createAgencyModal').showModal()"
            class="btn btn-navy btn-small">
      <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
      <span>Add Agency</span>
    </button>
  </div>
  </x-slot:actions>
</x-ui.queue-header>

@if($errors->any())
  <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">
    <div class="flex items-center gap-2 font-semibold mb-1">
      <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
      <span>Please correct the errors below:</span>
    </div>
    <ul class="list-disc list-inside space-y-0.5 text-xs text-rose-700">
      @foreach($errors->all() as $error)
        <li>{{ $error }}</li>
      @endforeach
    </ul>
  </div>
@endif

{{-- Status Tabs --}}
<x-ui.queue-card>
  <x-ui.queue-toolbar>
    <nav class="flex w-full min-w-0 gap-6 overflow-x-auto border-b border-slate-100" aria-label="Status tabs">
      @php $currentStatus = $status; @endphp
      <a href="{{ route('admin.agencies.index', ['status' => 'agencies'] + request()->only('q')) }}"
         class="whitespace-nowrap pb-3.5 px-1 border-b-2 font-semibold text-xs uppercase tracking-wider transition-colors {{ $currentStatus === 'agencies' ? 'border-blue-600 text-blue-600' : 'border-transparent text-slate-400 hover:text-slate-700 hover:border-slate-300' }}">
        Agencies & Accounts
        <span class="ml-1.5 py-0.5 px-2 rounded-full text-[11px] font-bold bg-blue-100 text-blue-800">
          {{ $agencies->count() }}
        </span>
      </a>

      @foreach(['pending' => 'Pending Verification', 'approved' => 'Approved Partners', 'all' => 'Legacy Registrations'] as $statusKey => $label)
        <a href="{{ route('admin.agencies.index', ['status' => $statusKey] + request()->only('q')) }}"
           class="whitespace-nowrap pb-3.5 px-1 border-b-2 font-semibold text-xs uppercase tracking-wider transition-colors {{ $currentStatus === $statusKey ? 'border-blue-600 text-blue-600' : 'border-transparent text-slate-400 hover:text-slate-700 hover:border-slate-300' }}">
          {{ $label }}
          @if(isset($counts[$statusKey]) && $counts[$statusKey] > 0)
            <span class="ml-1.5 py-0.5 px-2 rounded-full text-[11px] font-bold {{ $statusKey === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700' }}">
              {{ $counts[$statusKey] }}
            </span>
          @endif
        </a>
      @endforeach
    </nav>
  </x-ui.queue-toolbar>
  <x-ui.queue-toolbar :action="route('admin.agencies.index')">
    <input type="hidden" name="status" value="{{ $status }}">
    <x-ui.queue-search id="agency-search" :value="$search" label="Search partner agencies" placeholder="Agency name or keyword..." />
    <button type="submit" class="btn btn-navy btn-small">Apply</button>
    @if($search !== '')
      <a href="{{ route('admin.agencies.index', ['status' => $status]) }}" class="btn btn-ghost btn-small">Clear</a>
    @endif
  </x-ui.queue-toolbar>

  @if($currentStatus === 'agencies')
    {{-- Agencies Directory Table --}}
    <x-ui.queue-table class="table-fixed">
        <thead>
          <tr class="bg-slate-50/80 text-slate-500 text-xs font-semibold uppercase tracking-wider">
            <th class="py-3 px-5 rounded-l-lg">Agency Name</th>
            <th class="py-3 px-5">Referral Capability</th>
            <th class="py-3 px-5">Contact Details</th>
            <th class="py-3 px-5">Linked Users</th>
            <th class="py-3 px-5">Status</th>
            <th class="py-3 px-5 text-right rounded-r-lg">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          @forelse($agencies as $agency)
            <tr class="hover:bg-slate-50/60 transition-colors">
              <td data-label="Agency Name" class="py-4 px-5">
                <div class="font-bold text-sm text-slate-900">{{ $agency->name }}</div>
                @if($agency->code)
                  <span class="inline-block mt-0.5 px-2 py-0.5 text-[10px] font-mono font-medium rounded bg-slate-100 text-slate-600 border border-slate-200">
                    {{ $agency->code }}
                  </span>
                @endif
                @if($agency->description)
                  <p class="text-xs text-slate-400 mt-1 line-clamp-1">{{ $agency->description }}</p>
                @endif
              </td>
              <td data-label="Referral Capability" class="py-4 px-5">
                @if($agency->has_account)
                  <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <i class="fa-solid fa-circle-check text-emerald-600 text-[11px]" aria-hidden="true"></i>
                    Has account
                  </span>
                  <div class="text-[11px] text-emerald-600 mt-1 font-medium">Delivers In-System</div>
                @else
                  <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                    <i class="fa-solid fa-paper-plane text-slate-400 text-[11px]" aria-hidden="true"></i>
                    Manual
                  </span>
                  <div class="text-[11px] text-slate-400 mt-1">Manual letter dispatch</div>
                @endif
              </td>
              <td data-label="Contact Details" class="py-4 px-5 text-xs text-slate-600">
                @if($agency->contact_person || $agency->email || $agency->phone)
                  @if($agency->contact_person)
                    <div class="font-medium text-slate-800">{{ $agency->contact_person }}</div>
                  @endif
                  @if($agency->email)
                    <div class="text-slate-500">{{ $agency->email }}</div>
                  @endif
                  @if($agency->phone)
                    <div class="text-slate-400 mt-0.5">{{ $agency->phone }}</div>
                  @endif
                @else
                  <span class="text-slate-400 italic">No contact info recorded</span>
                @endif
              </td>
              <td data-label="Linked Users" class="py-4 px-5">
                <div class="flex items-center gap-2">
                  <span class="font-semibold text-xs text-slate-700">
                    {{ $agency->users->count() }} user(s)
                  </span>
                  <button type="button"
                          onclick="openAddUserModal({{ $agency->id }}, '{{ addslashes($agency->name) }}')"
                          class="px-2 py-0.5 rounded text-[11px] font-semibold bg-blue-50 text-blue-700 hover:bg-blue-100 border border-blue-200 transition-colors">
                    + Add
                  </button>
                </div>
                @if($agency->users->isNotEmpty())
                  <div class="mt-2 space-y-1.5 max-w-xs">
                    @foreach($agency->users as $user)
                      <div class="p-2 rounded-lg bg-slate-50 border border-slate-200 text-xs flex items-center justify-between gap-2">
                        <div class="min-w-0">
                          <div class="font-medium text-slate-800 truncate flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full {{ $user->is_active ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                            <span class="truncate">{{ $user->name }}</span>
                          </div>
                          <div class="text-[10px] text-slate-400 truncate">{{ $user->email }}</div>
                        </div>
                        <div class="flex items-center gap-1 shrink-0">
                          <button type="button"
                                  title="Edit user"
                                  onclick="openEditUserModal({{ $user->id }}, '{{ addslashes($user->name) }}', '{{ addslashes($user->email) }}', '{{ addslashes($user->phone ?? '') }}', {{ $user->is_active ? 'true' : 'false' }})"
                                  class="w-6 h-6 rounded flex items-center justify-center text-slate-400 hover:text-blue-600 hover:bg-white transition-colors">
                            <i class="fa-solid fa-pen text-[10px]"></i>
                          </button>
                          <form method="POST" action="{{ route('admin.agencies.users.reset-password', $user) }}" class="inline" onsubmit="return confirm('Reset password for {{ addslashes($user->name) }}?')">
                            @csrf
                            <button type="submit" title="Reset password" class="w-6 h-6 rounded flex items-center justify-center text-slate-400 hover:text-amber-600 hover:bg-white transition-colors">
                              <i class="fa-solid fa-key text-[10px]"></i>
                            </button>
                          </form>
                          <form method="POST" action="{{ route('admin.agencies.users.toggle', $user) }}" class="inline">
                            @csrf
                            <button type="submit" title="{{ $user->is_active ? 'Deactivate' : 'Activate' }}" class="w-6 h-6 rounded flex items-center justify-center {{ $user->is_active ? 'text-slate-400 hover:text-rose-600' : 'text-slate-400 hover:text-emerald-600' }} hover:bg-white transition-colors">
                              <i class="fa-solid {{ $user->is_active ? 'fa-ban' : 'fa-check' }} text-[10px]"></i>
                            </button>
                          </form>
                        </div>
                      </div>
                    @endforeach
                  </div>
                @endif
              </td>
              <td data-label="Status" class="py-4 px-5 whitespace-nowrap">
                @if($agency->is_active)
                  <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Active
                  </span>
                @else
                  <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span> Inactive
                  </span>
                @endif
              </td>
              <td data-label="Actions" class="py-4 px-5 text-right whitespace-nowrap">
                <div class="flex items-center justify-end gap-2">
                  <button type="button"
                          onclick="openEditAgencyModal({{ $agency->id }}, '{{ addslashes($agency->name) }}', '{{ addslashes($agency->code ?? '') }}', '{{ addslashes($agency->description ?? '') }}', '{{ addslashes($agency->contact_email ?? '') }}', '{{ addslashes($agency->contact_phone ?? '') }}', '{{ addslashes($agency->contact_person ?? '') }}', {{ $agency->is_active ? 'true' : 'false' }})"
                          class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-600 hover:text-blue-600 hover:bg-blue-50 border border-slate-200 transition-colors">
                    <i class="fa-solid fa-pen text-[10px] mr-1"></i> Edit
                  </button>
                  <form method="POST" action="{{ route('admin.agencies.partners.toggle', $agency) }}" class="inline">
                    @csrf
                    <button type="submit" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold {{ $agency->is_active ? 'text-rose-600 hover:bg-rose-50 border-rose-200' : 'text-emerald-600 hover:bg-emerald-50 border-emerald-200' }} border transition-colors">
                      {{ $agency->is_active ? 'Deactivate' : 'Activate' }}
                    </button>
                  </form>
                </div>
              </td>
            </tr>
          @empty
            <x-ui.queue-empty :columns="6" message="No agencies match your filters." />
        @endforelse
        </tbody>
      </x-ui.queue-table>
  @else
    {{-- Legacy Registrations Table --}}
    <x-ui.queue-table class="table-fixed">
        <thead>
          <tr class="bg-slate-50/80 text-slate-500 text-xs font-semibold uppercase tracking-wider">
            <th class="py-3 px-5 rounded-l-lg w-[24%]">Agency / Department</th>
            <th class="py-3 px-5 w-[22%]">Representative</th>
            <th class="py-3 px-5 w-[16%]">Office</th>
            <th class="py-3 px-5 w-[10%]">Role</th>
            <th class="py-3 px-5 w-[12%]">Status</th>
            <th class="py-3 px-5 w-[10%]">Submitted</th>
            <th class="py-3 px-5 text-right rounded-r-lg w-[6%]"><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          @forelse($registrations as $reg)
            <tr class="hover:bg-slate-50/80 transition-colors cursor-pointer group" tabindex="0" role="link"
                aria-label="Review {{ $reg->agency_name_claimed }}"
                onclick="window.location='{{ route('admin.agencies.show', $reg) }}'"
                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.location='{{ route('admin.agencies.show', $reg) }}';}">
              <td data-label="Agency" class="py-3.5 px-5">
                <div class="font-bold text-sm text-slate-900 group-hover:text-blue-600 transition-colors">{{ $reg->agency_name_claimed }}</div>
              </td>
              <td data-label="Representative" class="py-3.5 px-5">
                <div class="text-sm font-semibold text-slate-800">{{ $reg->user?->name ?? 'N/A' }}</div>
                <div class="text-[11px] text-slate-400 mt-0.5">{{ $reg->position_title }} · {{ $reg->contact_number }}</div>
              </td>
              <td data-label="Partner Agency" class="py-3.5 px-5 text-xs text-slate-600">
                {{ $reg->partnerAgency?->name ?? 'Unassigned' }}
              </td>
              <td data-label="Role" class="py-3.5 px-5">
                @if($reg->is_office_admin)
                  <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-purple-50 text-purple-700 border border-purple-200">
                    <i class="fa-solid fa-crown text-[10px]" aria-hidden="true"></i> Admin
                  </span>
                @else
                  <span class="text-[11px] text-slate-400 font-medium">Representative</span>
                @endif
              </td>
              <td data-label="Status" class="py-3.5 px-5 whitespace-nowrap">
                @if($reg->status === 'pending')
                  <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                    <i class="fa-solid fa-clock text-[10px]" aria-hidden="true"></i> Pending
                  </span>
                @elseif($reg->status === 'approved')
                  <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <i class="fa-solid fa-circle-check text-[10px]" aria-hidden="true"></i> Approved
                  </span>
                @elseif($reg->status === 'rejected')
                  <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-red-50 text-red-700 border border-red-200">
                    <i class="fa-solid fa-xmark text-[10px]" aria-hidden="true"></i> Rejected
                  </span>
                @else
                  <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                    <i class="fa-solid fa-ban text-[10px]" aria-hidden="true"></i> {{ ucfirst($reg->status) }}
                  </span>
                @endif
              </td>
              <td data-label="Submitted" class="py-3.5 px-5 text-xs text-slate-500 whitespace-nowrap">
                {{ $reg->created_at->format('M d, Y') }}
              </td>
              <td data-label="" class="py-3.5 px-5 text-right whitespace-nowrap">
                <span class="w-7 h-7 rounded-full inline-flex items-center justify-center text-slate-400 group-hover:text-blue-600 group-hover:bg-blue-50 transition-all">
                  <i class="fa-solid fa-chevron-right text-xs" aria-hidden="true"></i>
                </span>
              </td>
            </tr>
          @empty
            <x-ui.queue-empty :columns="7" message="No partner agency requests match your filters." />
        @endforelse
        </tbody>
      </x-ui.queue-table>

    @if($registrations->hasPages())
      <x-ui.queue-pagination :records="$registrations" />
    @endif
  @endif
</x-ui.queue-card>

{{-- MODALS --}}

{{-- Create Agency Modal --}}
<dialog id="createAgencyModal" class="rounded-2xl p-0 backdrop:bg-slate-900/40 shadow-2xl border border-slate-100 max-w-lg w-full">
  <div class="p-6 bg-white">
    <div class="flex items-center justify-between pb-4 border-b border-slate-100">
      <h3 class="text-lg font-bold text-slate-900">Add External Agency</h3>
      <button type="button" onclick="document.getElementById('createAgencyModal').close()" class="text-slate-400 hover:text-slate-600">
        <i class="fa-solid fa-xmark text-lg"></i>
      </button>
    </div>
    <form method="POST" action="{{ route('admin.agencies.partners.store') }}" class="space-y-4 mt-4">
      @csrf
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Agency Name *</label>
        <input type="text" name="name" required class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500" placeholder="e.g. City Engineer's Office">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Agency Code</label>
          <input type="text" name="code" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500" placeholder="e.g. CEO">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Contact Person</label>
          <input type="text" name="contact_person" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500" placeholder="e.g. Engr. Dela Cruz">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Email</label>
          <input type="email" name="email" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500" placeholder="agency@zamboangacity.gov.ph">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Phone</label>
          <input type="text" name="phone" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500" placeholder="e.g. 0917-000-0000">
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Description / Mandate</label>
        <textarea name="description" rows="2" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500" placeholder="Brief mandate or scope of jurisdiction..."></textarea>
      </div>
      <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('createAgencyModal').close()" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800">Cancel</button>
        <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-sm">Save Agency</button>
      </div>
    </form>
  </div>
</dialog>

{{-- Edit Agency Modal --}}
<dialog id="editAgencyModal" class="rounded-2xl p-0 backdrop:bg-slate-900/40 shadow-2xl border border-slate-100 max-w-lg w-full">
  <div class="p-6 bg-white">
    <div class="flex items-center justify-between pb-4 border-b border-slate-100">
      <h3 class="text-lg font-bold text-slate-900">Edit External Agency</h3>
      <button type="button" onclick="document.getElementById('editAgencyModal').close()" class="text-slate-400 hover:text-slate-600">
        <i class="fa-solid fa-xmark text-lg"></i>
      </button>
    </div>
    <form id="editAgencyForm" method="POST" action="" class="space-y-4 mt-4">
      @csrf
      @method('PATCH')
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Agency Name *</label>
        <input type="text" id="edit_agency_name" name="name" required class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Agency Code</label>
          <input type="text" id="edit_agency_code" name="code" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Contact Person</label>
          <input type="text" id="edit_agency_contact_person" name="contact_person" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Email</label>
          <input type="email" id="edit_agency_email" name="email" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Phone</label>
          <input type="text" id="edit_agency_phone" name="phone" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500">
        </div>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Description</label>
        <textarea id="edit_agency_description" name="description" rows="2" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500"></textarea>
      </div>
      <div class="flex items-center gap-2">
        <input type="checkbox" id="edit_agency_is_active" name="is_active" value="1" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
        <label for="edit_agency_is_active" class="text-xs font-medium text-slate-700">Agency is Active</label>
      </div>
      <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('editAgencyModal').close()" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800">Cancel</button>
        <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-sm">Save Changes</button>
      </div>
    </form>
  </div>
</dialog>

{{-- Add User to Agency Modal --}}
<dialog id="addUserModal" class="rounded-2xl p-0 backdrop:bg-slate-900/40 shadow-2xl border border-slate-100 max-w-md w-full">
  <div class="p-6 bg-white">
    <div class="flex items-center justify-between pb-4 border-b border-slate-100">
      <div>
        <h3 class="text-lg font-bold text-slate-900">Add Agency User</h3>
        <p id="addUserAgencyName" class="text-xs text-slate-500 font-medium"></p>
      </div>
      <button type="button" onclick="document.getElementById('addUserModal').close()" class="text-slate-400 hover:text-slate-600">
        <i class="fa-solid fa-xmark text-lg"></i>
      </button>
    </div>
    <form id="addUserForm" method="POST" action="" class="space-y-4 mt-4">
      @csrf
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
        <input type="text" name="name" required class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500" placeholder="e.g. Maria Santos">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Email Address (Login) *</label>
        <input type="email" name="email" required class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500" placeholder="maria.santos@agency.gov.ph">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Password *</label>
        <input type="password" name="password" required minlength="8" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500" placeholder="At least 8 characters">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Phone Number</label>
        <input type="text" name="phone" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500" placeholder="e.g. 0917-123-4567">
      </div>
      <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('addUserModal').close()" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800">Cancel</button>
        <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-sm">Create Account</button>
      </div>
    </form>
  </div>
</dialog>

{{-- Edit Agency User Modal --}}
<dialog id="editUserModal" class="rounded-2xl p-0 backdrop:bg-slate-900/40 shadow-2xl border border-slate-100 max-w-md w-full">
  <div class="p-6 bg-white">
    <div class="flex items-center justify-between pb-4 border-b border-slate-100">
      <h3 class="text-lg font-bold text-slate-900">Edit Agency User</h3>
      <button type="button" onclick="document.getElementById('editUserModal').close()" class="text-slate-400 hover:text-slate-600">
        <i class="fa-solid fa-xmark text-lg"></i>
      </button>
    </div>
    <form id="editUserForm" method="POST" action="" class="space-y-4 mt-4">
      @csrf
      @method('PATCH')
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
        <input type="text" id="edit_user_name" name="name" required class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Email Address *</label>
        <input type="email" id="edit_user_email" name="email" required class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Password (Leave blank to keep current)</label>
        <input type="password" name="password" minlength="8" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500" placeholder="New password if resetting">
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Phone Number</label>
        <input type="text" id="edit_user_phone" name="phone" class="w-full text-sm rounded-lg border-slate-300 focus:ring-blue-500 focus:border-blue-500">
      </div>
      <div class="flex items-center gap-2">
        <input type="checkbox" id="edit_user_is_active" name="is_active" value="1" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
        <label for="edit_user_is_active" class="text-xs font-medium text-slate-700">Account is Active</label>
      </div>
      <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('editUserModal').close()" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800">Cancel</button>
        <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-sm">Save Changes</button>
      </div>
    </form>
  </div>
</dialog>

<script>
  function openEditAgencyModal(id, name, code, description, email, phone, contactPerson, isActive) {
    document.getElementById('editAgencyForm').action = "{{ url('admin/agencies/partners') }}/" + id;
    document.getElementById('edit_agency_name').value = name;
    document.getElementById('edit_agency_code').value = code || '';
    document.getElementById('edit_agency_description').value = description || '';
    document.getElementById('edit_agency_email').value = email || '';
    document.getElementById('edit_agency_phone').value = phone || '';
    document.getElementById('edit_agency_contact_person').value = contactPerson || '';
    document.getElementById('edit_agency_is_active').checked = !!isActive;
    document.getElementById('editAgencyModal').showModal();
  }

  function openAddUserModal(agencyId, agencyName) {
    document.getElementById('addUserForm').action = "{{ url('admin/agencies/partners') }}/" + agencyId + "/users";
    document.getElementById('addUserAgencyName').textContent = 'For ' + agencyName;
    document.getElementById('addUserModal').showModal();
  }

  function openEditUserModal(userId, name, email, phone, isActive) {
    document.getElementById('editUserForm').action = "{{ url('admin/agencies/users') }}/" + userId;
    document.getElementById('edit_user_name').value = name;
    document.getElementById('edit_user_email').value = email;
    document.getElementById('edit_user_phone').value = phone || '';
    document.getElementById('edit_user_is_active').checked = !!isActive;
    document.getElementById('editUserModal').showModal();
  }
</script>

@endsection
