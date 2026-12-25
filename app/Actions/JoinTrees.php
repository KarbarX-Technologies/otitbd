<?php

namespace App\Actions;

use App\Enums\Gender;
use App\Enums\JoinStatus;
use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\PersonMergeRequest;
use App\Models\User;
use App\Support\FamilyInbox;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Join two families' trees in a person who is in both: one owner sends a link, the other chooses
 * their entry of the same person, and only the first one's yes joins them. No entry is changed,
 * moved or deleted, so either owner can part them at any time. Who sees whom afterwards is
 * decided by App\Support\FamilyTree.
 *
 * Every rule is checked here with both pages locked. The caller checks who may ask, answer and
 * part (App\Policies\PersonPolicy).
 */
class JoinTrees
{
    /** The answer "someone else" to the question which of these is the same person. */
    public const SOMEONE_ELSE = 'no';

    /** Make a link; the returned secret goes in it and is not kept. */
    public function ask(Person $person, User $by): string
    {
        $token = Str::random(40);
        PersonMergeRequest::query()->create([
            'person_id' => $person->id, 'requested_by' => $by->id, 'status' => JoinStatus::Sent,
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(PersonMergeRequest::DAYS),
        ]);

        return $token;
    }

    /**
     * Who of the first family's fathers, mothers and spouses may be someone in the second family's
     * tree. An answer of "the same" brings the questions about that person's own parents. Only
     * people who have passed away: a living one is never named to the other family.
     *
     * @param  array<array-key, mixed>  $answers  a slug of the second family, or SOMEONE_ELSE, by a slug of the first
     * @return list<array{who: Person, of: Person, kind: string, choices: Collection<int, Person>, answer: string|null}>
     */
    public function questions(Person $one, Person $two, array $answers = []): array
    {
        $questions = [];
        $asked = [$one->id];
        $queue = [[$one, $two]];
        while ($queue !== []) {
            [$from, $to] = array_shift($queue);
            foreach ([true, false] as $isParent) {
                $theirs = $isParent ? $this->parentsOf($to) : $this->spousesOf($to);
                foreach ($isParent ? $this->parentsOf($from) : $this->spousesOf($from) as $who) {
                    $choices = $theirs->filter(fn (Person $choice): bool => $who->gender === null || $choice->gender === null || $who->gender === $choice->gender)->values();
                    if (in_array($who->id, $asked, true) || $choices->isEmpty()
                        || $choices->pluck('id')->intersect(PersonMergeRequest::withSame([$who->id]))->isNotEmpty()) {
                        continue;
                    }
                    $asked[] = $who->id;
                    $answer = $answers[$who->slug] ?? null;
                    $same = $choices->firstWhere('slug', $answer);
                    $questions[] = [
                        'who' => $who, 'of' => $from,
                        'kind' => ($isParent ? 'parent' : 'spouse').($who->gender === null ? '' : '_'.$who->gender->value),
                        'choices' => $choices,
                        'answer' => $same !== null || $answer === self::SOMEONE_ELSE ? $answer : null,
                    ];
                    if ($same !== null) {
                        $queue[] = [$who, $same];
                    }
                }
            }
        }

        return $questions;
    }

    /**
     * The other family's answer. The link stops working; the one who sent it decides.
     *
     * @param  array<array-key, mixed>  $answers  as for questions()
     */
    public function choose(PersonMergeRequest $request, Person $person, User $by, array $answers = []): void
    {
        DB::transaction(function () use ($request, $person, $by, $answers): void {
            [$request, $one, $two] = $this->locked($request, $person->id, JoinStatus::Sent);
            if ($request->token_hash === null || $request->expires_at === null || $request->expires_at->isPast()) {
                $this->refuse('closed');
            }
            // Only they themselves say yes to being shown to another family.
            if ($two->isAlive() && ($two->user_id !== $by->id || ($one->user_id !== null && $one->user_id !== $by->id))) {
                $this->refuse('not_you');
            }

            $pairs = [[$one, $two]];
            foreach ($this->questions($one, $two, $answers) as $question) {
                if ($question['answer'] === null) {
                    $this->refuse('answer_all');
                }
                $same = $question['choices']->firstWhere('slug', $question['answer']);
                if ($same !== null) {
                    $pairs[] = [$question['who'], $same];
                }
            }
            $this->check($pairs);

            $request->update(['duplicate_id' => $two->id, 'status' => JoinStatus::Chosen, 'token_hash' => null]);
            foreach (array_slice($pairs, 1) as [$who, $same]) {
                $request->parts()->create([
                    'person_id' => $who->id, 'duplicate_id' => $same->id, 'requested_by' => $request->requested_by, 'status' => JoinStatus::Chosen,
                ]);
            }
        });

        $home = $request->person->home;
        DB::afterCommit(fn () => FamilyInbox::tellOwner($home));
    }

    /** The yes or no of the one who sent the link. */
    public function decide(PersonMergeRequest $request, User $by, bool $yes): void
    {
        DB::transaction(function () use ($request, $by, $yes): void {
            [$request, $one, $two] = $this->locked($request, $request->duplicate_id, JoinStatus::Chosen);
            $parts = $request->parts()->with(['person', 'duplicate'])->get();
            if ($yes) {
                // Things may have changed while it waited.
                $this->check([[$one, $two], ...$parts->map(fn (PersonMergeRequest $part): array => [$part->person, $part->duplicate ?? $this->refuse('closed')])->all()]);
            }
            $this->settle($request, $yes ? JoinStatus::Joined : JoinStatus::Declined, $by);
        });
    }

    /** Either owner takes the trees apart, or takes back a link or an answer. Both trees are as they were. */
    public function part(PersonMergeRequest $request, User $by): void
    {
        DB::transaction(function () use ($request, $by): void {
            $request = PersonMergeRequest::query()->lockForUpdate()->findOrFail($request->part_of_id ?? $request->id);
            if (in_array($request->status, [JoinStatus::Declined, JoinStatus::Parted], true)) {
                return;
            }
            $this->settle($request, $request->status === JoinStatus::Joined ? JoinStatus::Parted : JoinStatus::Declined, $by);
        });
    }

    private function settle(PersonMergeRequest $request, JoinStatus $status, User $by): void
    {
        PersonMergeRequest::query()->whereKey($request->id)->orWhere('part_of_id', $request->id)
            ->update(['status' => $status, 'token_hash' => null, 'decided_by' => $by->id, 'decided_at' => now()]);
    }

    /**
     * Both pages first, always in the same order, then everything read again.
     *
     * @return array{PersonMergeRequest, Person, Person}
     */
    private function locked(PersonMergeRequest $request, ?int $otherId, JoinStatus $expected): array
    {
        $homes = Person::query()->whereKey([$request->person_id, $otherId])->pluck('home_memorial_id')->all();
        Memorial::query()->whereKey($homes)->orderBy('id')->lockForUpdate()->get(['id']);

        $request = PersonMergeRequest::query()->lockForUpdate()->find($request->id);
        $one = Person::query()->with(['home', 'memorial'])->find($request?->person_id);
        $two = Person::query()->with(['home', 'memorial'])->find($otherId);
        if ($request === null || $one === null || $two === null || $request->status !== $expected) {
            $this->refuse('closed');
        }

        return [$request, $one, $two];
    }

    /**
     * May all these pairs be one person each? The first pair is what was asked, the others came with it.
     *
     * @param  non-empty-list<array{Person, Person}>  $pairs
     */
    private function check(array $pairs): void
    {
        $groups = [];
        foreach ($pairs as $i => [$one, $two]) {
            $one->loadMissing('home');
            $two->loadMissing('home');
            if ($one->home->owner_id === null || $one->home->owner_id === $two->home->owner_id || $two->home->owner_id === null
                || $one->home->notable_field !== null || $two->home->notable_field !== null) {
                $this->refuse('one_owner');
            }
            if ($one->isAlive() !== $two->isAlive() || ($i > 0 && $one->isAlive())) {
                $this->refuse('one_living');
            }
            $theirs = PersonMergeRequest::withSame([$one->id]);
            if (in_array($two->id, $theirs, true)) {
                $this->refuse('already');
            }
            $ids = [...$theirs, ...PersonMergeRequest::withSame([$two->id])];
            foreach ($groups as $other) {
                if (array_intersect($ids, $other) !== []) {
                    $this->refuse('twice');
                }
            }
            $entries = Person::query()->whereKey($ids)->get();
            if ($entries->pluck('home_memorial_id')->unique()->count() !== $entries->count()) {
                $this->refuse('twice');
            }
            if ($entries->pluck('gender')->filter()->unique()->count() > 1) {
                $this->refuse('gender');
            }
            $groups[] = $ids;
        }

        foreach ($pairs as $i => [$one, $two]) {
            $this->checkParents($one, $two, $groups);
            $this->checkLines($groups[$i], $groups);
        }
    }

    /**
     * Not two fathers, two mothers or a third parent. A living parent is left out: the other family
     * will never see them, and must not learn of them from a refusal.
     *
     * @param  list<list<int>>  $groups
     */
    private function checkParents(Person $one, Person $two, array $groups): void
    {
        $parents = $this->parentsOf($one)->concat($this->parentsOf($two))
            ->unique(fn (Person $parent): int => min($this->asOne([$parent->id], $groups)));
        $of = fn (Gender $gender): int => $parents->where('gender', $gender)->count();
        if ($of(Gender::Male) > 1) {
            $this->refuse('two_fathers');
        }
        if ($of(Gender::Female) > 1) {
            $this->refuse('two_mothers');
        }
        if ($parents->count() > 2) {
            $this->refuse('two_parents');
        }
    }

    /**
     * Nobody is their own ancestor, or both parent and spouse of someone.
     *
     * @param  list<int>  $person  every entry of one person
     * @param  list<list<int>>  $groups
     */
    private function checkLines(array $person, array $groups): void
    {
        $spouses = $this->asOne($this->ends(LinkType::SpouseOf, $person, 'both'), $groups);
        $parents = $this->asOne($this->ends(LinkType::ParentOf, $person, 'up'), $groups);
        $children = $this->asOne($this->ends(LinkType::ParentOf, $person, 'down'), $groups);
        if (array_intersect($spouses, [...$parents, ...$children, ...$person]) !== []) {
            $this->refuse('mismatch');
        }

        $seen = [];
        while ($parents !== []) {
            if (array_intersect($parents, $person) !== []) {
                $this->refuse('mismatch');
            }
            $seen = [...$seen, ...$parents];
            $parents = array_values(array_diff($this->asOne($this->ends(LinkType::ParentOf, $parents, 'up'), $groups), $seen));
        }
    }

    /**
     * Every entry of these people, as it would be once the pairs are joined.
     *
     * @param  list<int>  $ids
     * @param  list<list<int>>  $groups
     * @return list<int>
     */
    private function asOne(array $ids, array $groups): array
    {
        $all = PersonMergeRequest::withSame($ids);
        foreach ($groups as $group) {
            if (array_intersect($group, $all) !== []) {
                $all = [...$all, ...$group];
            }
        }

        return array_values(array_unique($all));
    }

    /**
     * @param  list<int>  $ids
     * @param  'up'|'down'|'both'  $way
     * @return list<int>
     */
    private function ends(LinkType $type, array $ids, string $way): array
    {
        $links = fn () => FamilyLink::query()->whereNotNull('approved_at')->where('type', $type);

        return array_values(array_unique([
            ...($way === 'down' ? [] : $links()->whereIn('to_person_id', $ids)->pluck('from_person_id')->all()),
            ...($way === 'up' ? [] : $links()->whereIn('from_person_id', $ids)->pluck('to_person_id')->all()),
        ]));
    }

    /** @return Collection<int, Person> who have passed away */
    private function parentsOf(Person $person): Collection
    {
        return $this->passed($this->ends(LinkType::ParentOf, [$person->id], 'up'));
    }

    /** @return Collection<int, Person> who have passed away */
    private function spousesOf(Person $person): Collection
    {
        return $this->passed($this->ends(LinkType::SpouseOf, [$person->id], 'both'));
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Person>
     */
    private function passed(array $ids): Collection
    {
        return Person::query()->with('memorial')->whereKey($ids)->orderBy('id')->get()->toBase()->reject(fn (Person $person): bool => $person->isAlive())->values();
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['join' => __('join.errors.'.$why)]);
    }
}
