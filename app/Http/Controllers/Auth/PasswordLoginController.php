<?php

namespace App\Http\Controllers\Auth;

use App\Actions\SendEmailLink;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sign in with a phone or a confirmed email, and a password, so a regular visitor need not
 * wait for an SMS. The code login stays the way in for everyone without a password.
 */
class PasswordLoginController extends Controller
{
    /** Wrong passwords allowed per phone or email and connection before a one-minute wait. */
    public const MAX_TRIES = 5;

    public function create(): View
    {
        return view('auth.password-login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'login' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:200'],
        ]);
        $typed = (string) $request->input('login');
        $password = (string) $request->input('password');

        if (str_contains($typed, '@')) {
            $email = $identifier = SendEmailLink::normalize($typed);
            $credentials = ['email' => $email, 'password' => $password, fn (Builder $query) => $query->whereNotNull('email_verified_at')];
        } else {
            $identifier = Phone::toE164($typed) ?? throw ValidationException::withMessages(['login' => __('auth.phone_invalid')]);
            $credentials = ['phone' => $identifier, 'password' => $password];
        }

        $key = 'password-login:'.$identifier.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            throw ValidationException::withMessages(['login' => __('auth.password_wait', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        if (! Auth::attempt($credentials, remember: true)) {
            RateLimiter::hit($key, 60);

            if (isset($email) && $this->isUnconfirmed($email, $password)) {
                $request->session()->put(EmailRegisterController::SESSION_EMAIL, $email);

                throw ValidationException::withMessages(['login' => __('auth.email_unconfirmed')]);
            }

            // One message for a wrong password, an unknown phone or email and an account without
            // a password, so the form does not tell strangers who has an account.
            throw ValidationException::withMessages(['login' => __('auth.password_wrong')]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route('my.memorials'));
    }

    /** The right password for an address whose link was never clicked: worth saying so. */
    private function isUnconfirmed(string $email, string $password): bool
    {
        $user = User::query()->where('email', $email)->whereNull('email_verified_at')->first();

        return $user !== null && $user->password !== null && Hash::check($password, $user->password);
    }
}
