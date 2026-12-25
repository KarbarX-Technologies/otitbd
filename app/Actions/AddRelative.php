<?php

namespace App\Actions;

use App\Enums\LinkType;
use App\Enums\Relation;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\User;
use App\Support\FamilyTree;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Put someone next to a person already in the tree: a new name, or the person of another page.
 * All or nothing: when a rule refuses one link, nobody is added. The caller checks who may.
 */
class AddRelative
{
    public function __construct(private LinkPeople $link) {}

    /**
     * @param  Memorial  $home  the page a new name belongs to
     * @param  Person|array<string, mixed>  $who
     * @param  Person|null  $otherParent  of a son or daughter
     * @param  bool  $married  a new father or mother is also the spouse of the parent already there
     * @param  list<Person>|null  $parents  of a brother or sister; the same as the other's when null
     */
    public function handle(FamilyTree $tree, Memorial $home, Person $to, Relation $relation, Person|array $who, User $by, ?Person $otherParent = null, bool $married = false, ?array $parents = null): Person
    {
        return DB::transaction(function () use ($tree, $home, $to, $relation, $who, $by, $otherParent, $married, $parents): Person {
            Memorial::query()->lockForUpdate()->findOrFail($home->id);
            $this->checkParents($to, $relation);
            if ($relation->isPartner() && $to->gender !== null && $relation->gender($to->gender) === $to->gender) {
                $this->refuse('other_word');
            }
            // Links are made within one family: a parent known only from a joined tree is not theirs to link to.
            $known = $tree->parentsOf($to)->reject($tree->isFromJoinedFamily(...));
            if ($relation->isSibling() && $known->isEmpty()) {
                $this->refuse('parent_first');
            }

            $person = $this->person($home, $who, $relation, $to, $by);

            match (true) {
                $relation->isParent() => $this->link->handle(LinkType::ParentOf, $person, $to, $by),
                $relation->isChild() => $this->link->handle(LinkType::ParentOf, $to, $person, $by),
                $relation->isPartner() => $this->link->handle(LinkType::SpouseOf, $to, $person, $by),
                default => collect($parents ?? $known)->each(fn (Person $parent) => $this->link->handle(LinkType::ParentOf, $parent, $person, $by)),
            };
            if ($relation->isChild() && $otherParent !== null) {
                $this->link->handle(LinkType::ParentOf, $otherParent, $person, $by);
            }
            if ($relation->isParent() && $married) {
                $known->each(fn (Person $parent) => $this->link->handle(LinkType::SpouseOf, $parent, $person, $by));
            }

            $person->tellSpouses();

            return $person;
        });
    }

    /** Read again under the lock: a second tap must not add a second father. */
    private function checkParents(Person $to, Relation $relation): void
    {
        if (! $relation->isParent()) {
            return;
        }
        $parents = Person::query()->whereIn('id', FamilyLink::query()->where('type', LinkType::ParentOf)
            ->where('to_person_id', $to->id)->select('from_person_id'))->get();
        if ($parents->contains(fn (Person $parent): bool => $parent->gender === $relation->gender(null))) {
            $this->refuse($relation === Relation::Father ? 'has_father' : 'has_mother');
        }
    }

    /** @param Person|array<string, mixed> $who */
    private function person(Memorial $home, Person|array $who, Relation $relation, Person $to, User $by): Person
    {
        $gender = $relation->gender($to->gender);
        if ($who instanceof Person) {
            if ($who->gender !== null && $gender !== null && $who->gender !== $gender) {
                $this->refuse('other_word');
            }
            if ($who->gender === null && $gender !== null) {
                $who->update(['gender' => $gender]);
            }

            return $who;
        }

        if ($home->people()->count() >= Person::MAX_PER_PAGE) {
            $this->refuse('full');
        }

        return $home->people()->create([...$who, 'gender' => $gender, 'added_by' => $by->id]);
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['relation' => __('tree.errors.'.$why)]);
    }
}
