<?php

use App\Http\Controllers\AccountContactController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\EmailRegisterController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\OtpLoginController;
use App\Http\Controllers\Auth\PasswordLoginController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\DistrictController;
use App\Http\Controllers\FamilyTreeController;
use App\Http\Controllers\FindRelativeController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\JoinTreesController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MemorialController;
use App\Http\Controllers\MemorialMessageController;
use App\Http\Controllers\MyMemorialsController;
use App\Http\Controllers\NotableController;
use App\Http\Controllers\OccasionController;
use App\Http\Controllers\PageOfferController;
use App\Http\Controllers\PageRequestController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\RelativeRequestController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SitemapController;
use App\Http\Middleware\FamilyTreeOn;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::view('/memorials', 'guide', ['feature' => 'memorials'])->name('guide.memorials');
Route::middleware(FamilyTreeOn::class)->group(function () {
    Route::view('/family-tree', 'guide', ['feature' => 'tree'])->name('guide.tree');
    Route::view('/guest-lists', 'guide', ['feature' => 'guests'])->name('guide.guests');
});
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/sitemap-{part}.xml', SitemapController::class)->whereNumber('part')->name('sitemap.part');

Route::get('/locale/{locale}', LocaleController::class)
    ->whereIn('locale', SetLocale::SUPPORTED)
    ->name('locale.switch');

/*
| Placeholders so every link on the home page leads somewhere.
| Each is replaced when its screen is built.
*/
Route::get('/search', SearchController::class)->name('search');
Route::get('/m/{memorial}', [MemorialController::class, 'show'])->name('memorials.show');
Route::get('/m/{memorial}/card', [MemorialController::class, 'card'])->name('memorials.card');
// A visitor's message; shown only after the family approves it.
Route::post('/m/{memorial}/messages', [MemorialMessageController::class, 'store'])->middleware('throttle:30,1')->name('memorials.messages.store');
// The family tree. While features.family_tree is off, none of these exist.
Route::middleware(FamilyTreeOn::class)->controller(FamilyTreeController::class)->group(function () {
    Route::get('/m/{memorial}/family', 'show')->name('memorials.family');
    Route::get('/m/{memorial}/family/tree', 'whole')->middleware('cache.headers:private;no_store')->name('memorials.family.tree');
    Route::get('/m/{memorial}/family/both', 'both')->middleware('cache.headers:private;no_store')->name('memorials.family.both');
    Route::middleware('auth')->group(function () {
        Route::get('/m/{memorial}/family/children', 'children')->name('memorials.family.children');
        Route::get('/m/{memorial}/family/add', 'add')->name('memorials.family.add');
        Route::post('/m/{memorial}/family/add', 'store')->middleware('throttle:30,1')->name('memorials.family.store');
        Route::post('/m/{memorial}/family/side', 'side')->name('memorials.family.side');
        Route::post('/my/kin-words', 'words')->name('kin-words');
    });
});
Route::get('/my/family', [FamilyTreeController::class, 'mine'])->middleware([FamilyTreeOn::class, 'auth'])->name('my.family');
Route::middleware([FamilyTreeOn::class, 'auth'])->controller(PersonController::class)->prefix('/my/family/{person}')->name('people.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::get('/edit', 'edit')->name('edit');
    Route::put('/', 'update')->name('update');
    Route::delete('/', 'destroy')->name('destroy');
    Route::get('/phone', 'phone')->middleware('cache.headers:private;no_store')->name('phone');
    Route::put('/phone', 'savePhone')->name('phone.save');
    Route::delete('/phone', 'removePhone')->name('phone.remove');
    Route::post('/me', 'claim')->name('claim');
    Route::delete('/me', 'unclaim')->name('unclaim');
    Route::post('/invite', 'invite')->middleware('throttle:10,1')->name('invite');
    Route::post('/page', 'connect')->name('connect');
    Route::delete('/links/{link}', 'unlink')->name('unlink');
});
// Joining two families' trees in a person who is in both.
Route::middleware([FamilyTreeOn::class, 'cache.headers:private;no_store'])->controller(JoinTreesController::class)->group(function () {
    Route::get('/join-trees/{token}', 'open')->middleware('throttle:30,1')->name('trees.join');
    Route::middleware('auth')->group(function () {
        Route::post('/join-trees/{token}', 'choose')->middleware('throttle:30,1')->name('trees.choose');
        Route::post('/my/family/{person}/join', 'ask')->middleware('throttle:10,1')->name('people.join');
        Route::get('/my/joined-trees/{joining}', 'show')->name('joinings.show');
        Route::post('/my/joined-trees/{joining}', 'decide')->name('joinings.decide');
        Route::delete('/my/joined-trees/{joining}', 'part')->name('joinings.part');
    });
});
// Finding a relative by name. The name is posted, so it is in no address and no server log.
// The limits have names of their own: without one, every page of the site counts together.
Route::middleware([FamilyTreeOn::class, 'auth', 'cache.headers:private;no_store'])->controller(FindRelativeController::class)->prefix('/my/find')->name('find.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'search')->middleware('throttle:30,1,find')->name('search');
    Route::put('/', 'allow')->middleware('throttle:30,1')->name('allow');
    Route::get('/{slug}', 'way')->middleware('throttle:60,1,find-way')->name('way');
});
Route::middleware([FamilyTreeOn::class, 'auth', 'cache.headers:private;no_store'])->controller(RelativeRequestController::class)->prefix('/my/find/asks')->name('find.asks.')->group(function () {
    Route::post('/', 'ask')->middleware('throttle:10,1,find-ask')->name('store');
    Route::put('/', 'allow')->middleware('throttle:30,1')->name('allow');
    Route::post('/{id}', 'answer')->whereNumber('id')->middleware('throttle:30,1')->name('answer');
    Route::delete('/{id}', 'stop')->whereNumber('id')->middleware('throttle:30,1')->name('stop');
});
// Private guest lists, picked from the family tree.
Route::middleware([FamilyTreeOn::class, 'auth', 'cache.headers:private;no_store'])->controller(OccasionController::class)->prefix('/my/occasions')->name('occasions.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
    Route::get('/{occasion}', 'show')->name('show');
    Route::get('/{occasion}/print', 'print')->name('print');
    Route::get('/{occasion}/edit', 'edit')->name('edit');
    Route::put('/{occasion}', 'update')->name('update');
    Route::delete('/{occasion}', 'destroy')->name('destroy');
    Route::put('/{occasion}/guests/{person}', 'addGuest')->withoutScopedBindings()->name('guests.add');
    Route::put('/{occasion}/guests/{person}/note', 'updateGuest')->withoutScopedBindings()->name('guests.update');
    Route::delete('/{occasion}/guests/{person}', 'removeGuest')->withoutScopedBindings()->name('guests.remove');
});
// An invitation to join a page's family, opened from WhatsApp.
Route::get('/join/{token}', [JoinController::class, 'invited'])->middleware('throttle:30,1')->name('family.join');
Route::get('/districts', DistrictController::class)->name('districts.index');
Route::get('/borenno', NotableController::class)->name('notable.index');
Route::view('/about', 'about')->name('about');
Route::get('/ledger', LedgerController::class)->name('ledger');
Route::view('/privacy', 'privacy')->name('privacy');
Route::view('/contact', 'coming-soon')->name('contact');
// Report a gift sent by bKash or bank; an admin checks it before it reaches the ledger.
Route::view('/contribute', 'contribute')->name('contribute');

// Sign in with a phone or an email, and a password. No SMS is ever sent from here.
Route::middleware('guest')->controller(PasswordLoginController::class)->group(function () {
    Route::get('/login', 'create')->name('login');
    Route::post('/login', 'store')->middleware('throttle:10,1')->name('login.password.attempt');
});
// The form's old address, still in emails already sent.
Route::redirect('/login/password', '/login');

// The SMS code that ends a phone registration or a forgotten password.
Route::middleware('guest')->controller(OtpLoginController::class)->group(function () {
    Route::get('/login/code', 'codeForm')->name('login.code');
    Route::post('/login/code', 'verify')->middleware('throttle:10,1')->name('login.verify');
    Route::post('/login/code/resend', 'resend')->middleware('throttle:10,1')->name('login.resend');
});

// Open an account with a phone (an SMS code confirms it) or an email (a link does), and a password.
Route::middleware('guest')->controller(EmailRegisterController::class)->group(function () {
    Route::get('/register', 'create')->name('register');
    Route::post('/register', 'store')->middleware('throttle:10,1')->name('register.store');
    Route::get('/register/check-email', 'check')->name('register.check');
    Route::post('/register/resend', 'resend')->middleware('throttle:10,1')->name('register.resend');
});
// Forgot password: an SMS code for a phone, a one-time link for an email.
Route::middleware('guest')->controller(ForgotPasswordController::class)->group(function () {
    Route::get('/forgot-password', 'create')->name('password.request');
    Route::post('/forgot-password', 'send')->middleware('throttle:10,1')->name('password.email');
    Route::get('/reset-password/{token}', 'edit')->name('password.reset');
    Route::post('/reset-password', 'update')->middleware('throttle:10,1')->name('password.update');
});
Route::get('/email/verify/{user}/{hash}', VerifyEmailController::class)->middleware('throttle:10,1')->name('email.verify');
// A family member makes and edits their own pages.
Route::middleware('auth')->group(function () {
    Route::get('/my/memorials', MyMemorialsController::class)->name('my.memorials');
    Route::get('/memorials/create', [MemorialController::class, 'create'])->name('memorials.create');
    Route::get('/my/own-page', [MemorialController::class, 'createOwn'])->name('memorials.create-own');
    Route::view('/my/heir', 'heir-pages')->name('my.heir');
    Route::get('/m/{memorial}/edit', [MemorialController::class, 'edit'])->name('memorials.edit');
    Route::get('/m/{memorial}/hand-over', [MemorialController::class, 'handOver'])->name('memorials.hand-over');
    Route::post('/my/offers/{transfer}/accept', [PageOfferController::class, 'accept'])->name('offers.accept');
    Route::post('/my/offers/{transfer}/decline', [PageOfferController::class, 'decline'])->name('offers.decline');
    Route::post('/join/{token}', [JoinController::class, 'storeInvited'])->middleware('throttle:10,1')->name('family.join.store');
    Route::get('/my/joining/{member}', [JoinController::class, 'waiting'])->name('family.waiting');
    Route::get('/m/{memorial}/join', [JoinController::class, 'ask'])->name('memorials.join');
    Route::post('/m/{memorial}/join', [JoinController::class, 'storeAsk'])->middleware('throttle:10,1')->name('memorials.join.store');
    Route::get('/m/{memorial}/add', [MemorialController::class, 'add'])->name('memorials.add');
    Route::get('/m/{memorial}/approve', [MemorialController::class, 'approve'])->name('memorials.approve');
    Route::get('/m/{memorial}/members', [MemorialController::class, 'members'])->name('memorials.members');
    Route::get('/m/{memorial}/ask', [PageRequestController::class, 'create'])->name('memorials.ask');
    Route::post('/m/{memorial}/ask', [PageRequestController::class, 'store'])->middleware('throttle:10,1')->name('memorials.ask.store');
    Route::post('/my/requests/{transfer}/answer', [PageRequestController::class, 'answer'])->name('requests.answer');
    Route::get('/my/account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('/my/account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:10,1')->name('account.password');
    Route::post('/my/account/email', [AccountContactController::class, 'requestEmail'])->middleware('throttle:10,1')->name('account.email');
    Route::post('/my/account/phone', [AccountContactController::class, 'requestPhone'])->middleware('throttle:10,1')->name('account.phone');
    Route::post('/my/account/phone/code', [AccountContactController::class, 'verifyPhone'])->middleware('throttle:10,1')->name('account.phone.verify');
});
// The link in the email: opened wherever the inbox is, signed in or not.
Route::get('/my/account/email/{user}', [AccountContactController::class, 'confirmEmail'])->middleware('throttle:10,1')->name('account.email.confirm');

Route::post('/logout', [OtpLoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Admin pages: signed in, and made admin from the server (`php artisan otitbd:admin`).
Route::middleware(['auth', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');
    Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
    Route::delete('/users/{user}', [Admin\UserController::class, 'destroy'])->name('users.destroy');
    Route::get('/memorials', [Admin\MemorialController::class, 'index'])->name('memorials.index');
    Route::get('/memorials/create', [Admin\MemorialController::class, 'create'])->name('memorials.create');
    Route::get('/memorials/{memorial}/edit', [Admin\MemorialController::class, 'edit'])->name('memorials.edit');
    Route::delete('/memorials/{memorial}', [Admin\MemorialController::class, 'destroy'])->name('memorials.destroy');
    Route::get('/costs', [Admin\CostController::class, 'index'])->name('costs.index');
    Route::get('/costs/create', [Admin\CostController::class, 'create'])->name('costs.create');
    Route::get('/costs/recurring/create', [Admin\CostController::class, 'createRecurring'])->name('costs.recurring.create');
    Route::get('/costs/recurring/{recurringCost}/edit', [Admin\CostController::class, 'editRecurring'])->name('costs.recurring.edit');
    Route::delete('/costs/recurring/{recurringCost}', [Admin\CostController::class, 'destroyRecurring'])->name('costs.recurring.destroy');
    Route::get('/costs/{cost}/edit', [Admin\CostController::class, 'edit'])->name('costs.edit');
    Route::delete('/costs/{cost}', [Admin\CostController::class, 'destroy'])->name('costs.destroy');
    Route::get('/otp', Admin\OtpLogController::class)->name('otp');
    Route::get('/sms-log', Admin\SmsLogController::class)->name('sms-log');
    Route::view('/messages', 'admin.messages')->name('messages');
    Route::view('/death-reports', 'admin.death-reports')->name('death-reports');
    Route::view('/transfers', 'admin.transfers')->name('transfers');
    Route::view('/contributions', 'admin.contributions')->name('contributions');
    Route::get('/contributions/{contribution}/receipt', Admin\ContributionReceiptController::class)->name('contributions.receipt');
    Route::get('/death-reports/files/{file}', Admin\DeathReportFileController::class)->name('death-reports.file');
    Route::view('/integrations', 'admin.integrations')->name('integrations');
    Route::view('/backups', 'admin.backups')->name('backups');
    Route::view('/settings', 'admin.settings')->name('settings');
});
