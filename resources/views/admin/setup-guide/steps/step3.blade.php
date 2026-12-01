<form id="setup-guide-step-form" method="POST" action="{{ route('admin.setup-guide.store', ['step' => 3]) }}">
  @csrf
</form>

<div class="space-y-4">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
    <p class="text-xs text-slate-600">
      Add real external partner agencies that handle referrals outside barangay authority. Leave optional contact fields blank if unknown — never enter placeholders.
    </p>
    <a href="{{ route('admin.agencies.index') }}" class="text-xs font-semibold text-blue-700 hover:underline shrink-0">
      Invite agency accounts &rarr;
    </a>
  </div>

  {{-- One-click Suggested Agencies chips (prefill only; nothing created until Add is pressed) --}}
  <div class="flex flex-wrap items-center gap-2 p-3 rounded-xl border border-slate-200 bg-slate-50">
    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Suggested agencies:</span>
    @foreach(['City Engineering Office', 'City Health Office', 'CSWDO', 'Public Utility Office'] as $suggestedName)
      <button type="button"
              data-suggest-agency="{{ $suggestedName }}"
              class="px-2.5 py-1 rounded-full text-xs font-semibold border border-slate-300 bg-white hover:bg-blue-50 hover:border-blue-300 text-slate-700 cursor-pointer">
        + {{ $suggestedName }}
      </button>
    @endforeach
  </div>

  <x-setup.add-row-table
    id="setup-agencies-table"
    title="Partner Agencies"
    :columns="[
        ['key' => 'name', 'label' => 'Agency Name', 'type' => 'text', 'required' => true, 'placeholder' => 'e.g. City Engineering Office'],
        ['key' => 'contact_person', 'label' => 'Contact Person', 'type' => 'text', 'placeholder' => 'Optional'],
        ['key' => 'contact_phone', 'label' => 'Phone', 'type' => 'text', 'placeholder' => 'Optional'],
        ['key' => 'contact_email', 'label' => 'Email', 'type' => 'email', 'placeholder' => 'Optional'],
        ['key' => 'portal_accounts', 'label' => 'Portal Accounts', 'type' => 'readonly', 'addable' => false, 'editable' => false],
    ]"
    :rows="$agencyRows ?? []"
    :store-route="route('admin.setup-guide.agencies.store')"
    update-route-template="/admin/setup-guide/agencies/__ID__"
    toggle-route-template="/admin/setup-guide/agencies/__ID__/toggle"
    delete-route-template="/admin/setup-guide/agencies/__ID__"
    empty-text="No partner agencies added yet. Add one below or skip this step if all concerns are handled internally."
    add-button-label="Add Agency"
  />
</div>

<script>
(function() {
    document.querySelectorAll('[data-suggest-agency]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const tableRoot = document.getElementById('setup-agencies-table');
            if (!tableRoot) return;
            const nameInput = tableRoot.querySelector('[data-add-input="name"]');
            if (nameInput) {
                nameInput.value = btn.getAttribute('data-suggest-agency');
                nameInput.focus();
            }
        });
    });
})();
</script>
