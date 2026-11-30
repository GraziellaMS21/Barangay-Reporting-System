@foreach($referrals as $ref)
    @php
        [$label, $color, $nextAction] = match ($ref->status) {
            'sent' => ['Awaiting acknowledgment', 'amber', 'Acknowledge referral'],
            'acknowledged' => ['Acknowledged', 'blue', 'Post progress'],
            'action_taken', 'in_progress' => ['In progress', 'green', 'Post progress'],
            'on_hold' => ['On hold', 'amber', 'Review hold'],
            'returned_to_staff' => ['Returned', 'red', ''],
            'closed' => ['Closed ('.ucfirst($ref->outcome ?? 'Resolved').')', 'slate', ''],
            default => [ucfirst($ref->status), 'slate', ''],
        };
    @endphp
    <x-ui.assigned-queue-row :url="route('agency.referrals.show', $ref)" :reference="$ref->reference_no"
        :category="$ref->report?->category?->name ?? ($ref->case_id ? 'Barangay Case' : 'Community Concern')"
        :location="$ref->report?->purok?->name ?? 'Location not provided'" :priority="$ref->report?->urgency">
        <x-slot:summary>{{ Str::limit($ref->referral_text, 65) }}</x-slot:summary>
        <x-slot:status><x-ui.badge :color="$color">{{ $label }}</x-ui.badge></x-slot:status>
        <x-slot:next><span class="text-xs text-slate-600">{{ $nextAction }}</span></x-slot:next>
        <x-slot:target><span class="text-xs text-slate-600">{{ ($ref->expected_completion_date ?? $ref->follow_up_at)?->format('M j, Y') ?? 'Not scheduled' }}</span></x-slot:target>
    </x-ui.assigned-queue-row>
@endforeach
