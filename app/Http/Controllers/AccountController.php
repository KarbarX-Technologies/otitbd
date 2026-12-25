<?php

namespace App\Http\Controllers;

use App\Actions\SignOutOtherDevices;
use App\Http\Controllers\Auth\OtpLoginController;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** The signed-in person's own account: their password, email and phone. */
class AccountController extends Controller
{
    /**
     * Minutes after an SMS-code login in which a new password needs no current one: the code
     * already proved the phone, which is all a "forgot password" would ask for.
     */
    public const CODE_LOGIN_GRACE_MINUTES = 10;

    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('account', [
            'user' => $user,
            'hasPassword' => $user->password !== null,
            'needsCurrentPassword' => $this->needsCurrentPassword($request, $user),
            'whyNotFindable' => config('features.family_tree') ? $user->whyNotFindable() : null,
            'pendingPhone' => $request->session()->get(AccountContactController::SESSION_PHONE),
        ]);
    }

    /**
     * Set a first password, or change it after typing the current one (not needed just after an
     * SMS-code login, which is how a phone account resets a forgotten one). Every other device is
     * signed out, so a lost phone or a shared computer loses access with the old password.
     */
    public function updatePassword(Request $request, SignOutOtherDevices $signOut): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'current_password' => ! $this->needsCurrentPassword($request, $user) ? ['nullable'] : ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
        ], [
            'current_password.required' => __('account.current_wrong'),
            'current_password.current_password' => __('account.current_wrong'),
            'password.required' => __('account.password_short'),
            'password.min' => __('account.password_short'),
            'password.max' => __('account.password_long'),
            'password.confirmed' => __('account.password_mismatch'),
        ]);

        $user->forceFill(['password' => (string) $request->input('password')])->save();
        $signOut->handle($user, $request->session()->getId());
        $request->session()->forget(OtpLoginController::SESSION_LOGGED_IN_AT);

        // Signing in again gives this device a fresh session and "remember me" cookie.
        Auth::login($user, remember: true);

        return redirect()->route('account.edit')->with('status', __('account.password_saved'));
    }

    private function needsCurrentPassword(Request $request, User $user): bool
    {
        if ($user->password === null) {
            return false;
        }

        $codeLoginAt = $request->session()->get(OtpLoginController::SESSION_LOGGED_IN_AT);

        return ! is_int($codeLoginAt) || $codeLoginAt < now()->subMinutes(self::CODE_LOGIN_GRACE_MINUTES)->getTimestamp();
    }
}
