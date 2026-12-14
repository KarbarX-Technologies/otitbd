<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sign in with the phone and a password, so a regular visitor need not wait for an SMS.
 * Only for accounts that set a password; the code login stays the way in for everyone.
 */
class PasswordLoginController extends Controller
{
    /** Wrong passwords allowed per phone and connection before a one-minute wait. */
    public const MAX_TRIES = 5;

    public function create(): View
    {
        return view('auth.password-login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'max:200'],
        ]);
        $phone = Phone::toE164((string) $request->input('phone'));

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('auth.phone_invalid')]);
        }

        $key = 'password-login:'.$phone.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            throw ValidationException::withMessages(['phone' => __('auth.password_wait', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        // One message for a wrong password, an unknown number and an account without a
        // password, so the form does not tell strangers which numbers have accounts.
        if (! Auth::attempt(['phone' => $phone, 'password' => (string) $request->input('password')], remember: true)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['phone' => __('auth.password_wrong')]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }
}
