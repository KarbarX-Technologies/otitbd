<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The signed-in person's own account: their password, email and phone. */
class AccountController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('account', [
            'user' => $user,
            'hasPassword' => $user->password !== null,
            'pendingPhone' => $request->session()->get(AccountContactController::SESSION_PHONE),
        ]);
    }

    /**
     * Set a first password, or change it after typing the current one. Every other device is
     * signed out, so a lost phone or a shared computer loses access with the old password.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'current_password' => $user->password === null ? ['nullable'] : ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
        ], [
            'current_password.required' => __('account.current_wrong'),
            'current_password.current_password' => __('account.current_wrong'),
            'password.required' => __('account.password_short'),
            'password.min' => __('account.password_short'),
            'password.max' => __('account.password_long'),
            'password.confirmed' => __('account.password_mismatch'),
        ]);

        $user->forceFill([
            'password' => (string) $request->input('password'),
            'remember_token' => Str::random(60),
        ])->save();

        DB::table((string) config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        // Signing in again gives this device a fresh session and "remember me" cookie.
        Auth::login($user, remember: true);

        return redirect()->route('account.edit')->with('status', __('account.password_saved'));
    }
}
