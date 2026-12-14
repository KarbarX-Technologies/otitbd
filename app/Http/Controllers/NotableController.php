<?php

namespace App\Http\Controllers;

use App\Enums\NotableField;
use App\Models\Memorial;
use App\Support\NotableSection;
use Illuminate\View\View;

/** বরেণ্য: notable Bangladeshis who have died, grouped by field. Not found while the switch is off. */
class NotableController extends Controller
{
    public function __invoke(): View
    {
        abort_unless(NotableSection::enabled(), 404);

        $people = Memorial::query()->publiclyListed()->whereNotNull('notable_field')
            ->with(['district', 'portrait'])->orderBy('name_bn')->get()
            ->groupBy(fn (Memorial $memorial): string => (string) $memorial->notable_field?->value);

        $groups = [];
        foreach (NotableField::cases() as $field) {
            if ($people->has($field->value)) {
                $groups[$field->value] = $people[$field->value]->map(fn (Memorial $memorial): array => $memorial->card())->all();
            }
        }

        return view('notable', ['groups' => $groups]);
    }
}
