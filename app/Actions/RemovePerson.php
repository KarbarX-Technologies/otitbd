<?php

namespace App\Actions;

use App\Models\FamilyLink;
use App\Models\Person;
use Illuminate\Support\Facades\DB;

/**
 * Take someone out of a tree. A name is deleted with its links; the people around it stay.
 * When others are joined to the tree only through them, a place without a name stays behind.
 * Someone with a page of their own keeps the page, and whatever that page's family added to it.
 */
class RemovePerson
{
    public function handle(Person $person): void
    {
        DB::transaction(function () use ($person): void {
            $person = Person::query()->lockForUpdate()->findOrFail($person->id);
            $theirs = $person->memorial_id === null ? []
                : Person::query()->where('home_memorial_id', $person->memorial_id)->orWhere('memorial_id', $person->memorial_id)->pluck('id')->all();
            $links = FamilyLink::query()->touching([$person->id])->get()
                ->reject(fn (FamilyLink $link): bool => in_array($link->from_person_id === $person->id ? $link->to_person_id : $link->from_person_id, $theirs, true));

            if ($this->keepsPlace($person)) {
                $place = $person->home->people()->create([
                    'name_bn' => __('tree.no_name', [], 'bn'), 'name_en' => __('tree.no_name', [], 'en'),
                    'gender' => $person->gender, 'is_living' => $person->is_living, 'added_by' => $person->added_by,
                ]);
                $links->each(fn (FamilyLink $link) => $link->update([
                    ($link->from_person_id === $person->id ? 'from_person_id' : 'to_person_id') => $place->id,
                ]));
            } else {
                $links->each(fn (FamilyLink $link) => $link->delete());
            }

            if ($person->memorial_id === null) {
                $person->delete();
            } else {
                $person->update(['home_memorial_id' => $person->memorial_id, 'added_by' => null]);
            }
        });
    }

    /** Would anyone added from the same page no longer be joined to the person it is about? */
    public function keepsPlace(Person $person): bool
    {
        $root = Person::query()->where('memorial_id', $person->home_memorial_id)->value('id');
        if ($root === null || $root === $person->id) {
            return false;
        }

        return Person::query()->where('home_memorial_id', $person->home_memorial_id)->whereKeyNot($person->id)
            ->whereKey(array_diff($this->joinedTo($root), $this->joinedTo($root, $person->id)))->exists();
    }

    /** @return list<int> everyone linked to this one, near or far, when $without is not there */
    private function joinedTo(int $id, ?int $without = null): array
    {
        $found = [$id];
        $new = [$id];
        while ($new !== []) {
            $ends = FamilyLink::query()->touching($new)->get(['from_person_id', 'to_person_id'])
                ->flatMap(fn (FamilyLink $link): array => [$link->from_person_id, $link->to_person_id])->unique()->all();
            $new = array_values(array_diff($ends, $found, [$without]));
            $found = [...$found, ...$new];
        }

        return $found;
    }
}
