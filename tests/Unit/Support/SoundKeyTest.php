<?php

use App\Support\Search\SoundKey;

it('gives a Bangla name and its Banglish spellings one sound', function (string $a, string $b) {
    expect(SoundKey::bare($a))->toBe(SoundKey::bare($b));
})->with([
    ['করিম', 'karim'],
    ['করিম', 'korim'],
    ['রহমান', 'rahman'],
    ['রহিমা', 'rohima'],
    ['খাতুন', 'khatun'],
    ['স্বর্ণঘোষ', 'shornoghosh'],
    ['বিশ্বাস', 'biswas'],
    ['শিমুলতলী', 'shimultoli'],
    ['ওয়াহিদ', 'wahid'],
    ['মোহাম্মদ', 'mohammad'],
]);

it('keeps different names apart', function () {
    expect(SoundKey::bare('করিম'))->not->toBe(SoundKey::bare('rahim'));
});

it('reads ম্ব as m and b', function () {
    expect(SoundKey::of('আম্বিয়া'))->toBe('ambia');
});
