<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contribution;
use App\Support\ClaimFiles;
use Illuminate\Http\RedirectResponse;

/**
 * An admin opens the receipt sent with a gift: a link to the private file that works for a
 * few minutes, never a lasting address.
 */
class ContributionReceiptController extends Controller
{
    public function __invoke(Contribution $contribution): RedirectResponse
    {
        abort_if($contribution->receipt_uploaded_at === null || $contribution->receipt_path === null, 404);

        $url = ClaimFiles::disk((string) $contribution->receipt_disk)->temporaryUrl($contribution->receipt_path, now()->addMinutes(ClaimFiles::LINK_MINUTES), [
            'ResponseContentType' => $contribution->receipt_mime,
            'ResponseContentDisposition' => 'inline; filename="receipt-'.$contribution->id.'"',
        ]);

        return redirect()->away($url);
    }
}
