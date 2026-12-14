<?php

/**
 * বরেণ্য: notable Bangladeshis who have died (decided 2026-12-14). Loaded by NotablePeopleSeeder.
 *
 * Who: born in present-day Bangladesh, or did their life's main work here. No politicians.
 * Dates: 'day' only where no source gives another day; otherwise 'year', or 'about' where even
 * the year differs between sources. Researched 2026-12-14 from Banglapedia and Wikipedia.
 * district: where they were born; for those born outside Bangladesh, where they worked or rest.
 *
 * photo: a freely licensed Wikimedia Commons file (public domain or CC), its credit and its page;
 * null where none exists. Fetched by `php artisan otitbd:notable-photos`.
 *
 * @return list<array{slug: string, name_bn: string, name_en: string, field: string, born: array{0: string, 1: string}, died: array{0: string, 1: string}, district: string, village: ?string, story: string, photo: array{file: string, credit: string, url: string}|null, sources: list<array{title: string, url: string}>}>
 */
$bp = fn (string $page): array => ['title' => 'বাংলাপিডিয়া', 'url' => 'https://en.banglapedia.org/index.php/'.$page];
$wp = fn (string $page): array => ['title' => 'Wikipedia', 'url' => 'https://en.wikipedia.org/wiki/'.$page];

return [
    [
        'slug' => 'begum-rokeya', 'name_bn' => 'বেগম রোকেয়া সাখাওয়াত হোসেন', 'name_en' => 'Begum Rokeya Sakhawat Hossain', 'field' => 'reformer',
        'born' => ['1880', 'year'], 'died' => ['1932-12-09', 'day'], 'district' => 'rangpur', 'village' => 'পায়রাবন্দ',
        'story' => 'সাহিত্যিক, শিক্ষাব্রতী ও সমাজসংস্কারক। বাঙালি মুসলমান নারীর শিক্ষা ও জাগরণে পথিকৃৎ। কলকাতায় সাখাওয়াত মেমোরিয়াল গার্লস স্কুল প্রতিষ্ঠা করেন। তাঁর জন্মের সঠিক তারিখ নিয়ে সূত্রগুলো একমত নয়।',
        'photo' => ['file' => 'Begum_Rokeya.jpg', 'credit' => 'অজ্ঞাত · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:Begum_Rokeya.jpg'],
        'sources' => [$bp('Hossain,_Roquiah_Sakhawat'), $wp('Begum_Rokeya')],
    ],
    [
        'slug' => 'kazi-nazrul-islam', 'name_bn' => 'কাজী নজরুল ইসলাম', 'name_en' => 'Kazi Nazrul Islam', 'field' => 'poet',
        'born' => ['1899', 'year'], 'died' => ['1976-08-29', 'day'], 'district' => 'dhaka', 'village' => null,
        'story' => 'বাংলাদেশের জাতীয় কবি, "বিদ্রোহী কবি" নামে পরিচিত। কবিতা, গান, গল্প ও প্রবন্ধে সব ধরনের অত্যাচারের বিরুদ্ধে কথা বলেছেন। ঢাকায় প্রয়াত, ঢাকা বিশ্ববিদ্যালয় প্রাঙ্গণে সমাহিত।',
        'photo' => ['file' => 'Nazrul.jpg', 'credit' => 'অজ্ঞাত · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:Nazrul.jpg'],
        'sources' => [$bp('Islam,_Kazi_Nazrul'), $wp('Kazi_Nazrul_Islam')],
    ],
    [
        'slug' => 'jagadish-chandra-bose', 'name_bn' => 'জগদীশচন্দ্র বসু', 'name_en' => 'Jagadish Chandra Bose', 'field' => 'scientist',
        'born' => ['1858-11-30', 'day'], 'died' => ['1937-11-23', 'day'], 'district' => 'mymensingh', 'village' => null,
        'story' => 'পদার্থবিজ্ঞানী ও উদ্ভিদবিজ্ঞানী। বেতার তরঙ্গ ও উদ্ভিদের শারীরবৃত্ত নিয়ে পথিকৃৎ গবেষণা করেছেন।',
        'photo' => ['file' => 'J.C.Bose.JPG', 'credit' => 'The Birth Centenary Committee, printed by P.C. Ray · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:J.C.Bose.JPG'],
        'sources' => [$bp('Bose,_Sir_Jagadish_Chandra'), $wp('Jagadish_Chandra_Bose')],
    ],
    [
        'slug' => 'jibanananda-das', 'name_bn' => 'জীবনানন্দ দাশ', 'name_en' => 'Jibanananda Das', 'field' => 'poet',
        'born' => ['1899-02-17', 'day'], 'died' => ['1954-10-22', 'day'], 'district' => 'barishal', 'village' => null,
        'story' => 'কবি ও শিক্ষক, বরিশাল শহরে জন্ম। আধুনিক বাংলা কবিতার অন্যতম প্রধান কবি; "বনলতা সেন" ও "রূপসী বাংলা" তাঁর পরিচিত কাজ।',
        'photo' => ['file' => 'Jibanananda_Das_(1899–1954).jpg', 'credit' => 'অজ্ঞাত · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:Jibanananda_Das_(1899%E2%80%931954).jpg'],
        'sources' => [$bp('Das,_Jibanananda'), $wp('Jibanananda_Das')],
    ],
    [
        'slug' => 'jasimuddin', 'name_bn' => 'জসীমউদ্‌দীন', 'name_en' => 'Jasimuddin', 'field' => 'poet',
        'born' => ['1903-01-01', 'day'], 'died' => ['1976-03-13', 'day'], 'district' => 'faridpur', 'village' => 'তাম্বুলখানা',
        'story' => '"পল্লীকবি" নামে পরিচিত; গ্রামবাংলার জীবন তাঁর কবিতার প্রাণ। "নকশী কাঁথার মাঠ" তাঁর বিখ্যাত কাব্য।',
        'photo' => ['file' => 'Jasimuddin_Lomax_1951_(2).jpg', 'credit' => 'Jennifer A. Cutting, American Folklife Center, Library of Congress. · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:Jasimuddin_Lomax_1951_(2).jpg'],
        'sources' => [$bp('Jasimuddin'), $wp('Jasimuddin')],
    ],
    [
        'slug' => 'zainul-abedin', 'name_bn' => 'জয়নুল আবেদিন', 'name_en' => 'Zainul Abedin', 'field' => 'artist',
        'born' => ['1914-12-29', 'day'], 'died' => ['1976-05-28', 'day'], 'district' => 'mymensingh', 'village' => null,
        'story' => '"শিল্পাচার্য" নামে পরিচিত চিত্রশিল্পী। ১৯৪৩ সালের দুর্ভিক্ষের চিত্রমালার জন্য বিখ্যাত; বাংলাদেশে আধুনিক শিল্পশিক্ষার পথিকৃৎ। ঢাকায় প্রয়াত।',
        'photo' => ['file' => 'Zainul-Abedin-Life-in-Pakistan-1950s-photograph-Digital-image-courtesy-of-Mainul_(cropped).png', 'credit' => 'Mainul Abedin · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:Zainul-Abedin-Life-in-Pakistan-1950s-photograph-Digital-image-courtesy-of-Mainul_(cropped).png'],
        'sources' => [$bp('Abedin,_Zainul'), $wp('Zainul_Abedin')],
    ],
    [
        'slug' => 'lalon-shah', 'name_bn' => 'লালন সাঁই', 'name_en' => 'Lalon Shah', 'field' => 'musician',
        'born' => ['1774', 'about'], 'died' => ['1890-10-17', 'day'], 'district' => 'kushtia', 'village' => 'ছেঁউড়িয়া',
        'story' => 'বাউল সাধক, গীতিকার ও গায়ক। মানবতার গান বেঁধেছেন, জাতপাতের ভেদ মানেননি। কুষ্টিয়ার ছেঁউড়িয়ায় প্রয়াত ও সমাহিত। জন্মের সাল ও স্থান নিয়ে সূত্রগুলো একমত নয়।',
        'photo' => ['file' => 'Fakir_Lalon_Shah.jpg', 'credit' => 'Jyotirindranath Tagore · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:Fakir_Lalon_Shah.jpg'],
        'sources' => [$bp('Lalon_Shah'), $wp('Lalon')],
    ],
    [
        'slug' => 'sufia-kamal', 'name_bn' => 'সুফিয়া কামাল', 'name_en' => 'Sufia Kamal', 'field' => 'poet',
        'born' => ['1911-06-20', 'day'], 'died' => ['1999-11-20', 'day'], 'district' => 'barishal', 'village' => 'শায়েস্তাবাদ',
        'story' => 'কবি, সাহিত্যিক ও নারী অধিকারকর্মী। নারীর শিক্ষা ও অধিকারের আন্দোলনে আজীবন সক্রিয় ছিলেন।',
        'photo' => null,
        'sources' => [$bp('Kamal,_Begum_Sufia'), $wp('Sufia_Kamal')],
    ],
    [
        'slug' => 'muhammad-shahidullah', 'name_bn' => 'মুহম্মদ শহীদুল্লাহ', 'name_en' => 'Muhammad Shahidullah', 'field' => 'researcher',
        'born' => ['1885-07-10', 'day'], 'died' => ['1969', 'year'], 'district' => 'dhaka', 'village' => null,
        'story' => 'ভাষাবিজ্ঞানী, শিক্ষাবিদ ও লেখক। বাংলা ভাষার উৎস ও ইতিহাস নিয়ে গবেষণা করেছেন; ঢাকা বিশ্ববিদ্যালয়ে দীর্ঘকাল শিক্ষকতা করেন। ঢাকায় প্রয়াত।',
        'photo' => ['file' => 'Mohammod_Sohidullah.jpg', 'credit' => 'Prof. Rafiqul Islam · CC BY 2.5', 'url' => 'https://commons.wikimedia.org/wiki/File:Mohammod_Sohidullah.jpg'],
        'sources' => [$bp('Shahidullah,_Muhammad'), $wp('Muhammad_Shahidullah')],
    ],
    [
        'slug' => 'fazlur-rahman-khan', 'name_bn' => 'ফজলুর রহমান খান', 'name_en' => 'Fazlur Rahman Khan', 'field' => 'engineer',
        'born' => ['1929-04-03', 'day'], 'died' => ['1982', 'year'], 'district' => 'dhaka', 'village' => null,
        'story' => 'স্থাপত্য প্রকৌশলী। উঁচু ভবনের "টিউব" কাঠামোর উদ্ভাবক; আকাশচুম্বী ভবন নির্মাণে বিপ্লব এনেছেন। পৈতৃক বাড়ি মাদারীপুরের শিবচরে।',
        'photo' => null,
        'sources' => [$bp('Khan,_Fazlur_Rahman1'), $wp('Fazlur_Rahman_Khan')],
    ],
    [
        'slug' => 'shah-abdul-karim', 'name_bn' => 'শাহ আবদুল করিম', 'name_en' => 'Shah Abdul Karim', 'field' => 'musician',
        'born' => ['1916-02-15', 'day'], 'died' => ['2009-09-12', 'day'], 'district' => 'sunamganj', 'village' => null,
        'story' => '"বাউল সম্রাট" নামে পরিচিত গীতিকার ও শিল্পী। দেড় হাজারের বেশি গান লিখেছেন। ২০০১ সালে একুশে পদক পান।',
        'photo' => ['file' => 'Shah_Abdul_Karim.jpg', 'credit' => 'Ujjal Das · CC BY-SA 4.0', 'url' => 'https://commons.wikimedia.org/wiki/File:Shah_Abdul_Karim.jpg'],
        'sources' => [$bp('Karim,_Shah_Abdul'), $wp('Shah_Abdul_Karim')],
    ],
    [
        'slug' => 'humayun-ahmed', 'name_bn' => 'হুমায়ূন আহমেদ', 'name_en' => 'Humayun Ahmed', 'field' => 'writer',
        'born' => ['1948-11-13', 'day'], 'died' => ['2012-07-19', 'day'], 'district' => 'netrakona', 'village' => null,
        'story' => 'কথাসাহিত্যিক, নাট্যকার ও চলচ্চিত্রনির্মাতা। তাঁর উপন্যাস ও টেলিভিশন নাটক বহু মানুষের প্রিয়। নিউ ইয়র্কে প্রয়াত।',
        'photo' => ['file' => 'Humayun_Ahmed_13Nov2010.jpg', 'credit' => 'Faizul Latif Chowdhury at Bangla Wikipedia · CC BY 3.0', 'url' => 'https://commons.wikimedia.org/wiki/File:Humayun_Ahmed_13Nov2010.jpg'],
        'sources' => [$bp('Ahmed,_Humayun'), $wp('Humayun_Ahmed')],
    ],
    [
        'slug' => 'munier-chowdhury', 'name_bn' => 'মুনীর চৌধুরী', 'name_en' => 'Munier Chowdhury', 'field' => 'writer',
        'born' => ['1925-11-27', 'day'], 'died' => ['1971-12-14', 'day'], 'district' => 'manikganj', 'village' => null,
        'story' => 'শিক্ষাবিদ, নাট্যকার ও সাহিত্য সমালোচক। মুক্তিযুদ্ধের শেষ দিনগুলোতে ঢাকার বাসা থেকে তুলে নিয়ে তাঁকে হত্যা করা হয়; শহীদ বুদ্ধিজীবী।',
        'photo' => null,
        'sources' => [$bp('Chowdhury,_Munier'), $wp('Munier_Choudhury')],
    ],
    [
        'slug' => 'michael-madhusudan-dutt', 'name_bn' => 'মাইকেল মধুসূদন দত্ত', 'name_en' => 'Michael Madhusudan Dutt', 'field' => 'poet',
        'born' => ['1824-01-25', 'day'], 'died' => ['1873-06-29', 'day'], 'district' => 'jashore', 'village' => 'সাগরদাঁড়ি',
        'story' => 'মহাকবি ও নাট্যকার। বাংলা কবিতায় অমিত্রাক্ষর ছন্দ ও সনেটের প্রবর্তক; "মেঘনাদবধ কাব্য" তাঁর শ্রেষ্ঠ কীর্তি।',
        'photo' => ['file' => 'Michael_Madhusudan_Dutta.jpg', 'credit' => 'Sastri, Sibnath, 1847-1919 · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:Michael_Madhusudan_Dutta.jpg'],
        'sources' => [$bp('Dutt,_Michael_Madhusudan'), $wp('Michael_Madhusudan_Dutt')],
    ],
    [
        'slug' => 'satyendra-nath-bose', 'name_bn' => 'সত্যেন্দ্রনাথ বসু', 'name_en' => 'Satyendra Nath Bose', 'field' => 'scientist',
        'born' => ['1894-01-01', 'day'], 'died' => ['1974-02-04', 'day'], 'district' => 'dhaka', 'village' => null,
        'story' => 'পদার্থবিজ্ঞানী, কোয়ান্টাম পরিসংখ্যান তত্ত্বের জন্য বিখ্যাত। ঢাকা বিশ্ববিদ্যালয়ে পদার্থবিজ্ঞান পড়াতেন; সেখানেই তাঁর বিখ্যাত গবেষণা। "বোসন" কণার নাম তাঁর নামে।',
        'photo' => ['file' => 'SatyenBose1925.jpg', 'credit' => 'অজ্ঞাত · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:SatyenBose1925.jpg'],
        'sources' => [$bp('Bose,_Satyendra_Nath'), $wp('Satyendra_Nath_Bose')],
    ],
    [
        'slug' => 'prafulla-chandra-ray', 'name_bn' => 'প্রফুল্লচন্দ্র রায়', 'name_en' => 'Prafulla Chandra Ray', 'field' => 'scientist',
        'born' => ['1861-08-02', 'day'], 'died' => ['1944-06-16', 'day'], 'district' => 'khulna', 'village' => 'রাড়ুলি',
        'story' => 'রসায়নবিদ, শিক্ষাবিদ ও উদ্যোক্তা। মারকিউরাস নাইট্রাইট নিয়ে গবেষণার জন্য খ্যাত; বেঙ্গল কেমিক্যালস প্রতিষ্ঠা করেন।',
        'photo' => ['file' => 'আত্মচরিত_(প্রফুল্লচন্দ্র_রায়)_005.tif', 'credit' => 'Prafulla Chandra Ray · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:%E0%A6%86%E0%A6%A4%E0%A7%8D%E0%A6%AE%E0%A6%9A%E0%A6%B0%E0%A6%BF%E0%A6%A4_(%E0%A6%AA%E0%A7%8D%E0%A6%B0%E0%A6%AB%E0%A7%81%E0%A6%B2%E0%A7%8D%E0%A6%B2%E0%A6%9A%E0%A6%A8%E0%A7%8D%E0%A6%A6%E0%A7%8D%E0%A6%B0_%E0%A6%B0%E0%A6%BE%E0%A6%AF%E0%A6%BC)_005.tif'],
        'sources' => [$bp('Ray,_Prafulla_Chandra'), $wp('Prafulla_Chandra_Ray')],
    ],
    [
        'slug' => 'sm-sultan', 'name_bn' => 'এস এম সুলতান', 'name_en' => 'SM Sultan', 'field' => 'artist',
        'born' => ['1923-08-10', 'day'], 'died' => ['1994-10-10', 'day'], 'district' => 'narail', 'village' => 'মাছিমদিয়া',
        'story' => 'চিত্রশিল্পী। পেশিবহুল কৃষকের ছবিতে গ্রামবাংলার শক্তি ও শ্রম এঁকেছেন। ১৯৮২ সালে একুশে পদক পান।',
        'photo' => null,
        'sources' => [$bp('Sultan,_SM'), $wp('SM_Sultan')],
    ],
    [
        'slug' => 'mir-mosharraf-hossain', 'name_bn' => 'মীর মশাররফ হোসেন', 'name_en' => 'Mir Mosharraf Hossain', 'field' => 'writer',
        'born' => ['1847-11-13', 'day'], 'died' => ['1912', 'about'], 'district' => 'kushtia', 'village' => 'লাহিনীপাড়া',
        'story' => 'ঔপন্যাসিক, নাট্যকার ও প্রবন্ধকার। "বিষাদ-সিন্ধু" তাঁর বিখ্যাত উপন্যাস। মৃত্যুর সাল নিয়ে সূত্রগুলো একমত নয় (১৯১১ বা ১৯১২)।',
        'photo' => ['file' => 'Mir_mosharraf_hossain.jpg', 'credit' => 'অজ্ঞাত · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:Mir_mosharraf_hossain.jpg'],
        'sources' => [$bp('Hossain,_Mir_Mosharraf'), $wp('Mir_Mosharraf_Hossain')],
    ],
    [
        'slug' => 'abdul-karim-sahitya-bisharad', 'name_bn' => 'আবদুল করিম সাহিত্যবিশারদ', 'name_en' => 'Abdul Karim Sahitya Bisharad', 'field' => 'researcher',
        'born' => ['1871', 'year'], 'died' => ['1953', 'year'], 'district' => 'chattogram', 'village' => 'সুচক্রদণ্ডী',
        'story' => 'সাহিত্যিক ও প্রাচীন বাংলা পুঁথির সংগ্রাহক। শতাধিক অজানা কবির কাজ খুঁজে বের করেছেন। ১৯৯৫ সালে মরণোত্তর স্বাধীনতা পুরস্কার পান।',
        'photo' => ['file' => 'Abdul_Karim_Sahitya_Bisharad_real.jpg', 'credit' => 'অজ্ঞাত · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:Abdul_Karim_Sahitya_Bisharad_real.jpg'],
        'sources' => [$bp('Karim,_Sahityavisharad_Abdul'), $wp('Abdul_Karim_Sahitya_Bisharad')],
    ],
    [
        'slug' => 'hason-raja', 'name_bn' => 'হাসন রাজা', 'name_en' => 'Hason Raja', 'field' => 'musician',
        'born' => ['1854-12-21', 'day'], 'died' => ['1922', 'year'], 'district' => 'sunamganj', 'village' => 'লক্ষ্মণশ্রী',
        'story' => 'মরমি কবি ও গীতিকার। জমিদার হয়েও সাধারণ জীবন বেছে নিয়েছিলেন; তাঁর গান আজও গাওয়া হয়।',
        'photo' => ['file' => 'হাসন_রাজা_(ঊর্ধাংশ).jpg', 'credit' => 'অজ্ঞাত · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:%E0%A6%B9%E0%A6%BE%E0%A6%B8%E0%A6%A8_%E0%A6%B0%E0%A6%BE%E0%A6%9C%E0%A6%BE_(%E0%A6%8A%E0%A6%B0%E0%A7%8D%E0%A6%A7%E0%A6%BE%E0%A6%82%E0%A6%B6).jpg'],
        'sources' => [$bp('Hasan_Raja'), $wp('Hason_Raja')],
    ],
    [
        'slug' => 'alauddin-khan', 'name_bn' => 'ওস্তাদ আলাউদ্দিন খাঁ', 'name_en' => 'Ustad Alauddin Khan', 'field' => 'musician',
        'born' => ['1862', 'about'], 'died' => ['1972', 'year'], 'district' => 'brahmanbaria', 'village' => 'শিবপুর',
        'story' => 'উচ্চাঙ্গসংগীতশিল্পী, সরোদবাদক ও গুরু। মাইহার ঘরানার প্রতিষ্ঠাতা; বহু খ্যাতিমান শিল্পী তাঁর শিষ্য। জন্মের সাল নিয়ে সূত্রগুলো একমত নয়।',
        'photo' => ['file' => 'Ustad_Alauddin_Khan_1.jpg', 'credit' => 'Prof. Rafiqul Islam · CC BY 2.5', 'url' => 'https://commons.wikimedia.org/wiki/File:Ustad_Alauddin_Khan_1.jpg'],
        'sources' => [$bp('Khan,_Ustad_Alauddin'), $wp('Allauddin_Khan')],
    ],
    [
        'slug' => 'abbasuddin-ahmed', 'name_bn' => 'আব্বাসউদ্দীন আহমদ', 'name_en' => 'Abbasuddin Ahmed', 'field' => 'musician',
        'born' => ['1901-10-27', 'day'], 'died' => ['1959-12-30', 'day'], 'district' => 'dhaka', 'village' => null,
        'story' => 'লোকসংগীতশিল্পী। ভাওয়াইয়া, ভাটিয়ালি ও পল্লিগীতিকে সবার কাছে পৌঁছে দিয়েছেন। ঢাকায় প্রয়াত।',
        'photo' => ['file' => 'Abbasuddin_Ahmed2.jpg', 'credit' => 'অজ্ঞাত · Public domain', 'url' => 'https://commons.wikimedia.org/wiki/File:Abbasuddin_Ahmed2.jpg'],
        'sources' => [$bp('Ahmed,_Abbasuddin'), $wp('Abbasuddin_Ahmed')],
    ],
    [
        'slug' => 'muhammad-ibrahim', 'name_bn' => 'মোহাম্মদ ইব্রাহিম', 'name_en' => 'Muhammad Ibrahim', 'field' => 'doctor',
        'born' => ['1911', 'year'], 'died' => ['1989-09-06', 'day'], 'district' => 'dhaka', 'village' => null,
        'story' => 'চিকিৎসক, শিক্ষক ও সংগঠক; জাতীয় অধ্যাপক। ডায়াবেটিক সমিতি ও ঢাকার শাহবাগে বারডেম প্রতিষ্ঠা করেন। ঢাকায় প্রয়াত।',
        'photo' => null,
        'sources' => [$bp('Ibrahim,_Mohammad'), $wp('Muhammad_Ibrahim')],
    ],
    [
        'slug' => 'alim-chowdhury', 'name_bn' => 'আবদুল আলীম চৌধুরী', 'name_en' => 'AFM Abdul Alim Chowdhury', 'field' => 'doctor',
        'born' => ['1928', 'year'], 'died' => ['1971', 'year'], 'district' => 'kishoreganj', 'village' => 'খয়েরপুর',
        'story' => 'চক্ষুবিশেষজ্ঞ চিকিৎসক। মুক্তিযুদ্ধে আহত মুক্তিযোদ্ধাদের গোপনে চিকিৎসা করেছেন। ১৯৭১ সালের ডিসেম্বরে তুলে নিয়ে তাঁকে হত্যা করা হয়; শহীদ বুদ্ধিজীবী।',
        'photo' => null,
        'sources' => [$bp('Chowdhury,_AFM_Abdul_Alim'), $wp('AFM_Alim_Chowdhury')],
    ],
    [
        'slug' => 'fazle-rabbee', 'name_bn' => 'মোহাম্মদ ফজলে রাব্বী', 'name_en' => 'Mohammad Fazle Rabbee', 'field' => 'doctor',
        'born' => ['1932', 'year'], 'died' => ['1971', 'year'], 'district' => 'pabna', 'village' => null,
        'story' => 'হৃদরোগ ও মেডিসিনের অধ্যাপক, ঢাকা মেডিকেল কলেজ। ১৯৭১ সালের ১৫ ডিসেম্বর সিদ্ধেশ্বরীর বাসা থেকে তুলে নিয়ে তাঁকে হত্যা করা হয়; শহীদ বুদ্ধিজীবী।',
        'photo' => ['file' => 'ProfFazleRabbee.jpg', 'credit' => 'Pabnadrcircle · CC BY-SA 3.0', 'url' => 'https://commons.wikimedia.org/wiki/File:ProfFazleRabbee.jpg'],
        'sources' => [$bp('Rabbee,_Mohammad_Fazle'), $wp('Mohammed_Fazle_Rabbee')],
    ],
    [
        'slug' => 'govinda-chandra-dev', 'name_bn' => 'গোবিন্দচন্দ্র দেব', 'name_en' => 'Govinda Chandra Dev', 'field' => 'educator',
        'born' => ['1907-02-01', 'day'], 'died' => ['1971', 'year'], 'district' => 'sylhet', 'village' => 'লাউতা',
        'story' => 'দার্শনিক ও শিক্ষাবিদ, ঢাকা বিশ্ববিদ্যালয়ের দর্শনের অধ্যাপক। মানবতাবাদী দর্শনের জন্য পরিচিত। মুক্তিযুদ্ধের শুরুতে তাঁকে হত্যা করা হয়।',
        'photo' => null,
        'sources' => [$bp('Dev,_Govinda_Chandra'), $wp('Govinda_Chandra_Dev')],
    ],
    [
        'slug' => 'shamsur-rahman', 'name_bn' => 'শামসুর রাহমান', 'name_en' => 'Shamsur Rahman', 'field' => 'poet',
        'born' => ['1929-10-23', 'day'], 'died' => ['2006-08-17', 'day'], 'district' => 'dhaka', 'village' => null,
        'story' => 'কবি ও সাংবাদিক, পুরান ঢাকায় জন্ম। আধুনিক বাংলা কবিতার প্রধান কবিদের একজন; "স্বাধীনতা তুমি" তাঁর পরিচিত কবিতা।',
        'photo' => ['file' => 'Shamsur_Rahman_Pohela_Falgun_1412_(cropped).jpg', 'credit' => 'Rakib Ahmed · CC BY 2.5', 'url' => 'https://commons.wikimedia.org/wiki/File:Shamsur_Rahman_Pohela_Falgun_1412_(cropped).jpg'],
        'sources' => [$bp('Rahman,_Shamsur'), $wp('Shamsur_Rahman_(poet)')],
    ],
];
