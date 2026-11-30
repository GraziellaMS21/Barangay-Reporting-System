@extends('layouts.admin')

@section('title', 'Create Response Template')
@section('page-heading', 'Create Response Template')

@section('content')
<div class="w-full min-w-0 space-y-6">
    <x-ui.page-header
        title="Create Response Template"
        subtitle="Configure reusable boilerplate text for case notices, referral transmittals, and public status updates." />

    @if($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.templates.store') }}" class="space-y-6">
        @csrf

        <x-ui.card>
            <div class="space-y-5">
                <x-ui.form-field label="Template Title *" name="title" required hint="Administrative name for selection dropdowns.">
                    <input type="text" name="title" id="title" required
                        value="{{ old('title') }}"
                        class="w-full rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500" placeholder="e.g. First Summons Personal Service Return" />
                </x-ui.form-field>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <x-ui.form-field label="Template Kind *" name="kind" required>
                        <select name="kind" id="kind" required class="w-full rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                            <option value="report_status" @selected(old('kind') === 'report_status')>Report Status Update</option>
                            <option value="hearing_notice" @selected(old('kind') === 'hearing_notice')>Hearing Notice / Summons Remark</option>
                            <option value="referral_note" @selected(old('kind') === 'referral_note')>Agency Referral Transmittal</option>
                            <option value="general" @selected(old('kind') === 'general')>General Correspondence</option>
                        </select>
                    </x-ui.form-field>

                    <x-ui.form-field label="Target Category (Optional)" name="category_id">
                        <select name="category_id" id="category_id" class="w-full rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500">
                            <option value="">-- All Categories --</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" @selected(old('category_id') == $cat->id)>{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </x-ui.form-field>
                </div>

                <x-ui.form-field label="Template Body Content *" name="body" required hint="The text inserted when this template is selected. Available placeholder: @{{tracking_code}}.">
                    <textarea name="body" id="body" required rows="9"
                        class="w-full rounded-lg border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500 font-sans"
                        placeholder="Type standard response text here...">{{ old('body') }}</textarea>
                </x-ui.form-field>

                <div class="flex items-center gap-2 pt-2">
                    <input type="checkbox" name="is_active" id="is_active" value="1"
                        @checked(old('is_active', true))
                        class="rounded border-slate-300 text-blue-600 focus:ring-blue-500" />
                    <label for="is_active" class="text-xs text-slate-700 font-semibold">Active and visible in response selectors</label>
                </div>
            </div>
        </x-ui.card>

        <div class="flex items-center justify-between pt-4 border-t border-slate-200">
            <a href="{{ route('admin.templates.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800">
                Cancel
            </a>
            <x-ui.button type="submit" variant="primary">
                Save Template
            </x-ui.button>
        </div>
    </form>
</div>
@endsection
