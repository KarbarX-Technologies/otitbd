<?php

namespace App\Http\Controllers\Auth;

use App\Actions\SendEmailLink;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Open an account with an email and a password. The account cannot sign in until the link
 * sent to that email is clicked; a phone can be added later but is not needed.
 */
class EmailRegisterController extends Controller
{
    public const SESSION_EMAIL = 'register.email';

    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request, SendEmailLink $send): RedirectResponse
    {
        $request->merge(['email' => SendEmailLink::normalize((string) $request->input('email'))]);
        $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
        ], [
            'email.*' => __('auth.email_invalid'),
            'password.required' => __('account.password_short'),
            'password.min' => __('account.password_short'),
            'password.max' => __('account.password_long'),
            'password.confirmed' => __('account.password_mismatch'),
        ]);
        $email = (string) $request->input('email');

        $wait = $send->waitSeconds($email, $request->ip());
        if ($wait > 0) {
            throw ValidationException::withMessages(['email' => __('auth.email_wait', ['seconds' => $wait])]);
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
