<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SmsMessage;
use Illuminate\View\View;

/** Every SMS sent and what it cost. */
class SmsLogController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.sms-log', [
            'messages' => SmsMessage::query()->latest('id')->simplePaginate(50),
        ]);
    }
}
