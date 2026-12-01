<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as ProviderRedirect;

// "Continue with Google". It only signs in an account that already exists: access is still given
// by an admin under /users, never by owning a Google account.
class GoogleController extends Controller
{
    public function redirect(): ProviderRedirect
    {
        abort_unless(config('services.google.client_id'), 404);

        // Always ask which account, or someone refused with the wrong one is sent straight back with it.
        return Socialite::driver('google')->with(['prompt' => 'select_account'])->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless(config('services.google.client_id'), 404);

        try {
            $google = Socialite::driver('google')->user();
        } catch (Exception $e) {
            // Cancelled on Google's page, a stale or forged state, or Google unreachable.
            report($e);

            return $this->refuse('Google sign-in did not finish. Please try again.');
        }

        // An unverified address proves nothing about who owns it.
        if (! ($google->getRaw()['email_verified'] ?? false)) {
            return $this->refuse('Google has not verified this email address.');
        }

        // shortcut: matched by email only; store Google's `sub` if addresses are ever reassigned to other people.
        // A soft-deleted account is not found (SoftDeletes).
        $user = User::where('email', Str::lower((string) $google->getEmail()))->first();

        if (! $user) {
            return $this->refuse('No account uses this Google email. Ask an administrator to add you.');
        }

        // An invited user has no name yet: take Google's.
        if ($user->first_name === '' && $user->last_name === '') {
            $user->update([
                'first_name' => $google->getRaw()['given_name'] ?? (string) $google->getName(),
                'last_name' => $google->getRaw()['family_name'] ?? '',
            ]);
        }

        Auth::login($user);

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    // Back to the sign-in form, with the reason under the email field.
    private function refuse(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => __($message)]);
    }
}
