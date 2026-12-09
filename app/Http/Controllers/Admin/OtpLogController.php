<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OtpCode;
use Illuminate\View\View;

/**
 * Every sign-in code sent, newest first. The code itself shows only on a developer's own
 * machine; on the live site it is never stored in a readable form.
 */
class OtpLogController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.otp', [
            'codes' => OtpCode::query()->latest('id')->simplePaginate(50),
            'showCodes' => app()->isLocal(),
        ]);
    }
}
