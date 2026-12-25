<?php

use App\Models\Media;
use App\Models\MemorialTransfer;
use App\Models\OtpCode;
use App\Models\PersonPhoto;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sign-in codes are forgotten a day after they were sent. Uploads the browser never finished
// go after a day, failed ones after a week (their files with them). Email accounts whose
// link was never clicked go after a day. Offers of a page nobody answered go after 30 days.
Schedule::command('model:prune', ['--model' => [OtpCode::class, Media::class, PersonPhoto::class, User::class, MemorialTransfer::class]])->daily();

// Forgot-password links that expired are deleted.
Schedule::command('auth:clear-resets')->daily();

// The phone number on an SMS record is forgotten after 90 days; the cost stays for the ledger.
Schedule::command('otitbd:forget-sms-phones')->daily();

// Numbers typed to ask a relative are forgotten after 30 days, and the questions with them.
Schedule::command('otitbd:forget-relative-requests')->daily();

// Papers sent with a death claim are deleted 30 days after the decision.
Schedule::command('otitbd:prune-claim-files')->daily();
Schedule::command('otitbd:prune-receipts')->daily();

// Repeating bills (server, domain...) are added to the public cost ledger on their due date.
Schedule::command('otitbd:add-recurring-costs')->daily();

// Last month's R2 storage goes into the public cost ledger once (daily, so a missed day catches up).
Schedule::command('otitbd:add-storage-cost')->dailyAt('01:30')->timezone(config('app.display_timezone'));

// Owners hear once when their page's funding runs short, and once when it has run out.
Schedule::command('otitbd:tell-funding')->dailyAt('10:00')->timezone(config('app.display_timezone'));

// Database backups: the admin page's "Backup now", or the schedule set there.
Schedule::command('otitbd:backup-tick')->everyMinute();

// Weather, sunrise and sunset for the home page's scene.
Schedule::command('otitbd:fetch-weather')->everyThirtyMinutes();
