<?php

namespace Database\Seeders;

use App\Actions\LinkPeople;
use App\Enums\DatePrecision;
use App\Enums\Gender;
use App\Enums\LinkType;
use App\Models\Memorial;
use App\Models\MemorialMember;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Two invented families to try the family tree with, on a developer's own machine only.
 * Run: php artisan db:seed --class=SampleFamilySeeder. A second run changes nothing.
 *
 * Sign in with an email below and PASSWORD. OWNER looks after the first page and has joined
 * the second; MEMBER is the other way round.
 */
class SampleFamilySeeder extends Seeder
{
    public const OWNER = 'owner@otitbd.test';

    public const MEMBER = 'member@otitbd.test';

    public const PASSWORD = 'sample-family-2026';

    public function run(LinkPeople $link): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('The sample family is for a local machine only.');
        }
        if (User::query()->whereIn('email', [self::OWNER, self::MEMBER])->exists()) {
            return;
        }

        DB::transaction(function () use ($link): void {
            $owner = $this->user('তানভীর আহমেদ', self::OWNER);
            $member = $this->user('নাসরিন আক্তার', self::MEMBER);

            $this->fathersSide($link, $owner, $member);
            $this->mothersSide($link, $member, $owner);
        });
    }

    /** Four generations around আবদুল করিম. */
    private function fathersSide(LinkPeople $link, User $owner, User $member): void
    {
        $page = $this->page($owner, 'আবদুল করিম', 'Abdul Karim', 1932, 2011);
        $this->join($page, $member, 'নাতনি');

        $karim = $this->root($page, Gender::Male);
        $jabbar = $this->person($page, $owner, 'জব্বার আলী', Gender::Male, 1901, 1970);
        $sokhina = $this->person($page, $owner, 'সখিনা বিবি', Gender::Female, 1910, 1984);
        $rahim = $this->person($page, $owner, 'আবদুর রহিম', Gender::Male, 1936, 2015);
        $ayesha = $this->person($page, $owner, 'আয়েশা বেগম', Gender::Female, 1940, 2018);
        $kamal = $this->person($page, $owner, 'কামাল আহমেদ', Gender::Male, 1961);
        $shirin = $this->person($page, $owner, 'শিরিন সুলতানা', Gender::Female, 1966);
        $jamal = $this->person($page, $member, 'জামাল আহমেদ', Gender::Male, 1964, 2020);
        $salma = $this->person($page, $member, 'সালমা খাতুন', Gender::Female, 1969);
        $tanvir = $this->person($page, $owner, 'তানভীর আহমেদ', Gender::Male, 1990, user: $owner);
        $tania = $this->person($page, $owner, 'তানিয়া আহমেদ', Gender::Female, 1994);
        $nasrin = $this->person($page, $member, 'নাসরিন আক্তার', Gender::Female, 1992, user: $member);

        $this->family($link, $owner, $jabbar, $sokhina, $karim, $rahim);
        $this->family($link, $owner, $karim, $ayesha, $kamal, $jamal);
        $this->family($link, $owner, $kamal, $shirin, $tanvir, $tania);
        $this->family($link, $member, $jamal, $salma, $nasrin);
    }

    /** A smaller tree, so that "পরিবারের গাছ" has two pages to choose from. */
    private function mothersSide(LinkPeople $link, User $owner, User $member): void
    {
        $page = $this->page($owner, 'মোসলেম উদ্দিন', 'Moslem Uddin', 1938, 2009);
        $this->join($page, $member, 'আত্মীয়');

        $moslem = $this->root($page, Gender::Male);
        $jahanara = $this->person($page, $owner, 'জাহানারা বেগম', Gender::Female, 1945, 2016);
        $salma = $this->person($page, $owner, 'সালমা খাতুন', Gender::Female, 1969);
        $selim = $this->person($page, $owner, 'সেলিম উদ্দিন', Gender::Male, 1972);

        $this->family($link, $owner, $moslem, $jahanara, $salma, $selim);
    }

    private function user(string $name, string $email): User
    {
        return User::factory()->create([
            'name' => $name, 'email' => $email, 'email_verified_at' => now(),
            'phone' => null, 'phone_verified_at' => null, 'password' => self::PASSWORD,
        ]);
    }

    private function page(User $owner, string $nameBn, string $nameEn, int $born, int $died): Memorial
    {
        return Memorial::factory()->familyOnly()->create([
            'owner_id' => $owner->id, 'name_bn' => $nameBn, 'name_en' => $nameEn,
            'birth_date' => "$born-01-01", 'birth_precision' => DatePrecision::Year,
            'death_date' => "$died-01-01", 'death_precision' => DatePrecision::Year,
        ]);
    }

    private function join(Memorial $page, User $user, string $relation): void
    {
        MemorialMember::factory()->for($page)->for($user)->create(['name' => $user->name, 'relation' => $relation]);
    }

    private function root(Memorial $page, Gender $gender): Person
    {
        $person = Person::ofPage($page);
        $person->update(['gender' => $gender]);

        return $person;
    }

    /** Living when no year of death is given. */
    private function person(Memorial $page, User $by, string $name, Gender $gender, int $born, ?int $died = null, ?User $user = null): Person
    {
        return $page->people()->create([
            'name_bn' => $name, 'gender' => $gender, 'birth_year' => $born, 'death_year' => $died,
            'is_living' => $died === null, 'added_by' => $by->id, 'user_id' => $user?->id,
        ]);
    }

    private function family(LinkPeople $link, User $by, Person $father, Person $mother, Person ...$children): void
    {
        $link->handle(LinkType::SpouseOf, $father, $mother, $by);
        foreach ($children as $child) {
            $link->handle(LinkType::ParentOf, $father, $child, $by);
            $link->handle(LinkType::ParentOf, $mother, $child, $by);
        }
    }
}
