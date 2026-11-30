<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgencyRegistration;
use App\Models\Office;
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

        $agencies = Office::where(function ($query) {
            $query->where('is_external', true)->orWhere('type', 'external');
        })
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->where('name', 'like', $term)->orWhere('code', 'like', $term)))
            ->with(['users' => fn ($q) => $q->where('role', 'agency')])
            ->orderBy('name')
            ->get();

        $query = AgencyRegistration::with(['user', 'office'])->latest();
        if ($search !== '') {
            $query->where(fn ($match) => $match->where('agency_name_claimed', 'like', $term)
                ->orWhereHas('office', fn ($office) => $office->where('name', 'like', $term))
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
        $registration->load(['user', 'office', 'reviewer']);

        $offices = Office::where('is_active', true)
            ->where(function ($query) {
                $query->where('is_external', true)
                    ->orWhere('type', 'external');
            })
            ->orderBy('name')
            ->get();

        return view('admin.agencies.show', compact('registration', 'offices'));
    }

    public function approve(Request $request, AgencyRegistration $registration, AuditLogger $auditLogger): RedirectResponse
    {
        $validated = $request->validate([
            'office_id' => ['required', 'exists:offices,id'],
            'is_office_admin' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'min:5', 'max:500'],
        ]);

        $note = ! empty($validated['note']) ? $validated['note'] : 'Registration approved by administrator.';

        DB::transaction(function () use ($registration, $validated, $request, $auditLogger, $note) {
            $user = $registration->user;
            if ($user) {
                $user->update([
                    'office_id' => $validated['office_id'],
                    'is_active' => true,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ]);
            }

            $registration->update([
                'office_id' => $validated['office_id'],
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
                ['status' => 'approved', 'office_id' => $validated['office_id'], 'note' => $note]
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
            'name' => ['required', 'string', 'max:255', Rule::unique('offices', 'name')],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        Office::create([
            'name' => $validated['name'],
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
            'contact_person' => $validated['contact_person'] ?? null,
            'contact_email' => $validated['contact_email'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? null,
            'address' => $validated['address'] ?? null,
        ]);

        return back()->with('success', 'Agency added successfully.');
    }

    public function updateAgency(Request $request, Office $office): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('offices', 'name')->ignore($office->id)],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $office->update([
            'name' => $validated['name'],
            'contact_person' => $validated['contact_person'] ?? null,
            'contact_email' => $validated['contact_email'] ?? null,
            'contact_phone' => $validated['contact_phone'] ?? null,
            'address' => $validated['address'] ?? null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $office->is_active,
        ]);

        return back()->with('success', 'Agency updated successfully.');
    }

    public function toggleAgency(Request $request, Office $office): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $office->update(['is_active' => ! $office->is_active]);

        return back()->with('success', $office->is_active ? 'Agency activated.' : 'Agency deactivated.');
    }

    public function storeUser(Request $request, Office $office): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'agency',
            'office_id' => $office->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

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
