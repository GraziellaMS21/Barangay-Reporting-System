@extends('layouts.admin')

@section('title', 'User & Staff Accounts')
@section('page-heading', 'User Accounts Directory')

@section('content')
<x-ui.page-header title="User Accounts Directory" subtitle="Manage administrator and barangay staff logins, role presets, and granular permissions.">
    <x-slot:actions>
        <x-ui.button variant="primary" :href="route('admin.users.create')">
            <i class="fa-solid fa-user-plus"></i> + Add User
        </x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

@if(session('requires_reassignment_confirm'))
    <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950">
        <div class="flex items-start gap-3">
            <i class="fa-solid fa-triangle-exclamation text-amber-600 mt-0.5 text-lg"></i>
            <div class="text-sm space-y-2">
                <strong class="block font-bold">Active Assignments Warning (Reassignment Confirmation Required)</strong>
                <p>{{ session('warning') }}</p>
                <form method="POST" action="{{ route('admin.users.deactivate', session('requires_reassignment_confirm')) }}" class="inline-flex items-center gap-3">
                    @csrf
                    <input type="hidden" name="confirm_reassignment" value="1">
                    <x-ui.button size="sm" variant="danger" type="submit">
                        <i class="fa-solid fa-check mr-1"></i> Proceed with Deactivation Anyway
                    </x-ui.button>
                    <a href="{{ route('admin.users.index') }}" class="text-xs font-semibold text-slate-600 hover:text-slate-800">
                        Cancel
                    </a>
                </form>
            </div>
        </div>
    </div>
@elseif(session('warning'))
    <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950">
        <div class="flex items-start gap-3">
            <i class="fa-solid fa-triangle-exclamation text-amber-600 mt-0.5"></i>
            <p class="text-sm">{{ session('warning') }}</p>
        </div>
    </div>
@endif

@if(session('success'))
    <div class="mb-6 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-emerald-950 flex items-center gap-2">
        <i class="fa-solid fa-circle-check text-emerald-600"></i>
        <span class="text-sm font-medium">{{ session('success') }}</span>
    </div>
@endif

@if(session('error'))
    <div class="mb-6 rounded-xl border border-rose-300 bg-rose-50 p-4 text-rose-950 flex items-center gap-2">
        <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
        <span class="text-sm font-medium">{{ session('error') }}</span>
    </div>
@endif

@if(session('generated_password'))
    <div class="mb-6 rounded-xl border border-emerald-300 bg-emerald-50 p-4 text-emerald-950">
        <div class="flex items-start gap-3">
            <i class="fa-solid fa-key text-emerald-600 mt-0.5"></i>
            <div class="text-sm">
                <strong class="block font-bold">Temporary Password Generated (Copy Now)</strong>
                <p class="mt-1">
                    Account: <code class="font-mono font-semibold bg-white px-2 py-0.5 rounded border border-emerald-200">{{ session('generated_email') }}</code>
                    · Temporary Password: <code class="font-mono font-bold bg-white px-2 py-0.5 rounded border border-emerald-200">{{ session('generated_password') }}</code>
                </p>
                <p class="text-xs text-emerald-800 mt-1">This password is shown only once. The user must set a new password upon sign-in.</p>
            </div>
        </div>
    </div>
@endif

<x-ui.card class="mb-6">
    <form method="GET" action="{{ route('admin.users.index') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
        <x-ui.form-field label="Search Name / Email" name="q">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Search user..."
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </x-ui.form-field>

        <x-ui.form-field label="Role" name="role">
            <select name="role" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">All roles</option>
                <option value="admin" @selected(request('role') === 'admin')>Admin</option>
                <option value="staff" @selected(request('role') === 'staff')>Staff</option>
                <option value="agency" @selected(request('role') === 'agency')>Agency</option>
            </select>
        </x-ui.form-field>

        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary">Filter</x-ui.button>
            <x-ui.button variant="ghost" :href="route('admin.users.index')">Clear</x-ui.button>
        </div>
    </form>
</x-ui.card>

<x-ui.table class="users-directory-table">
    <x-slot:header>
        <tr>
            <th class="px-4 py-3 w-[22%]">Name</th>
            <th class="px-4 py-3 w-[26%]">Email</th>
            <th class="px-4 py-3 w-[10%]">Role</th>
            <th class="px-4 py-3 w-[12%]">Permissions</th>
            <th class="px-4 py-3 w-[10%]">Status</th>
            <th class="px-4 py-3 w-[12%]">Last Login</th>
            <th class="px-4 py-3 w-[8%] text-right">Actions</th>
        </tr>
    </x-slot:header>

    @forelse($users as $u)
        @php
            $roleColor = match ($u->role) {
                'admin' => 'amber',
                'agency' => 'purple',
                default => 'blue',
            };
        @endphp
        <tr class="hover:bg-slate-50">
            <td data-label="Name" class="px-4 py-3 font-semibold text-slate-900">
                {{ $u->name }}
                @if($u->role === 'agency')
                    <div class="text-xs font-normal text-purple-700">{{ $u->office?->name ?? 'External Agency' }}</div>
                @elseif($u->personnel?->position)
                    <div class="text-xs font-normal text-slate-500">{{ $u->personnel->position->name }}</div>
                @endif
            </td>
            <td data-label="Email" class="px-4 py-3 text-slate-700">{{ $u->email }}</td>
            <td data-label="Role" class="px-4 py-3">
                <x-ui.badge :color="$roleColor">{{ ucfirst($u->role) }}</x-ui.badge>
            </td>
            <td data-label="Permissions" class="px-4 py-3 text-xs text-slate-600">
                @if($u->role === 'admin')
                    <span class="font-semibold text-slate-800">All ({{ $totalPermissionsCount }} perms)</span>
                @elseif($u->role === 'agency')
                    <span>Agency Portal</span>
                @else
                    <span>{{ $u->permissions->count() }} perms</span>
                @endif
            </td>
            <td data-label="Status" class="px-4 py-3">
                <x-ui.badge :color="$u->is_active ? 'green' : 'slate'" :dot="true">
                    {{ $u->is_active ? 'Active' : 'Inactive' }}
                </x-ui.badge>
            </td>
            <td data-label="Last Login" class="px-4 py-3 text-xs text-slate-500">
                {{ $u->last_login_at ? $u->last_login_at->diffForHumans() : 'Never' }}
            </td>
            <td data-label="Actions" class="px-4 py-3 text-right">
                <div class="flex items-center justify-end gap-2">
                    <x-ui.button size="sm" variant="primary" :href="route('admin.users.edit', $u)">Edit</x-ui.button>
                    <details class="user-actions-menu relative text-left">
                        <summary class="inline-flex min-h-9 w-9 cursor-pointer list-none items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600" aria-label="More actions for {{ $u->name }}" title="More actions">
                            <i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i>
                        </summary>
                        <div class="mt-2 grid min-w-48 gap-1 rounded-lg border border-slate-200 bg-white p-2 shadow-lg">
                            @if($u->role === 'staff')
                                <a href="{{ route('admin.users.permissions.edit', $u) }}" class="rounded px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">Permissions</a>
                            @endif
                            <form method="POST" action="{{ route('admin.users.reset-password', $u) }}">
                                @csrf
                                <button type="submit" class="w-full rounded px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-50">Reset password</button>
                            </form>
                            @if($u->id !== auth()->id())
                                <form method="POST" action="{{ route('admin.users.deactivate', $u) }}">
                                    @csrf
                                    <button type="submit" class="w-full rounded px-3 py-2 text-left text-sm {{ $u->is_active ? 'text-rose-700' : 'text-slate-700' }} hover:bg-slate-50">
                                        {{ $u->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    </details>
                </div>
            </td>
        </tr>
    @empty
        <tr>
            <td colspan="7" class="px-4 py-8 text-center text-slate-500">No user accounts match the current filter.</td>
        </tr>
    @endforelse
</x-ui.table>

<div class="mt-4">
    {{ $users->links() }}
</div>
@endsection
