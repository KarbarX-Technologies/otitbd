<?php

namespace App\Http\Controllers\Auth;

use App\Actions\IssueOtp;
use App\Actions\VerifyOtp;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Numerals;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sign in with a code sent to the phone. A number never seen before becomes a new account
 * once its code is confirmed.
 */
class OtpLoginController extends Controller
{
    public const SESSION_PHONE = 'otp_login.phone';

    /** When this session last signed in by SMS code (a Unix time). */
    public const SESSION_LOGGED_IN_AT = 'otp_login.at';

    public function create(): View
    {
        return view('auth.login');
    }

    public function send(Request $request, IssueOtp $issue): RedirectResponse
    {
        $request->validate(['phone' => ['required', 'string', 'max:30']]);
        $phone = Phone::toE164((string) $request->input('phone'));

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('auth.phone_invalid')]);
        }

        $issue->handle($phone, $request->ip());
        $request->session()->put(self::SESSION_PHONE, $phone);

        return redirect()->route('login.code');
    }

    public function codeForm(Request $request, IssueOtp $issue): View|RedirectResponse
    {
        $phone = $request->session()->get(self::SESSION_PHONE);

        if (! is_string($phone)) {
            return redirect()->route('login');
        }

        return view('auth.login', [
            'codePhone' => $phone,
            'resendIn' => $issue->waitSeconds($phone, $request->ip()),
        ]);
    }

    public function verify(Request $request, VerifyOtp $verify): RedirectResponse
    {
        $phone = $request->session()->get(self::SESSION_PHONE);

        if (! is_string($phone)) {
            return redirect()->route('login');
        }

        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $code = preg_replace('/\s+/u', '', Numerals::toWestern((string) $request->input('code'))) ?? '';

        if (preg_match('/^\d{6}$/', $code) !== 1 || ! $verify->handle($phone, $code)) {
            return back()->withErrors(['code' => __('auth.otp_wrong')]);
        }

        $user = User::query()->firstOrCreate(['phone' => $phone]);

        if ($user->phone_verified_at === null) {
            $user->forceFill(['phone_verified_at' => now()])->save();
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $request->session()->forget(self::SESSION_PHONE);
        $request->session()->put(self::SESSION_LOGGED_IN_AT, now()->getTimestamp());

        return redirect()->intended(route('my.memorials'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
