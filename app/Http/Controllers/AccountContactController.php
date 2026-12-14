<?php

namespace App\Http\Controllers;

use App\Actions\IssueOtp;
use App\Actions\SendEmailLink;
use App\Actions\VerifyOtp;
use App\Models\User;
use App\Notifications\ConfirmNewEmail;
use App\Support\Numerals;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Add or change the email and the phone on one's own account. Each is saved only once proven:
 * the email by a link sent to it, the phone by an SMS code. One address or number belongs to
 * one account; merging two accounts is not offered.
 */
class AccountContactController extends Controller
{
    public const SESSION_PHONE = 'account.phone';

    public function requestEmail(Request $request, SendEmailLink $send): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->merge(['email' => SendEmailLink::normalize((string) $request->input('email'))]);
        $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:254']], ['email.*' => __('auth.email_invalid')]);
        $email = (string) $request->input('email');

        if ($this->emailHeldByAnother($email, $user)) {
            throw ValidationException::withMessages(['email' => __('account.email_taken')]);
        }

        $send->throttle($email, $request->ip());

        // "from" ties the link to the email the account has now: once it changes, old links fail.
        $url = URL::temporarySignedRoute('account.email.confirm', now()->addMinutes(ConfirmNewEmail::TTL_MINUTES), [
            'user' => $user->id,
            'email' => $email,
            'from' => sha1((string) $user->email),
        ]);
        Notification::route('mail', $email)->notify((new ConfirmNewEmail($url))->locale(app()->getLocale()));

        return redirect()->route('account.edit')->with('status', __('account.email_sent', ['email' => $email]));
    }

    /** The link from the email: it may be opened on a device that is not signed in. */
    public function confirmEmail(Request $request, string $user): RedirectResponse
    {
        $email = (string) $request->query('email');
        $account = $request->hasValidSignature() ? User::query()->find($user) : null;

        if ($account === null || ! hash_equals(sha1((string) $account->email), (string) $request->query('from'))) {
            return redirect()->route('account.edit')->withErrors(['email' => __('account.email_link_bad')]);
        }

        if ($this->emailHeldByAnother($email, $account)) {
            return redirect()->route('account.edit')->withErrors(['email' => __('account.email_taken')]);
        }

        DB::transaction(function () use ($account, $email): void {
            // An account whose link was never clicked could never sign in: the inbox owner wins.
            User::query()->where('email', $email)->whereKeyNot($account->id)->whereNull('email_verified_at')->whereNull('phone')->delete();
            $account->forceFill(['email' => $email, 'email_verified_at' => now()])->save();
        });

        return redirect()->route('account.edit')->with('status', __('account.email_saved'));
    }

    public function requestPhone(Request $request, IssueOtp $issue): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $request->validate(['phone' => ['required', 'string', 'max:30']]);
        $phone = Phone::toE164((string) $request->input('phone'));

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => __('auth.phone_invalid')]);
        }

        if (User::query()->where('phone', $phone)->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['phone' => __('account.phone_taken')]);
        }

        $issue->handle($phone, $request->ip());
        $request->session()->put(self::SESSION_PHONE, $phone);

        return redirect()->route('account.edit');
    }

    public function verifyPhone(Request $request, VerifyOtp $verify): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $phone = $request->session()->get(self::SESSION_PHONE);

        if (! is_string($phone)) {
            return redirect()->route('account.edit')->withErrors(['phone' => __('account.phone_first')]);
        }

        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $code = preg_replace('/\s+/u', '', Numerals::toWestern((string) $request->input('code'))) ?? '';

        if (preg_match('/^\d{6}$/', $code) !== 1 || ! $verify->handle($phone, $code)) {
            return redirect()->route('account.edit')->withErrors(['code' => __('auth.otp_wrong')]);
        }

        $request->session()->forget(self::SESSION_PHONE);

        if (User::query()->where('phone', $phone)->whereKeyNot($user->id)->exists()) {
            return redirect()->route('account.edit')->withErrors(['phone' => __('account.phone_taken')]);
        }

        $user->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();

        return redirect()->route('account.edit')->with('status', __('account.phone_saved'));
    }

    private function emailHeldByAnother(string $email, User $user): bool
    {
        return User::query()->where('email', $email)->whereKeyNot($user->id)
            ->where(fn ($query) => $query->whereNotNull('email_verified_at')->orWhereNotNull('phone'))
            ->exists();
    }
}
