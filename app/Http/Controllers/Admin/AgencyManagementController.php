<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgencyRegistration;
use App\Models\PartnerAgency;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgencyManagementController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', 'string'], 'q' => ['nullable', 'string', 'max:120']]);
        $status = $filters['status'] ?? 'agencies';
        $search = trim($filters['q'] ?? '');
        $term = '%'.$search.'%';

        $agencies = PartnerAgency::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('name', 'like', $term)->orWhere('code', 'like', $term)))
            ->with(['users' => fn ($q) => $q->where('role', 'agency')])
            ->orderBy('name')
            ->get();

        $query = AgencyRegistration::with(['user', 'partnerAgency'])->latest();
        if ($search !== '') {
            $query->where(fn ($match) => $match->where('agency_name_claimed', 'like', $term)
                ->orWhereHas('partnerAgency', fn ($agency) => $agency->where('name', 'like', $term))
                ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $term)->orWhere('email', 'like', $term)));
        }

        if ($status !== 'all' && $status !== 'agencies') {
            $query->where('status', $status);
        }

        $registrations = $query->paginate(20)->withQueryString();

        $counts = [
            'agencies' => $agencies->count(),
            'pending' => AgencyRegistration::where('status', 'pending')->count(),
            'approved' => AgencyRegistration::where('status', 'approved')->count(),
            'rejected' => AgencyRegistration::where('status', 'rejected')->count(),
            'suspended' => AgencyRegistration::where('status', 'suspended')->count(),
            'all' => AgencyRegistration::count(),
        ];

        return view('admin.agencies.index', compact('registrations', 'counts', 'status', 'agencies', 'search'));
    }

    public function show(AgencyRegistration $registration): View
    {
        $registration->load(['user', 'partnerAgency', 'reviewer']);

        $partnerAgencies = PartnerAgency::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('admin.agencies.show', compact('registration', 'partnerAgencies'));
    }

    public function approve(Request $request, AgencyRegistration $registration, AuditLogger $auditLogger): RedirectResponse
    {
        $partnerAgencyId = $request->input('partner_agency_id') ?? $request->input('office_id');
        $request->merge(['partner_agency_id' => $partnerAgencyId]);

        $validated = $request->validate([
            'partner_agency_id' => ['required', 'exists:partner_agencies,id'],
            'is_office_admin' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'min:5', 'max:500'],
        ]);

        $note = ! empty($validated['note']) ? $validated['note'] : 'Registration approved by administrator.';

        DB::transaction(function () use ($registration, $validated, $request, $auditLogger, $note) {
            $user = $registration->user;
            if ($user) {
                $user->update([
                    'partner_agency_id' => $validated['partner_agency_id'],
                    'is_active' => true,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ]);
            }

            $registration->update([
                'partner_agency_id' => $validated['partner_agency_id'],
                'is_office_admin' => $request->boolean('is_office_admin'),
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            $auditLogger->log(
                $request->user(),
                'agency.approved',
                $registration,
                ['status' => 'pending'],
                ['status' => 'approved', 'partner_agency_id' => $validated['partner_agency_id'], 'note' => $note]
            );
        });

        return redirect()->route('admin.agencies.show', $registration)->with('success', 'Agency registration successfully approved.');
    }

    public function reject(Request $request, AgencyRegistration $registration, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'decision_note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        DB::transaction(function () use ($registration, $validated, $request, $auditLogger) {
            $oldStatus = $registration->status;
            $registration->update([
                'status' => 'rejected',
                'decision_note' => $validated['decision_note'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            if ($registration->user) {
                $registration->user->update(['is_active' => false]);
            }

            $auditLogger->log(
                $request->user(),
                'agency.rejected',
                $registration,
                ['status' => $oldStatus],
                ['status' => 'rejected', 'note' => $validated['decision_note']]
            );
        });

        return redirect()->route('admin.agencies.show', $registration)->with('success', 'Agency registration rejected.');
    }

    public function suspend(Request $request, AgencyRegistration $registration, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'decision_note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        DB::transaction(function () use ($registration, $validated, $request, $auditLogger) {
            $oldStatus = $registration->status;
            $registration->update([
                'status' => 'suspended',
                'decision_note' => $validated['decision_note'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            if ($registration->user) {
                $registration->user->update(['is_active' => false]);
            }

            $auditLogger->log(
                $request->user(),
                'agency.suspended',
                $registration,
                ['status' => $oldStatus],
                ['status' => 'suspended', 'note' => $validated['decision_note']]
            );
        });

        return redirect()->route('admin.agencies.show', $registration)->with('success', 'Agency account suspended.');
    }

    public function reinstate(Request $request, AgencyRegistration $registration, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'min:5', 'max:500'],
        ]);

        $note = ! empty($validated['note']) ? $validated['note'] : 'Agency account reinstated by administrator.';

        DB::transaction(function () use ($registration, $request, $auditLogger, $note) {
            $oldStatus = $registration->status;
            $registration->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            if ($registration->user) {
                $registration->user->update(['is_active' => true]);
            }

            $auditLogger->log(
                $request->user(),
                'agency.reinstated',
                $registration,
                ['status' => $oldStatus],
                ['status' => 'approved', 'note' => $note]
            );
        });

        return redirect()->route('admin.agencies.show', $registration)->with('success', 'Agency account reinstated.');
    }

    public function document(AgencyRegistration $registration): StreamedResponse
    {
        if (! $registration->id_document_path || ! Storage::disk('private')->exists($registration->id_document_path)) {
            abort(404, 'Verification document not found.');
        }

        return Storage::disk('private')->response($registration->id_document_path);
    }

    public function storeAgency(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('partner_agencies', 'name')],
            'code' => ['nullable', 'string', 'max:60', Rule::unique('partner_agencies', 'code')],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        PartnerAgency::create([
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'is_active' => true,
            'contact_person' => $validated['contact_person'] ?? null,
            'contact_email' => $validated['contact_email'] ?? $validated['email'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? $validated['phone'] ?? null,
            'address' => $validated['address'] ?? null,
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('success', 'Partner agency added successfully.');
    }

    public function updateAgency(Request $request, PartnerAgency $agency): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('partner_agencies', 'name')->ignore($agency->id)],
            'code' => ['nullable', 'string', 'max:60', Rule::unique('partner_agencies', 'code')->ignore($agency->id)],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $agency->update([
            'name' => $validated['name'],
            'code' => array_key_exists('code', $validated) ? $validated['code'] : $agency->code,
            'contact_person' => $validated['contact_person'] ?? $agency->contact_person,
            'contact_email' => $validated['contact_email'] ?? $validated['email'] ?? $agency->contact_email,
            'contact_phone' => $validated['contact_phone'] ?? $validated['phone'] ?? $agency->contact_phone,
            'address' => $validated['address'] ?? $agency->address,
            'description' => $validated['description'] ?? $agency->description,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $agency->is_active,
        ]);

        return back()->with('success', 'Partner agency updated successfully.');
    }

    public function toggleAgency(Request $request, PartnerAgency $agency): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $agency->update(['is_active' => ! $agency->is_active]);

        return back()->with('success', $agency->is_active ? 'Partner agency activated.' : 'Partner agency deactivated.');
    }

    public function storeUser(Request $request, PartnerAgency $agency): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ];
        if ($request->has('password_confirmation')) {
            $rules['password'][] = 'confirmed';
        }
        $validated = $request->validate($rules);

        DB::transaction(function () use ($validated, $agency, $request): void {
            $created = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => 'agency',
                'partner_agency_id' => $agency->id,
                'is_active' => true,
                'email_verified_at' => now(),
            ]);

            AgencyRegistration::updateOrCreate(
                ['user_id' => $created->id],
                [
                    'partner_agency_id' => $agency->id,
                    'agency_name_claimed' => $agency->name,
                    'position_title' => 'Agency Representative',
                    'contact_number' => $agency->contact_phone ?: 'N/A',
                    'id_document_path' => 'system/admin_created.pdf',
                    'status' => 'approved',
                    'is_office_admin' => true,
                    'reviewed_by' => $request->user()?->id,
                    'reviewed_at' => now(),
                    'decision_note' => 'Account created by system administrator.',
                ]
            );
        });

        return back()->with('success', 'Agency user account created successfully.');
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $user->is_active,
        ]);

        return back()->with('success', 'Agency user account updated.');
    }

    public function toggleUser(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', $user->is_active ? 'Agency user activated.' : 'Agency user deactivated.');
    }

    public function resetUserPassword(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', 'Password reset successfully for '.$user->name);
    }
}
