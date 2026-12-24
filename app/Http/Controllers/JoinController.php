<?php

namespace App\Http\Controllers;

use App\Actions\JoinFamily;
use App\Enums\MemberStatus;
use App\Models\Memorial;
use App\Models\MemorialInvite;
use App\Models\MemorialMember;
use App\Models\User;
use App\Support\FamilyInbox;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Joining a page's family. Plain form posts, so they work without a script on slow phones. */
class JoinController extends Controller
{
    /** Opened from WhatsApp, signed in or not: whose page it is and who invited them, nothing more. */
    public function invited(Request $request, string $token): Response
    {
        $invite = MemorialInvite::usable($token);
        if ($invite === null) {
            return $this->closed();
        }

        if ($request->user() === null) {
            $request->session()->put('url.intended', route('family.join', $token));
        }

        return response()->view('family.join', [
            'memorial' => $invite->memorial,
            'inviter' => $this->nameIn($invite->memorial, $invite->creator),
            'action' => route('family.join.store', $token),
            'key' => null,
        ]);
    }

    public function storeInvited(Request $request, string $token, JoinFamily $join): RedirectResponse|Response
    {
        $invite = MemorialInvite::usable($token);

        return $invite === null ? $this->closed() : $this->join($request, $invite->memorial, $join, $invite);
    }

    /** Someone who may open the page says they are in the family. */
    public function ask(Request $request, Memorial $memorial): Response|RedirectResponse
    {
        $key = $this->authorizeAsking($request, $memorial);

        $waiting = $memorial->members()->pending()->where('user_id', $request->user()?->id)->first();
        if ($waiting !== null) {
            return redirect()->route('family.waiting', $waiting);
        }

        return $memorial->isFamily($request->user())
            ? $this->toPage($request, $memorial)
            : response()->view('family.join', ['memorial' => $memorial, 'inviter' => null, 'action' => route('memorials.join.store', $memorial), 'key' => $key]);
    }

    public function storeAsk(Request $request, Memorial $memorial, JoinFamily $join): RedirectResponse|Response
    {
        $this->authorizeAsking($request, $memorial);

        return $this->join($request, $memorial, $join, null);
    }

    /** While they wait for a yes. */
    public function waiting(Request $request, MemorialMember $member): RedirectResponse|Response
    {
        abort_if($member->user_id !== $request->user()?->id || $member->status === MemberStatus::Declined, 404);

        if ($member->status === MemberStatus::Active) {
            return $this->toPage($request, $member->memorial);
        }

        return response()->view('family.join-waiting', [
            'memorial' => $member->memorial,
            'inviter' => $member->inviter !== null && ! $member->waitsForOwner() ? $this->nameIn($member->memorial, $member->inviter) : null,
        ]);
    }

    /** Only on a page they may already open; any other does not exist. Returns the link's key. */
    private function authorizeAsking(Request $request, Memorial $memorial): ?string
    {
        $key = $request->input('key');
        $key = is_string($key) ? $key : null;
        abort_if(! $memorial->takesMembers() || Gate::denies('view', [$memorial, $key]), 404);

        return $key;
    }

    private function join(Request $request, Memorial $memorial, JoinFamily $join, ?MemorialInvite $invite): RedirectResponse|Response
    {
        $user = $request->user();
        abort_if($user === null, 403);

        // A relation written by hand wins over a chosen one.
        $written = $request->input('relation_other');
        if (is_string($written) && trim($written) !== '') {
            $request->merge(['relation' => $written]);
        }
        /** @var array{name: string, relation: string} $fields */
        $fields = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'relation' => ['required', 'string', 'max:40'],
        ], [
            'name.required' => __('family.join_name_required'),
            'relation.required' => __('family.join_relation_required'),
            '*.max' => __('family.join_long'),
        ]);

        // Someone already waiting who asks again is not news.
        $isNew = $memorial->members()->pending()->where('user_id', $user->id)->doesntExist();
        $result = $join->handle($memorial, $user, trim($fields['name']), trim($fields['relation']), $invite);
        if ($isNew && $result === JoinFamily::WAITING) {
            FamilyInbox::tellOwner($memorial);
        }

        return match ($result) {
            JoinFamily::ALREADY => $this->toPage($request, $memorial),
            JoinFamily::CLOSED => $this->closed(),
            JoinFamily::TOO_MANY => back()->withInput()->withErrors(['name' => __('family.join_too_many')]),
            JoinFamily::TOO_SOON => back()->withInput()->withErrors(['name' => __('family.join_too_soon')]),
            default => redirect()->route('family.waiting', $memorial->members()->where('user_id', $user->id)->firstOrFail()),
        };
    }

    /** To the page, or to its tree for someone who may open only that. */
    private function toPage(Request $request, Memorial $memorial): RedirectResponse
    {
        return redirect()->route($memorial->isFamily($request->user()) ? 'memorials.show' : 'memorials.family', $memorial);
    }

    /** Used, old, altered or never real: all look the same. */
    private function closed(): Response
    {
        return response()->view('family.join-closed', status: 404);
    }

    private function nameIn(Memorial $memorial, User $user): string
    {
        $name = $memorial->members()->active()->where('user_id', $user->id)->value('name') ?: $user->name;

        return filled($name) ? (string) $name : (string) __('family.someone');
    }
}
