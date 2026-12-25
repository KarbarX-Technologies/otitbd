<?php

namespace App\Http\Controllers\Auth;

use App\Actions\IssueOtp;
use App\Actions\SendEmailLink;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Open an account with a phone or an email, and a password. A phone account is made once its
 * SMS code is entered; an email account cannot sign in until the link sent to it is clicked.
 */
class EmailRegisterController extends Controller
{
    public const SESSION_EMAIL = 'register.email';

    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request, SendEmailLink $send, IssueOtp $issue): RedirectResponse
    {
        // The short form on an invitation has one password box, which can be shown, not two.
        $isShort = $request->boolean('one_password');
        $request->validate([
            'login' => ['required', 'string', 'max:254'],
            'name' => ['nullable', 'string', 'max:100'],
            'password' => ['required', 'string', 'min:8', 'max:200', ...($isShort ? [] : ['confirmed'])],
        ], [
            'login.*' => __('auth.login_invalid'),
            'password.required' => __('account.password_short'),
            'password.min' => __('account.password_short'),
            'password.max' => __('account.password_long'),
            'password.confirmed' => __('account.password_mismatch'),
        ]);
        $login = (string) $request->input('login');

        if (! str_contains($login, '@')) {
            return $this->sendCode($request, $issue, $login);
        }

        $email = SendEmailLink::normalize($login);
        $request->merge(['login' => $email])->validate(['login' => ['email:rfc']], ['login.email' => __('auth.email_invalid')]);

        $wait = $send->waitSeconds($email, $request->ip());
        if ($wait > 0) {
            throw ValidationException::withMessages(['login' => __('auth.email_wait', ['seconds' => $wait])]);
        }

        $user = User::query()->firstOrNew(['email' => $email]);

        // A confirmed account is never touched from here. An unconfirmed one takes the newest
        // password: only whoever reads the inbox can use it, so nobody can hold an address.
        if ($user->email_verified_at === null) {
            $user->forceFill([
                'name' => $request->filled('name') ? (string) $request->input('name') : $user->name,
                'password' => (string) $request->input('password'),
            ])->save();
        }

        $send->handle($email, $request->ip());
        $request->session()->put(self::SESSION_EMAIL, $email);

        return redirect()->route('register.check');
    }

    /** Nothing is saved to the database before the code is right; the password waits as a hash. */
    private function sendCode(Request $request, IssueOtp $issue, string $typed): RedirectResponse
    {
        $phone = Phone::toE164($typed) ?? throw ValidationException::withMessages(['login' => __('auth.login_invalid')]);

        try {
            $issue->handle($phone, $request->ip());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['login' => $e->errors()['phone'] ?? [__('auth.otp_unavailable')]]);
        }

        $request->session()->put(OtpLoginController::SESSION_PHONE, $phone);
        $request->session()->put(OtpLoginController::SESSION_REGISTRATION, [
            'phone' => $phone,
            'name' => $request->filled('name') ? (string) $request->input('name') : null,
            'password' => Hash::make((string) $request->input('password')),
        ]);

        return redirect()->route('login.code');
    }

    public function check(Request $request, SendEmailLink $send): View|RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_EMAIL);

        if (! is_string($email)) {
            return redirect()->route('register');
        }

        return view('auth.check-email', [
            'email' => $email,
            'resendIn' => $send->waitSeconds($email, $request->ip()),
        ]);
    }

    public function resend(Request $request, SendEmailLink $send): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'max:254']]);
        $email = SendEmailLink::normalize((string) $request->input('email'));

        $request->session()->put(self::SESSION_EMAIL, $email);
        $send->handle($email, $request->ip());

        return redirect()->route('register.check')->with('status', __('auth.email_resent'));
    }
}
