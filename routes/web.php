<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MemorialController;
use App\Http\Controllers\SearchController;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/locale/{locale}', LocaleController::class)
    ->whereIn('locale', SetLocale::SUPPORTED)
    ->name('locale.switch');

/*
| Placeholders so every link on the home page leads somewhere.
| Each is replaced when its screen is built.
*/
Route::get('/search', SearchController::class)->name('search');
Route::get('/m/{memorial}', [MemorialController::class, 'show'])->name('memorials.show');
Route::view('/memorials/create', 'coming-soon')->name('memorials.create');
Route::view('/districts', 'coming-soon')->name('districts.index');
Route::view('/login', 'coming-soon')->name('login');
Route::view('/about', 'coming-soon')->name('about');
Route::view('/ledger', 'coming-soon')->name('ledger');
Route::view('/privacy', 'coming-soon')->name('privacy');
Route::view('/contact', 'coming-soon')->name('contact');
Route::view('/contribute', 'coming-soon')->name('contribute');
