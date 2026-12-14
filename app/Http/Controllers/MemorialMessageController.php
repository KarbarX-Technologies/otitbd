<?php

namespace App\Http\Controllers;

use App\Models\Memorial;
use App\Notifications\MessageWaiting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/**
 * A visitor leaves a message of remembrance. It is stored as waiting and shown only after the
 * family approves it. A plain form post, so the page needs no script on slow phones.
 */
class MemorialMessageController extends Controller
{
    /** Messages one address may send in an hour. */
    public const PER_HOUR = 5;

    public function store(Request $request, Memorial $memorial): RedirectResponse
    {
        $key = $request->input('key');
        $key = is_string($key) ? $key : null;

        // Only someone who may open the page may write on it; anyone else is told it does not exist.
        if (Gate::denies('view', [$memorial, $key])) {
            abort(404);
        }

        $back = route('memorials.show', $key !== null ? [$memorial, 'key' => $key] : $memorial).'#messages';

        // A field people never see: a filled one is a bot. It is told all went well, and nothing is kept.
        if (filled($request->input('website'))) {
            return redirect()->to($back)->with('message_sent', true);
        }

        $limit = 'memorial-message:'.$request->ip();
        $validator = Validator::make($request->only('author_name', 'body'), [
            'author_name' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:1000'],
        ], [
            'author_name.required' => __('messages.name_required'),
            'author_name.max' => __('messages.name_long'),
            'body.required' => __('messages.body_required'),
            'body.max' => __('messages.body_long'),
        ]);

        if (RateLimiter::tooManyAttempts($limit, self::PER_HOUR)) {
            $validator->after(fn ($validator) => $validator->errors()->add('body', __('messages.too_many')));
        }

        if ($validator->fails()) {
            return redirect()->to($back)->withErrors($validator)->withInput();
        }

        /** @var array{author_name: string, body: string} $fields */
        $fields = $validator->validated();

        RateLimiter::hit($limit, 3600);

        // The owner hears of the first waiting message only; more wait quietly until they look.
        $wasNoneWaiting = $memorial->messages()->pending()->doesntExist();

        $memorial->messages()->create([
            'user_id' => $request->user()?->id,
            'author_name' => trim($fields['author_name']),
            'body' => trim($fields['body']),
        ]);

        $owner = $memorial->owner;
        if ($wasNoneWaiting && $owner !== null && $owner->email !== null && $owner->email_verified_at !== null) {
            $owner->notify(new MessageWaiting($memorial));
        }

        return redirect()->to($back)->with('message_sent', true);
    }
}
