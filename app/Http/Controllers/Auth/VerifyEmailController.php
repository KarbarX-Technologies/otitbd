<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The link from the confirmation email: it confirms the address and signs the person in, once. */
class VerifyEmailController extends Controller
{
    public function __invoke(Request $request, string $user, string $hash): RedirectResponse
    {
        $account = $request->hasValidSignature() ? User::query()->find($user) : null;

        if ($account === null || $account->email === null || ! hash_equals(sha1($account->email), $hash)) {
            return redirect()->route('register')->withErrors(['email' => __('auth.email_link_bad')]);
        }

        // Signs in once only: after that the link is no key to the account, even within the hour.
        if ($account->email_verified_at !== null) {
            return redirect()->route('login.password')->with('status', __('auth.email_already_confirmed'));
        }

        $account->forceFill(['email_verified_at' => now()])->save();

        Auth::login($account, remember: true);
        $request->session()->regenerate();
        $request->session()->forget(EmailRegisterController::SESSION_EMAIL);

        return redirect()->intended(route('my.memorials'));
    }
}
