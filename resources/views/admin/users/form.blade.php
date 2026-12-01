@extends('layouts.admin')

@section('title', $user->exists ? "Edit User: {$user->name}" : 'Create User Account')
@section('page-heading', $user->exists ? 'Edit User Account' : 'Create User Account')

@section('content')
<x-ui.page-header :title="$user->exists ? 'Edit User: '.$user->name : 'Create User Account'" subtitle="Configure user login details, system role, and access assignments.">
    <x-slot:actions>
        <x-ui.button variant="secondary" :href="route('admin.users.index')">
            <i class="fa-solid fa-arrow-left"></i> Back to Users
        </x-ui.button>
        @if($user->exists && $user->role === 'staff')
            <x-ui.button variant="secondary" :href="route('admin.users.permissions.edit', $user)">
                <i class="fa-solid fa-key"></i> Granular Permissions
            </x-ui.button>
        @endif
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" enctype="multipart/form-data" class="w-full min-w-0 space-y-6">
    @csrf
    @if($user->exists)
        @method('PUT')
    @endif

    <x-ui.card title="Account Information">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            {{-- 1. System Role first --}}
            <x-ui.form-field label="System Role" name="role" :required="true" hint="Select access tier: Administrator (full access), Staff (granular), or Partner Agency (external portal).">
                <select id="role-select" name="role" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="staff" @selected(old('role', $user->role ?? 'staff') === 'staff')>Staff (Internal Operations)</option>
                    <option value="admin" @selected(old('role', $user->role) === 'admin')>Administrator (Full System Access)</option>
                    <option value="agency" @selected(old('role', $user->role) === 'agency')>Partner Agency (External Portal Only)</option>
                </select>
            </x-ui.form-field>

            <x-ui.form-field label="Full Name" name="name" :required="true">
                <input id="name" name="name" type="text" required maxlength="120" value="{{ old('name', $user->name) }}"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="e.g. Maria Clara Delos Santos">
            </x-ui.form-field>

            <x-ui.form-field label="Email Address" name="email" :required="true">
                <input id="email" name="email" type="email" required maxlength="150" value="{{ old('email', $user->email) }}"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="e.g. secretary@calarian.gov.ph">
            </x-ui.form-field>

            <x-ui.form-field label="Contact Number (Optional)" name="contact_number">
                <input id="contact_number" name="contact_number" type="text" maxlength="50" value="{{ old('contact_number', $user->contact_number) }}"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="e.g. 0917-123-4567">
            </x-ui.form-field>

            {{-- 2. Position: available for admin and staff --}}
            <div id="position-container" class="space-y-1">
                @php
                    $selectedPosition = old('position', $user->position);
                @endphp
                <x-ui.form-field label="Barangay Position (Optional)" name="position" hint="Official position in the barangay hierarchy.">
                    <select id="position" name="position" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">-- No specific position assigned --</option>
                        @foreach($positions ?? [] as $posValue => $posLabel)
                            <option value="{{ $posValue }}" @selected((string) $selectedPosition === (string) $posValue)>{{ $posLabel }}</option>
                        @endforeach
                    </select>
                </x-ui.form-field>
            </div>

            {{-- 3. Preset: required for staff, forbidden for agency, hidden for admin --}}
            <div id="preset-container" class="space-y-1">
                <x-ui.form-field label="Permission Preset (Staff)" name="preset" hint="Initializes or updates granular permissions for this staff member.">
                    <select id="preset" name="preset" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">{{ $user->exists ? 'Keep current custom permissions' : '-- Select a permission preset --' }}</option>
                        @foreach($presets as $presetKey => $presetMeta)
                            <option value="{{ $presetKey }}" @selected(old('preset') === $presetKey)>{{ $presetMeta['label'] }}</option>
                        @endforeach
                    </select>
                </x-ui.form-field>
            </div>

            {{-- 4. Partner Agency: required for agency, prohibited for admin/staff --}}
            <div id="office-container" class="space-y-1">
                @php
                    $selectedPartnerAgencyId = old('partner_agency_id', $user->partner_agency_id);
                @endphp
                <x-ui.form-field label="Partner Agency" name="partner_agency_id" :required="true" hint="Required for agency accounts. Limits portal visibility strictly to referrals for this agency.">
                    <select id="partner_agency_id" name="partner_agency_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">-- Select partner agency --</option>
                        @foreach($partnerAgencies ?? [] as $agency)
                            <option value="{{ $agency->id }}" @selected((string)$selectedPartnerAgencyId === (string)$agency->id)>{{ $agency->name }}</option>
                        @endforeach
                    </select>
                </x-ui.form-field>
            </div>

            <x-ui.form-field label="Password (Optional)" name="password" hint="Min 10 characters. Leave blank to auto-generate a temporary password (new accounts) or keep existing password.">
                <input id="password" name="password" type="password" minlength="10" autocomplete="new-password"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </x-ui.form-field>

            <div class="flex flex-col justify-center gap-3 pt-4">
                <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->exists ? $user->is_active : true))>
                    <span>Account is active</span>
                </label>

                <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input type="hidden" name="must_change_password" value="0">
                    <input type="checkbox" name="must_change_password" value="1" @checked(old('must_change_password', $user->exists ? $user->must_change_password : true))>
                    <span>Require password change on next sign-in</span>
                </label>
            </div>
        </div>
    </x-ui.card>

    {{-- Official Term & Signatory Details (Admin/Staff only) --}}
    <div id="official-details-container">
        <x-ui.card title="Official Term & Signatory Authorization">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-ui.form-field label="Term Start (Optional)" name="term_start">
                    <input id="term_start" name="term_start" type="date" value="{{ old('term_start', $user->term_start?->format('Y-m-d')) }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </x-ui.form-field>

                <x-ui.form-field label="Term End (Optional)" name="term_end" hint="Leave blank for an ongoing term.">
                    <input id="term_end" name="term_end" type="date" value="{{ old('term_end', $user->term_end?->format('Y-m-d')) }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </x-ui.form-field>

                <div class="flex flex-col justify-center gap-2">
                    <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="hidden" name="is_signatory" value="0">
                        <input type="checkbox" name="is_signatory" value="1" @checked(old('is_signatory', $user->is_signatory))>
                        <span>Authorized official signatory for barangay documents</span>
                    </label>
                </div>

                <x-ui.form-field label="Digital Signature (PNG, Optional)" name="signature" hint="Transparent PNG up to 1 MB. Printed on official notices and certificates.">
                    <input id="signature" name="signature" type="file" accept="image/png"
                           class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm bg-white">
                    @if($user->signature_path)
                        <label class="mt-2 inline-flex items-center gap-2 text-xs text-rose-700">
                            <input type="checkbox" name="remove_signature" value="1">
                            <span>Remove existing signature image</span>
                        </label>
                    @endif
                </x-ui.form-field>

                <div class="md:col-span-2">
                    <x-ui.form-field label="Notes (Optional)" name="notes">
                        <textarea id="notes" name="notes" rows="2" maxlength="2000"
                                  class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                  placeholder="Optional notes on designation, committee duties, or term history...">{{ old('notes', $user->notes) }}</textarea>
                    </x-ui.form-field>
                </div>
            </div>
        </x-ui.card>
    </div>

    <div class="flex items-center justify-end gap-3">
        <x-ui.button variant="ghost" :href="route('admin.users.index')">Cancel</x-ui.button>
        <x-ui.button type="submit" variant="primary">{{ $user->exists ? 'Save User' : 'Create User' }}</x-ui.button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const roleSelect = document.getElementById('role-select');
    const posContainer = document.getElementById('position-container');
    const presetContainer = document.getElementById('preset-container');
    const officeContainer = document.getElementById('office-container');
    const officialContainer = document.getElementById('official-details-container');

    function syncRoleFields() {
        const role = roleSelect.value;
        if (role === 'agency') {
            posContainer.style.display = 'none';
            presetContainer.style.display = 'none';
            officeContainer.style.display = 'block';
            if (officialContainer) officialContainer.style.display = 'none';
        } else if (role === 'admin') {
            posContainer.style.display = 'block';
            presetContainer.style.display = 'none';
            officeContainer.style.display = 'none';
            if (officialContainer) officialContainer.style.display = 'block';
        } else { // staff
            posContainer.style.display = 'block';
            presetContainer.style.display = 'block';
            officeContainer.style.display = 'none';
            if (officialContainer) officialContainer.style.display = 'block';
        }
    }

    roleSelect.addEventListener('change', syncRoleFields);
    syncRoleFields();
});
</script>
@endsection
