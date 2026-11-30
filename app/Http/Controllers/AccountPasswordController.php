<?php

namespace App\Http\Controllers;

use App\Http\Requests\Account\UpdateAccountPasswordRequest;
use App\Services\AuditLogger;
use App\Support\PortalNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AccountPasswordController extends Controller
{
    public function __construct(
        protected AuditLogger $audit,
    ) {}

    public function edit(): View
    {
        return view('account.password', [
            'user' => auth()->user(),
        ]);
    }

    public function update(UpdateAccountPasswordRequest $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            $user->update([
                'password' => Hash::make($request->validated('password')),
                'must_change_password' => false,
            ]);

            $this->audit->log($user, 'user.password_changed', $user, ['must_change_password' => true], ['must_change_password' => false]);
        }

        return redirect(app(PortalNavigation::class)->afterLogin($request))->with('success', 'Password updated successfully.');
    }
}
