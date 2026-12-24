<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The few things a family writes about someone in the tree. Only the name and living or not are needed. */
class PersonFacts
{
    /**
     * Read and check them from a form, with years in either digits.
     *
     * @return array{name_bn: string, name_en: string|null, is_living: bool, birth_year: int|null, birth_about: bool, death_year: int|null, death_about: bool}
     */
    public static function from(Request $request): array
    {
        /** @var array{name_bn: string, name_en?: string|null, living: string} $typed */
        $typed = $request->validate([
            'name_bn' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'living' => ['required', 'in:yes,no'],
        ], [
            'name_bn.required' => __('tree.errors.name'),
            '*.max' => __('admin.memorial.too_long'),
            'living.*' => __('tree.errors.living'),
        ]);

        $living = $typed['living'] === 'yes';
        $birth = self::year($request, 'birth_year');
        // A death year typed before "living" was chosen is not kept.
        $death = $living ? null : self::year($request, 'death_year');
        if ($birth !== null && $death !== null && $death < $birth) {
            throw ValidationException::withMessages(['death_year' => __('admin.memorial.death_before_birth')]);
        }

        return [
            'name_bn' => trim($typed['name_bn']),
            'name_en' => filled($typed['name_en'] ?? null) ? trim((string) $typed['name_en']) : null,
            'is_living' => $living,
            'birth_year' => $birth,
            'birth_about' => $birth !== null && $request->boolean('birth_about'),
            'death_year' => $death,
            'death_about' => $death !== null && $request->boolean('death_about'),
        ];
    }

    private static function year(Request $request, string $field): ?int
    {
        $value = $request->input($field);
        $value = is_string($value) ? trim(Numerals::toWestern($value)) : '';
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{4}$/', $value) !== 1 || (int) $value < 1700 || (int) $value > now()->year) {
            throw ValidationException::withMessages([$field => __('tree.errors.year')]);
        }

        return (int) $value;
    }
}
