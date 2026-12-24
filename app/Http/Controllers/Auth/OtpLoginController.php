<?php

namespace App\Http\Controllers\Auth;

use App\Actions\IssueOtp;
use App\Actions\SignOutOtherDevices;
use App\Actions\VerifyOtp;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Numerals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * The SMS code step, reached from registering with a phone or from "forgot password", never
 * from the login page. A number never seen before becomes a new account once its code is right.
 */
class OtpLoginController extends Controller
{
    public const SESSION_PHONE = 'otp_login.phone';

    /** A registration waiting for its code: phone, name and the password already hashed. */
    public const SESSION_REGISTRATION = 'otp_login.registration';

    /** When this session last signed in by SMS code (a Unix time). */
    public const SESSION_LOGGED_IN_AT = 'otp_login.at';

    /** Only to the number already waiting, so this address cannot be used to text strangers. */
    public function resend(Request $request, IssueOtp $issue): RedirectResponse
    {
        $phone = $request->session()->get(self::SESSION_PHONE);

        if (! is_string($phone)) {
            return redirect()->route('login');
        }

        $issue->handle($phone, $request->ip());

        return redirect()->route('login.code');
    }

    public function codeForm(Request $request, IssueOtp $issue): View|RedirectResponse
    {
        $phone = $request->session()->get(self::SESSION_PHONE);

        if (! is_string($phone)) {
            return redirect()->route('login');
        }

        return view('auth.login-code', [
            'codePhone' => $phone,
            'registering' => $request->session()->has(self::SESSION_REGISTRATION),
            'resendIn' => $issue->waitSeconds($phone, $request->ip()),
        ]);
    }

    public function verify(Request $request, VerifyOtp $verify, SignOutOtherDevices $signOut): RedirectResponse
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

        // The code proved the phone, as "forgot password" does, so an account that already
        // exists takes the password just typed and its other devices are signed out.
        $registration = $request->session()->pull(self::SESSION_REGISTRATION);
        if (is_array($registration) && ($registration['phone'] ?? null) === $phone) {
            $user->forceFill([
                'name' => $user->name ?? $registration['name'],
                'password' => $registration['password'],
            ])->save();
            $signOut->handle($user, null);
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
