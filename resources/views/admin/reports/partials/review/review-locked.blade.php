<section class="rw-step-panel p-5 space-y-4" data-workspace-panel="1" aria-label="Completed review" hidden>
  <div class="flex items-center justify-between gap-2">
    <h3 class="text-sm font-bold text-slate-900">Review completed</h3>
    <span class="text-xs font-semibold text-slate-600">Read only</span>
  </div>
  <dl class="grid gap-3 text-sm sm:grid-cols-2">
    <div><dt class="font-semibold">Category</dt><dd>{{ $report->category?->name ?? 'Unclassified' }}</dd></div>
    <div><dt class="font-semibold">Urgency</dt><dd>{{ $report->urgency ?? 'Not set' }}</dd></div>
    <div><dt class="font-semibold">Purok</dt><dd>{{ $report->purok?->name ?? 'Not set' }}</dd></div>
    <div><dt class="font-semibold">Landmark</dt><dd>{{ $report->landmark ?? 'Not provided' }}</dd></div>
    <div class="sm:col-span-2"><dt class="font-semibold">Reviewed description</dt><dd class="whitespace-pre-wrap break-words">{{ $report->staff_description ?? $report->description }}</dd></div>
  </dl>
  <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm">
    <h4 class="font-semibold">AI analysis</h4>
    @if($aiReady)
      <p>{{ $aiCategoryLabel ?? 'Unclassified' }} &middot; {{ $aiUrgency ?? 'No urgency suggested' }}</p>
      <p class="whitespace-pre-wrap break-words">{{ $aiDescription }}</p>
    @else
      <p>No AI suggestions available.</p>
    @endif
  </div>
  <div class="flex items-center justify-between gap-3 pt-3 border-t border-slate-200">
    <div>
      @if(!$isCompleted && !$emergencyActionOnly && auth()->user()?->isStaff())
        <details @if($errors->reviewInfo->any()) open @endif>
          <summary class="btn btn-outline cursor-pointer">Edit info</summary>
          <form action="{{ route('admin.reports.review-info', $report) }}" method="POST" class="mt-3 space-y-3">
            @csrf
            @method('PATCH')
            @if($errors->reviewInfo->any())
              <ul class="text-sm text-red-700" role="alert">@foreach($errors->reviewInfo->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
              <label class="text-sm">Category
                <select required name="category_id" class="block w-full rounded-lg border border-slate-300 p-2">
                  @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected((int) old('category_id', $report->category_id) === $category->id)>{{ $category->name }}</option>
                  @endforeach
                </select>
              </label>
              <label class="text-sm">Urgency
                <select required name="urgency" class="block w-full rounded-lg border border-slate-300 p-2">
                  @foreach(['Low', 'Medium', 'High', 'Critical'] as $urgency)
                    <option @selected(old('urgency', $report->urgency) === $urgency)>{{ $urgency }}</option>
                  @endforeach
                </select>
              </label>
              <label class="text-sm">Purok
                <select name="purok_id" class="block w-full rounded-lg border border-slate-300 p-2">
                  <option value="">Not set</option>
                  @foreach($puroks as $purok)
                    <option value="{{ $purok->id }}" @selected((int) old('purok_id', $report->purok_id) === $purok->id)>{{ $purok->name }}</option>
                  @endforeach
                </select>
              </label>
              <label class="text-sm">Landmark
                <input name="landmark" maxlength="255" value="{{ old('landmark', $report->landmark) }}" class="block w-full rounded-lg border border-slate-300 p-2">
              </label>
            </div>
            <label class="block text-sm">Reviewed description
              <textarea required name="staff_description" maxlength="2000" rows="3" class="block w-full rounded-lg border border-slate-300 p-2">{{ old('staff_description', $report->staff_description ?? $report->description) }}</textarea>
            </label>
            <label class="block text-sm">Reason for editing
              <input required name="reason" maxlength="500" class="block w-full rounded-lg border border-slate-300 p-2">
            </label>
            <button class="btn btn-small btn-navy" type="submit">Save</button>
            <button class="btn btn-small btn-outline" type="button" onclick="this.form.reset(); this.closest('details').open = false;">Cancel</button>
          </form>
        </details>
      @endif
    </div>
    @if(!$emergencyActionOnly)
      <button type="button" class="btn btn-small btn-navy ml-auto" onclick="document.querySelector('[data-workspace-step=\'2\']')?.click() || (window.setWorkspaceStep && window.setWorkspaceStep(2))">
        <span>Next: Route &amp; Assign</span>
        <i class="fa-solid fa-arrow-right text-xs"></i>
      </button>
    @endif
  </div>
</section>
