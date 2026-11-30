<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Models\AgencyRegistration;
use App\Models\Office;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RegistrationController extends Controller
{
    public function show(): View|RedirectResponse
    {
        return redirect()->route('login')->with('error', 'Self-service agency registration is disabled. Agency accounts are provisioned by barangay administrators only.');
    }

    public function store(Request $request, AuditLogger $auditLogger): RedirectResponse
    {
        abort(403, 'Self-service agency registration is disabled. Agency accounts are provisioned by barangay administrators only.');
    }

    public function pending(): View
    {
        return view('agency.pending');
    }
}
