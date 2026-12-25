<?php

namespace App\Actions;

use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use App\Models\PersonMergeRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Join two people as parent and child, or as spouses. The only place a link is made, so the
 * rules of a family cannot be broken by any screen. The caller checks who may ask for it.
 *
 * Both must belong to one page, or to pages with one owner: only then is the link approved
 * by being made. Asking another page's owner is not built yet.
 */
class LinkPeople
{
    public function handle(LinkType $type, Person $from, Person $to, User $by): FamilyLink
    {
        return DB::transaction(function () use ($type, $from, $to, $by): FamilyLink {
            // The pages first, always in the same order: two taps at once cannot both pass a rule.
            $pageIds = array_unique([...$from->pageIds(), ...$to->pageIds()]);
            $owners = Memorial::query()->whereKey($pageIds)->orderBy('id')->lockForUpdate()->pluck('owner_id', 'id');

            if ($from->is($to)) {
                $this->refuse('self');
            }
            $this->checkPages($from, $to, $owners->all());

            if ($type === LinkType::ParentOf) {
                $this->checkParent($from, $to);
            } else {
                if ($this->linked(LinkType::ParentOf, $from, $to) || $this->linked(LinkType::ParentOf, $to, $from)) {
                    $this->refuse('mismatch');
                }
                [$from, $to] = $from->id < $to->id ? [$from, $to] : [$to, $from];
            }

            return FamilyLink::query()->firstOrCreate(
                ['type' => $type, 'from_person_id' => $from->id, 'to_person_id' => $to->id],
                ['requested_by' => $by->id, 'approved_at' => now()],
            );
        });
    }

    /** @param array<int, int|null> $owners */
    private function checkPages(Person $from, Person $to, array $owners): void
    {
        if (array_intersect($from->pageIds(), $to->pageIds()) !== []) {
            return;
        }

        $owner = $owners[$from->home_memorial_id] ?? null;
        if ($owner === null || $owner !== ($owners[$to->home_memorial_id] ?? null)) {
            $this->refuse('other_page');
        }
    }

    private function checkParent(Person $parent, Person $child): void
    {
        if ($this->linked(LinkType::SpouseOf, $parent, $child) || $this->linked(LinkType::SpouseOf, $child, $parent)
            || $this->isAncestor($child, $parent)) {
            $this->refuse('mismatch');
        }

        $parents = FamilyLink::query()->where('type', LinkType::ParentOf)->where('to_person_id', $child->id)->pluck('from_person_id');
        if ($parents->count() >= 2 && ! $parents->contains($parent->id)) {
            $this->refuse('two_parents');
        }

        [$parentYear, $parentAbout] = $parent->bornIn();
        [$childYear, $childAbout] = $child->bornIn();
        if ($parentYear !== null && $childYear !== null && ! $parentAbout && ! $childAbout && $parentYear > $childYear) {
            $this->refuse('parent_younger');
        }
    }

    private function linked(LinkType $type, Person $from, Person $to): bool
    {
        return FamilyLink::query()->where('type', $type)->where('from_person_id', $from->id)->where('to_person_id', $to->id)->exists();
    }

    /** Climb from someone, one generation at a time, looking for the other; also through trees joined to this one. */
    private function isAncestor(Person $ancestor, Person $of): bool
    {
        $ancestors = PersonMergeRequest::withSame([$ancestor->id]);
        $seen = [];
        $ids = PersonMergeRequest::withSame([$of->id]);
        while ($ids !== []) {
            $seen = [...$seen, ...$ids];
            $ids = FamilyLink::query()->where('type', LinkType::ParentOf)->whereIn('to_person_id', $ids)
                ->whereNotIn('from_person_id', $seen)->distinct()->pluck('from_person_id')->all();
            $ids = array_values(array_diff(PersonMergeRequest::withSame($ids), $seen));
            if (array_intersect($ancestors, $ids) !== []) {
                return true;
            }
        }

        return false;
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['relation' => __('tree.errors.'.$why)]);
    }
}
