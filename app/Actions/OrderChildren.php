<?php

namespace App\Actions;

use App\Enums\LinkType;
use App\Models\FamilyLink;
use App\Models\Memorial;
use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Write down who is older among the children of one parent, as the family says. The other
 * parent of the same children gets the same order, unless they have children besides these.
 * The caller checks who may.
 */
class OrderChildren
{
    /** @param list<int> $eldestFirst ids of the children; none when the order is not known */
    public function handle(Person $parent, array $eldestFirst): void
    {
        DB::transaction(function () use ($parent, $eldestFirst): void {
            Memorial::query()->whereKey($parent->pageIds())->orderBy('id')->lockForUpdate()->get(['id']);

            $children = $this->childrenOf($parent->id);
            $ordered = array_values(array_intersect(array_unique($eldestFirst), $children));
            $this->checkYears($ordered);

            $others = FamilyLink::query()->where('type', LinkType::ParentOf)->whereIn('to_person_id', $children)
                ->where('from_person_id', '!=', $parent->id)->distinct()->pluck('from_person_id')
                ->filter(fn (int $id): bool => array_diff($this->childrenOf($id), $children) === []);

            $links = FamilyLink::query()->where('type', LinkType::ParentOf)->whereIn('from_person_id', [$parent->id, ...$others]);
            (clone $links)->update(['position' => null]);
            foreach ($ordered as $i => $id) {
                (clone $links)->where('to_person_id', $id)->update(['position' => $i + 1]);
            }
        });
    }

    /** @return list<int> */
    private function childrenOf(int $parentId): array
    {
        return array_values(FamilyLink::query()->where('type', LinkType::ParentOf)->where('from_person_id', $parentId)->pluck('to_person_id')->all());
    }

    /**
     * Nobody stands after someone born later. An "about" year says nothing.
     *
     * @param  list<int>  $ordered
     */
    private function checkYears(array $ordered): void
    {
        $people = Person::query()->with('memorial')->whereKey($ordered)->get()->keyBy('id');
        $latest = null;
        foreach ($ordered as $id) {
            [$year, $about] = $people->get($id)?->bornIn() ?? [null, false];
            if ($year === null || $about) {
                continue;
            }
            if ($latest !== null && $year < $latest) {
                throw ValidationException::withMessages(['order' => __('tree.errors.order_years')]);
            }
            $latest = $year;
        }
    }
}
