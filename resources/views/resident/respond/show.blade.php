@extends('layouts.app')

@section('title', $infoRequest->form_type === \App\Models\ConcernInfoRequest::TYPE_BLOTTER ? __('respond.title_blotter') : __('respond.title_complaint'))

@section('hero')
  <section class="hero">
    <div class="hero-inner">
      <div>
        <h1>{{ $infoRequest->form_type === \App\Models\ConcernInfoRequest::TYPE_BLOTTER ? __('respond.title_blotter') : __('respond.title_complaint') }}</h1>
        <p>{{ $infoRequest->form_type === \App\Models\ConcernInfoRequest::TYPE_BLOTTER ? __('respond.subtitle_blotter') : __('respond.subtitle_complaint') }}</p>
      </div>
      <div class="hero-seal" aria-hidden="true"><img src="{{ asset('storage/calarian-seal.png') }}" alt=""></div>
    </div>
  </section>
@endsection

@section('content')
<div class="max-w-3xl mx-auto space-y-5 py-4">
  <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-xs text-blue-900 space-y-1.5">
    <p class="font-bold">
      {{ __('respond.concern_label') }}: <span class="font-mono">{{ $concernCode }}</span>
    </p>
    <p>{{ __('respond.review_notice') }}</p>
    @if($infoRequest->form_type === \App\Models\ConcernInfoRequest::TYPE_BLOTTER)
      <p class="font-semibold">{{ __('respond.blotter_not_complaint_notice') }}</p>
    @endif
  </div>

  @if($errors->any())
    <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-900">
      <p class="font-bold mb-1">Please check the highlighted fields:</p>
      <ul class="list-disc pl-4 space-y-0.5">
        @foreach($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  <form method="POST" action="{{ route('respond.store', ['token' => $token]) }}" enctype="multipart/form-data" class="space-y-5">
    @csrf

    @if($infoRequest->form_type === \App\Models\ConcernInfoRequest::TYPE_BLOTTER)
      <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">{{ __('respond.sections.reporter') }}</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
          <div class="sm:col-span-2">
            <label for="reporter_name" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.reporter_name') }} <span class="text-rose-600">*</span></label>
            <input type="text" id="reporter_name" name="reporter_name" required maxlength="150"
                   value="{{ old('reporter_name', $prefill['name']) }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div>
            <label for="reporter_contact" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.reporter_contact') }}</label>
            <input type="text" id="reporter_contact" name="reporter_contact" maxlength="50"
                   value="{{ old('reporter_contact', $prefill['contact']) }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div>
            <label for="reporter_address" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.reporter_address') }}</label>
            <input type="text" id="reporter_address" name="reporter_address" maxlength="255"
                   value="{{ old('reporter_address') }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
        </div>
      </div>

      <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">{{ __('respond.sections.incident') }}</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
          <div>
            <label for="incident_date" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.incident_date') }} <span class="text-rose-600">*</span></label>
            <input type="date" id="incident_date" name="incident_date" required max="{{ now()->toDateString() }}"
                   value="{{ old('incident_date', $prefill['incident_date']) }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div>
            <label for="incident_time" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.incident_time') }}</label>
            <input type="text" id="incident_time" name="incident_time" maxlength="20" placeholder="e.g. 2:30 PM"
                   value="{{ old('incident_time') }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div>
            <label for="purok_id" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.purok_id') }}</label>
            <select id="purok_id" name="purok_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white">
              <option value="">Select Purok</option>
              @foreach($puroks as $purok)
                <option value="{{ $purok->id }}" @selected((string) old('purok_id', $prefill['purok_id']) === (string) $purok->id)>{{ $purok->name }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label for="incident_type" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.incident_type') }}</label>
            <input type="text" id="incident_type" name="incident_type" maxlength="100"
                   value="{{ old('incident_type', $prefill['incident_type']) }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div class="sm:col-span-2">
            <label for="incident_location" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.incident_location') }}</label>
            <input type="text" id="incident_location" name="incident_location" maxlength="255"
                   value="{{ old('incident_location', $prefill['location']) }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
        </div>
      </div>

      <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">{{ __('respond.sections.other_person') }}</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
          <div>
            <label for="respondent_name" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.respondent_name') }}</label>
            <input type="text" id="respondent_name" name="respondent_name" maxlength="150"
                   value="{{ old('respondent_name') }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div>
            <label for="respondent_details" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.respondent_details') }}</label>
            <input type="text" id="respondent_details" name="respondent_details" maxlength="500"
                   value="{{ old('respondent_details') }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
        </div>
      </div>

      <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">{{ __('respond.sections.narrative') }}</h2>
        <div class="text-xs">
          <label for="narrative" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.narrative') }} <span class="text-rose-600">*</span></label>
          <textarea id="narrative" name="narrative" rows="5" required minlength="10" maxlength="5000"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">{{ old('narrative', $prefill['narrative']) }}</textarea>
        </div>
      </div>

      <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
        <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">{{ __('respond.sections.attachments') }}</h2>
        <div class="text-xs">
          <label for="attachments" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.attachments') }}</label>
          <input type="file" id="attachments" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.pdf,.docx"
                 class="w-full text-xs text-slate-700">
        </div>
      </div>
    @else
      <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">{{ __('respond.sections.complainant') }}</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
          <div>
            <label for="complainant_name" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.complainant_name') }} <span class="text-rose-600">*</span></label>
            <input type="text" id="complainant_name" name="complainant_name" required minlength="2" maxlength="150"
                   value="{{ old('complainant_name', $prefill['name']) }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div>
            <label for="complainant_alias" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.complainant_alias') }}</label>
            <input type="text" id="complainant_alias" name="complainant_alias" maxlength="100"
                   value="{{ old('complainant_alias') }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div>
            <label for="complainant_contact" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.complainant_contact') }} <span class="text-rose-600">*</span></label>
            <input type="text" id="complainant_contact" name="complainant_contact" required maxlength="50"
                   value="{{ old('complainant_contact', $prefill['contact']) }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div>
            <label for="complainant_residency_claim" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.complainant_residency_claim') }} <span class="text-rose-600">*</span></label>
            <select id="complainant_residency_claim" name="complainant_residency_claim" required
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white">
              <option value="resident" @selected(old('complainant_residency_claim', 'resident') === 'resident')>{{ __('respond.residency_options.resident') }}</option>
              <option value="non_resident" @selected(old('complainant_residency_claim') === 'non_resident')>{{ __('respond.residency_options.non_resident') }}</option>
            </select>
          </div>
          <div class="sm:col-span-2">
            <label for="complainant_address" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.complainant_address') }} <span class="text-rose-600">*</span></label>
            <textarea id="complainant_address" name="complainant_address" rows="2" required maxlength="500"
                      class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">{{ old('complainant_address') }}</textarea>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">{{ __('respond.sections.respondent') }}</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
          <div>
            <label for="respondent_name" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.respondent_full_name') }} <span class="text-rose-600">*</span></label>
            <input type="text" id="respondent_name" name="respondent_name" required minlength="2" maxlength="150"
                   value="{{ old('respondent_name') }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div>
            <label for="respondent_alias" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.respondent_alias') }}</label>
            <input type="text" id="respondent_alias" name="respondent_alias" maxlength="100"
                   value="{{ old('respondent_alias') }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div>
            <label for="respondent_contact" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.respondent_contact') }}</label>
            <input type="text" id="respondent_contact" name="respondent_contact" maxlength="50"
                   value="{{ old('respondent_contact') }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div class="sm:col-span-2">
            <label for="respondent_address" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.respondent_address') }} <span class="text-rose-600">*</span></label>
            <textarea id="respondent_address" name="respondent_address" rows="2" required maxlength="500"
                      class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">{{ old('respondent_address') }}</textarea>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2">{{ __('respond.sections.facts') }}</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
          <div class="sm:col-span-2">
            <label for="what_happened" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.what_happened') }} <span class="text-rose-600">*</span></label>
            <textarea id="what_happened" name="what_happened" rows="4" required minlength="10" maxlength="5000"
                      class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">{{ old('what_happened', $prefill['narrative']) }}</textarea>
          </div>
          <div>
            <label for="when_happened" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.when_happened') }}</label>
            <input type="datetime-local" id="when_happened" name="when_happened"
                   value="{{ old('when_happened') }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div>
            <label for="purok_id" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.purok_id') }}</label>
            <select id="purok_id" name="purok_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white">
              <option value="">Select Purok</option>
              @foreach($puroks as $purok)
                <option value="{{ $purok->id }}" @selected((string) old('purok_id', $prefill['purok_id']) === (string) $purok->id)>{{ $purok->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="sm:col-span-2">
            <label for="where_happened" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.where_happened') }}</label>
            <input type="text" id="where_happened" name="where_happened" maxlength="500"
                   value="{{ old('where_happened', $prefill['location']) }}"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">
          </div>
          <div class="sm:col-span-2">
            <label for="rights_violated" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.rights_violated') }}</label>
            <textarea id="rights_violated" name="rights_violated" rows="2" maxlength="2000"
                      class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">{{ old('rights_violated') }}</textarea>
          </div>
          <div class="sm:col-span-2">
            <label for="relief_requested" class="block font-semibold text-slate-700 mb-1">{{ __('respond.fields.relief_requested') }}</label>
            <textarea id="relief_requested" name="relief_requested" rows="2" maxlength="2000"
                      class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900">{{ old('relief_requested') }}</textarea>
          </div>
        </div>
      </div>
    @endif

    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-[11px] text-slate-600">
      {{ __('respond.privacy_notice') }}
    </div>

    <div class="flex justify-end">
      <button type="submit" class="btn btn-navy w-full sm:w-auto">
        {{ $infoRequest->form_type === \App\Models\ConcernInfoRequest::TYPE_BLOTTER ? __('respond.submit_blotter') : __('respond.submit_complaint') }}
      </button>
    </div>
  </form>
</div>
@endsection
