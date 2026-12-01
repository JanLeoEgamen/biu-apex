<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $before = User::auditSnapshot((int) $request->user()->id);

        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        if ($changes = AuditLog::diff($before, User::auditSnapshot((int) $request->user()->id))) {
            AuditLog::record('Edited their profile', $before['email'], $changes);
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        // The self-service route must not be a way around the Super Admin rule.
        if (User::isSuperAdmin((int) $user->id)) {
            return back()->withErrors(['password' => 'A Super Admin account cannot be deleted.'], 'userDeletion');
        }

        AuditLog::record('Deleted their own account', $user->email);

        Auth::logout();

        // The same soft delete as the Users page: it also drops the account's roles.
        User::deleteUser((int) $user->id);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
