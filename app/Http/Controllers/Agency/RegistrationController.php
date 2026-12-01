<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
