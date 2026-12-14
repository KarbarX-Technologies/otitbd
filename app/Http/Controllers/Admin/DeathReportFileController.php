<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeathReportFile;
use App\Support\ClaimFiles;
use Illuminate\Http\RedirectResponse;

/**
 * An admin opens a paper sent with a claim: a link to the private file that works for a few
 * minutes, never a lasting address.
 */
class DeathReportFileController extends Controller
{
    public function __invoke(DeathReportFile $file): RedirectResponse
    {
        abort_if($file->uploaded_at === null, 404);

        $url = ClaimFiles::disk($file->disk)->temporaryUrl($file->path, now()->addMinutes(ClaimFiles::LINK_MINUTES), [
            'ResponseContentType' => $file->mime,
            'ResponseContentDisposition' => 'inline; filename="claim-'.$file->id.'"',
        ]);

        return redirect()->away($url);
    }
}
