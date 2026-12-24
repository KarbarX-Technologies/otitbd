<?php

namespace App\Http\Controllers\Auth;

use App\Actions\IssueOtp;
use App\Actions\SendEmailLink;
use App\Actions\SignOutOtherDevices;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Forgot password. A phone account signs in with an SMS code and then sets a new password on
 * its account page (no current one asked for just after a code). An email account gets a
 * one-time link from Laravel's password broker.
 */
class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function send(Request $request, IssueOtp $issue, SendEmailLink $emailLink): RedirectResponse
    {
        $request->validate(['login' => ['required', 'string', 'max:254']]);
        $login = (string) $request->input('login');

        if (! str_contains($login, '@')) {
            $phone = Phone::toE164($login) ?? throw ValidationException::withMessages(['login' => __('auth.phone_invalid')]);

            try {
                $issue->handle($phone, $request->ip());
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(['login' => $e->errors()['phone'] ?? [__('auth.otp_unavailable')]]);
            }

            $request->session()->put(OtpLoginController::SESSION_PHONE, $phone);
            $request->session()->forget(OtpLoginController::SESSION_REGISTRATION);
            $request->session()->put('url.intended', route('account.edit').'#password');

            return redirect()->route('login.code');
        }

        $email = SendEmailLink::normalize($login);
        $request->merge(['login' => $email])->validate(['login' => ['email:rfc']], ['login.email' => __('auth.email_invalid')]);

        try {
            $emailLink->throttle($email, $request->ip());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['login' => $e->errors()['email'] ?? []]);
        }

        // Unknown address or the broker's own one-a-minute limit: the screen says the same.
        Password::sendResetLink(['email' => $email]);

        return back()->with('status', __('auth.reset_sent', ['email' => $email]));
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    /**
     * Save the new password, confirm the email (the link proved the inbox), sign out every
     * device and sign this one in. A used, expired or mismatched link fails.
     */
    public function update(Request $request, SignOutOtherDevices $signOut): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
        ], [
            'password.required' => __('account.password_short'),
            'password.min' => __('account.password_short'),
            'password.max' => __('account.password_long'),
            'password.confirmed' => __('account.password_mismatch'),
        ]);

        $resetUser = null;
        $status = Password::reset([
            'email' => SendEmailLink::normalize((string) $request->input('email')),
            'token' => (string) $request->input('token'),
            'password' => (string) $request->input('password'),
        ], function (User $user, string $password) use ($signOut, &$resetUser): void {
            $user->forceFill([
                'password' => $password,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
            $signOut->handle($user, null);
            $resetUser = $user;
        });

        if ($status !== Password::PASSWORD_RESET || ! $resetUser instanceof User) {
            return redirect()->route('password.request')->withErrors(['login' => __('auth.reset_link_bad')]);
        }

        Auth::login($resetUser, remember: true);
        $request->session()->regenerate();

        return redirect()->route('account.edit')->with('status', __('auth.reset_done'));
    }
}
