<?php

/*
 * Upazilas created in 2026, not yet in any dataset. AreaSeeder creates each one
 * and moves the listed unions out of its parent upazila (names as spelled in
 * bd_areas.php). 'new_unions' are unions the dataset does not have yet.
 * Sources: news reports of the NICAR notifications (gazette PDFs not seen).
 *
 * Still to add once their unions are confirmed: Mokamtala (Bogura),
 * Matamuhuri (Cox's Bazar), Bhulli (Thakurgaon).
 */

return [
    [
        'district' => 'cumilla', 'parent' => 'muradnagar',
        'slug' => 'bangra', 'name_en' => 'Bangra', 'name_bn' => 'বাঙ্গরা',
        'source' => 'https://www.bssnews.net/bangla/news-flash/322230 (notification 8 July 2026)',
        'unions' => ['শ্রীকাইল', 'আকুবপুর', 'আন্দিকোট', 'পুর্বধৈইর (পুর্ব)', 'পুর্বধৈইর (পশ্চিম)', 'বাঙ্গরা (পূর্ব)', 'বাঙ্গরা (পশ্চিম)', 'চাপিতলা', 'রামচন্দ্রপুর (উত্তর)', 'টনকী'],
        'new_unions' => [],
    ],
    [
        'district' => 'chattogram', 'parent' => 'fatikchhari',
        'slug' => 'fatikchhari-uttar', 'name_en' => 'Fatikchhari Uttar', 'name_bn' => 'ফটিকছড়ি উত্তর',
        'source' => 'https://www.bssnews.net/bangla/news-flash/322230 (notification 8 July 2026)',
        'unions' => ['বাগান বাজার', 'দাঁতমারা', 'নারায়নহাট', 'ভূজপুর', 'হারুয়ালছড়ি', 'সুয়াবিল'],
        'new_unions' => [],
    ],
    [
        'district' => 'mymensingh', 'parent' => 'gafargaon',
        'slug' => 'dakshin-gafargaon', 'name_en' => 'Dakshin Gafargaon', 'name_bn' => 'দক্ষিণ গফরগাঁও',
        'source' => 'https://www.bssnews.net/bangla/news-flash/322230 (notification 8 July 2026)',
        'unions' => ['মশাখালী', 'পাঁচবাগ', 'উস্থি', 'লংগাইর', 'পাইথল', 'দত্তেরবাজার', 'নিগুয়ারী', 'টাংগাব'],
        'new_unions' => [],
    ],
    [
        'district' => 'lakshmipur', 'parent' => 'lakshmipur-sadar',
        'slug' => 'chandraganj', 'name_en' => 'Chandraganj', 'name_bn' => 'চন্দ্রগঞ্জ',
        'source' => 'https://www.bssnews.net/bangla/news/312795 (gazette 4 June 2026)',
        'unions' => ['বশিকপুর', 'দত্তপাড়া', 'উত্তর জয়পুর', 'চন্দ্রগঞ্জ', 'হাজিরপাড়া', 'চরশাহী', 'দিঘলী', 'কুশাখালী'],
        'new_unions' => [['Mandari', 'মান্দারী']],
    ],
    [
        'district' => 'thakurgaon', 'parent' => 'thakurgaon-sadar',
        'slug' => 'ruhia', 'name_en' => 'Ruhia', 'name_bn' => 'রুহিয়া',
        'source' => 'https://www.prothomalo.com/bangladesh/tyb2sbgnhv (NICAR 7 May 2026); union list from bn.wikipedia',
        'unions' => ['রুহিয়া', 'আখানগর', 'রাজাগাঁও', 'রুহিয়া পশ্চিম', 'ঢোলারহাট'],
        'new_unions' => [['Senua', 'সেনুয়া']],
    ],
];
