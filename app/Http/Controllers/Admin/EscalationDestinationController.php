<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EscalationDestination;
use App\Models\PartnerAgency;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EscalationDestinationController extends Controller
{
    public function __construct(
        protected AuditLogger $auditLogger
    ) {}

    public function index(): View
    {
        $destinations = EscalationDestination::query()
            ->with('partnerAgency')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(15);

        return view('admin.case-actions.destinations.index', [
            'destinations' => $destinations,
        ]);
    }

    public function create(): View
    {
        $partnerAgencies = PartnerAgency::query()->where('is_active', true)->orderBy('name')->get();

        return view('admin.case-actions.destinations.create', [
            'partnerAgencies' => $partnerAgencies,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $partnerAgencyId = $request->input('partner_agency_id') ?? $request->input('office_id');
        $request->merge(['partner_agency_id' => $partnerAgencyId]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'partner_agency_id' => ['nullable', 'integer', 'exists:partner_agencies,id'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $destination = EscalationDestination::create([
            'name' => $validated['name'],
            'partner_agency_id' => $validated['partner_agency_id'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
            'is_confirmed' => true,
        ]);

        $this->auditLogger->log(
            $request->user(),
            'escalation_destination.created',
            $destination,
            [],
            $destination->toArray()
        );

        return redirect()->route('admin.escalation-destinations.index')
            ->with('success', "Escalation destination '{$destination->name}' added.");
    }

    public function edit(EscalationDestination $escalation_destination): View
    {
        $partnerAgencies = PartnerAgency::query()->where('is_active', true)->orderBy('name')->get();

        return view('admin.case-actions.destinations.edit', [
            'destination' => $escalation_destination,
            'partnerAgencies' => $partnerAgencies,
        ]);
    }

    public function update(Request $request, EscalationDestination $escalation_destination): RedirectResponse
    {
        $partnerAgencyId = $request->input('partner_agency_id') ?? $request->input('office_id');
        $request->merge(['partner_agency_id' => $partnerAgencyId]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'partner_agency_id' => ['nullable', 'integer', 'exists:partner_agencies,id'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $old = $escalation_destination->only(['name', 'partner_agency_id', 'sort_order', 'is_active']);

        $escalation_destination->update([
            'name' => $validated['name'],
            'partner_agency_id' => $validated['partner_agency_id'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->auditLogger->log(
            $request->user(),
            'escalation_destination.updated',
            $escalation_destination,
            $old,
            $escalation_destination->only(['name', 'partner_agency_id', 'sort_order', 'is_active'])
        );

        return redirect()->route('admin.escalation-destinations.index')
            ->with('success', "Escalation destination '{$escalation_destination->name}' updated.");
    }

    public function destroy(Request $request, EscalationDestination $escalation_destination): RedirectResponse
    {
        if ($escalation_destination->escalations()->exists()) {
            return back()->with('error', 'Cannot delete destination because cases have been escalated to it.');
        }

        $name = $escalation_destination->name;
        $escalation_destination->delete();

        $this->auditLogger->log(
            $request->user(),
            'escalation_destination.deleted',
            $escalation_destination,
            ['name' => $name],
            []
        );

        return redirect()->route('admin.escalation-destinations.index')
            ->with('success', "Destination '{$name}' deleted.");
    }
}
