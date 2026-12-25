<?php

namespace App\Http\Controllers;

use App\Actions\AskRelative;
use App\Enums\RelativeRequestStatus;
use App\Models\RelativeRequest;
use App\Models\User;
use App\Support\Phone;
use App\Support\RelativeSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Asking someone by phone number how you are related, and answering. */
class RelativeRequestController extends Controller
{
    /** The same words for every number. */
    public function ask(Request $request, AskRelative $ask): RedirectResponse
    {
        $typed = $request->input('phone');
        $phone = is_string($typed) ? Phone::toE164($typed) : null;
        try {
            $ask->handle($this->user($request), $phone ?? throw ValidationException::withMessages(['phone' => __('find.bad_number')]));
        } catch (ValidationException $refused) {
            // Back to the search page, and without the number in the session.
            return redirect()->route('find.index')->withErrors($refused->errors());
        }

        return redirect()->route('find.index')->with('status', __('find.asked'));
    }

    public function answer(Request $request, int $id): RedirectResponse
    {
        $user = $this->user($request);
        $answer = $request->input('answer');
        abort_unless(in_array($answer, ['yes', 'no', 'never'], true), 422);

        $question = DB::transaction(function () use ($user, $id, $answer): RelativeRequest {
            $question = RelativeRequest::query()->waitingFor($user)->lockForUpdate()->findOrFail($id);
            $question->update($answer === 'yes'
                ? ['status' => RelativeRequestStatus::Agreed, 'answered_at' => now(), 'phone' => null]
                : ['status' => RelativeRequestStatus::Declined, 'answered_at' => now()]);
            if ($answer === 'never') {
                $user->forceFill(['phone_asks_off_at' => now()])->save();
            }

            return $question;
        });

        if ($answer !== 'yes') {
            return redirect()->route('my.memorials')->with('status', __($answer === 'no' ? 'find.said_no' : 'find.said_never'));
        }
        $row = (new RelativeSearch($user))->rowOf($question->asker);

        return $row !== null && $row['hasWay'] ? redirect()->route('find.way', $row['person']->slug) : redirect()->route('find.index');
    }

    /** Either of the two takes it back. For the asker it goes the same way whatever became of the question. */
    public function stop(Request $request, int $id): RedirectResponse
    {
        $user = $this->user($request);
        DB::transaction(function () use ($user, $id): void {
            $question = RelativeRequest::query()->lockForUpdate()->findOrFail($id);
            $isAsker = $question->asker_id === $user->id;
            abort_unless($isAsker || ($question->asked_id === $user->id && $question->status === RelativeRequestStatus::Agreed), 404);
            $question->update(match (true) {
                ! $isAsker => ['status' => RelativeRequestStatus::Declined, 'answered_at' => now()],
                // Their "no" still counts.
                $question->status === RelativeRequestStatus::Declined => ['phone' => null],
                default => ['status' => RelativeRequestStatus::Ended, 'phone' => null],
            });
        });

        return redirect()->route('find.index')->with('status', __('find.stopped'));
    }

    /** May relatives ask me by number? */
    public function allow(Request $request): RedirectResponse
    {
        $this->user($request)->forceFill(['phone_asks_off_at' => $request->boolean('allow') ? null : now()])->save();

        return redirect()->to(route('account.edit').'#findable');
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(404);
    }
}
