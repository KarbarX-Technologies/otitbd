<?php

namespace App\Http\Controllers;

use App\Models\District;
use Illuminate\View\View;

/**
 * Home page. Uses sample data until memorial models exist (see docs/decisions.md).
 */
class HomeController extends Controller
{
    public function __invoke(): View
    {
        return view('home', [
            'today' => [
                $this->person('rahima-khatun-1948', 'রহিমা খাতুন', 'শিমুলতলী', 'বরিশাল', 1948, 2019, 'death'),
                $this->person('nurul-islam-talukdar-1936', 'নুরুল ইসলাম তালুকদার', 'কদমডাঙ্গা', 'কুমিল্লা', 1936, 2011, 'birth'),
                $this->person('sudhir-chandra-das-1952', 'সুধীর চন্দ্র দাস', 'হিজলডাঙ্গা', 'নেত্রকোনা', 1952, 2020, 'death'),
                $this->person('jahanara-begum-1961', 'জাহানারা বেগম', 'বকুলপুর', 'রংপুর', 1961, 2022, 'birth'),
            ],
            'recent' => [
                $this->person('abdul-motin-sardar-1941', 'আবদুল মতিন সরদার', 'তালপুকুরিয়া', 'যশোর', 1941, 2018),
                $this->person('saleha-banu-1955', 'সালেহা বানু', 'শালুকদিঘি', 'সিলেট', 1955, 2023),
                $this->person('haripada-mondal-1939', 'হরিপদ মণ্ডল', 'কাশফুলি', 'পাবনা', 1939, 2015),
                $this->person('anowara-khatun-1964', 'আনোয়ারা খাতুন', 'দোয়েলডাঙ্গা', 'ময়মনসিংহ', 1964, 2021),
                $this->person('shafiqur-rahman-khan-1958', 'শফিকুর রহমান খান', 'নীলকমলপুর', 'ফরিদপুর', 1958, 2024),
                $this->person('maya-rani-barua-1947', 'মায়া রানী বড়ুয়া', 'চন্দনবাড়ি', 'চট্টগ্রাম', 1947, 2017),
            ],
            'districts' => $this->featuredDistricts(),
        ]);
    }

    /**
     * A few districts to start from, in this order; search filters by their id.
     *
     * @return list<District>
     */
    private function featuredDistricts(): array
    {
        $slugs = ['barishal', 'cumilla', 'rangpur', 'sylhet', 'jashore', 'mymensingh', 'pabna', 'chattogram'];
        $districts = District::query()->whereIn('slug', $slugs)->get()->keyBy('slug');

        return array_values(array_filter(array_map(fn (string $slug): ?District => $districts->get($slug), $slugs)));
    }

    /**
     * @return array{slug: string, name: string, village: string, district: string, born: int, died: int, anniversary: ?string}
     */
    private function person(string $slug, string $name, string $village, string $district, int $born, int $died, ?string $anniversary = null): array
    {
        return compact('slug', 'name', 'village', 'district', 'born', 'died', 'anniversary');
    }
}
