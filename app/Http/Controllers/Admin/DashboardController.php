<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Livewire\Admin\ContributionQueue;
use App\Livewire\Admin\MessageQueue;
use App\Models\Memorial;
use App\Models\SmsMessage;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $now = now(config('app.display_timezone'));

        return view('admin.dashboard', [
            'users' => User::query()->count(),
            'memorials' => Memorial::query()->count(),
            'smsToday' => SmsMessage::query()->where('created_at', '>=', $now->copy()->startOfDay()->utc())->count(),
            'waitingMessages' => MessageQueue::query()->pending()->count(),
            'waitingGifts' => ContributionQueue::waitingCount(),
            'smsCostMonthPaisa' => (int) SmsMessage::query()->where('created_at', '>=', $now->copy()->startOfMonth()->utc())->sum('cost_paisa'),
        ]);
    }
}
