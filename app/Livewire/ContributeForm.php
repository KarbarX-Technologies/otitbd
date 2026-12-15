<?php

namespace App\Livewire;

use App\Enums\ContributionMethod;
use App\Enums\ContributionStatus;
use App\Models\Contribution;
use App\Models\Memorial;
use App\Support\ClaimFiles;
use App\Support\Money;
use App\Support\Numerals;
use App\Support\PaymentDetails;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Anyone, signed in or not, reports a gift sent by bKash or bank transfer: amount, the
 * transaction id, and for bKash the number it came from; a receipt may follow, sent straight
 * to private storage. An admin checks it against the statement before it reaches the ledger.
 * A page named in the link is used only if this visitor may open it; otherwise the gift goes
 * to the general fund and the page's name is never shown.
 */
class ContributeForm extends Component
{
    /** Gifts one address may report in an hour. */
    public const MAX_PER_HOUR = 5;

    /** Largest single gift, in taka. */
    private const MAX_TAKA = 10_000_000;

    /** How long after sending a gift its receipt may still be added. */
    private const RECEIPT_WINDOW_MINUTES = 60;

    public string $method = 'bkash';

    public string $senderPhone = '';

    public string $amount = '';

    public string $transactionId = '';

    public string $donorName = '';

    public bool $showName = false;

    /** The page the gift is for, checked on the way in; null is the general fund. */
    #[Locked]
    public ?int $memorialId = null;

    /** The gift just sent, whose receipt the browser is adding. */
    #[Locked]
    public ?int $contributionId = null;

    /** The page's slug and, for a link-only page, its key, as the page's Contribute link gives them. */
    public function mount(mixed $page = null, mixed $pageKey = null): void
    {
        if (! is_string($page) || $page === '') {
            return;
        }

        $memorial = Memorial::query()->where('slug', $page)->first();
        if ($memorial !== null && Gate::allows('view', [$memorial, is_string($pageKey) ? $pageKey : null])) {
            $this->memorialId = $memorial->id;
        }
    }

    /**
     * Check and save the gift; the browser then sends the receipt, if any.
     *
     * @return array{id: int}|null
     */
    public function submitGift(): ?array
    {
        $this->amount = Numerals::toWestern(trim($this->amount));
        $this->validate([
            'method' => ['required', Rule::enum(ContributionMethod::class)],
            'senderPhone' => ['nullable', 'string', 'max:30'],
            'amount' => ['required', 'string', 'max:20'],
            'transactionId' => ['required', 'string', 'max:60'],
            'donorName' => ['nullable', 'string', 'max:80'],
            'showName' => ['boolean'],
        ], [
            'amount.*' => __('contribute.amount_invalid'),
            'transactionId.*' => __('contribute.transaction_invalid'),
            'senderPhone.*' => __('contribute.phone_invalid'),
            'donorName.*' => __('admin.memorial.too_long'),
        ]);

        $method = ContributionMethod::from($this->method);
        $phone = null;
        if ($method === ContributionMethod::Bkash) {
            $phone = Phone::toE164($this->senderPhone);
            if ($phone === null) {
                throw ValidationException::withMessages(['senderPhone' => __('contribute.phone_invalid')]);
            }
        }

        $paisa = Money::toPaisa($this->amount);
        if ($paisa === null || $paisa < 100 || $paisa > self::MAX_TAKA * 100) {
            throw ValidationException::withMessages(['amount' => __('contribute.amount_invalid')]);
        }

        $transactionId = Str::upper((string) preg_replace('/\s+/u', '', Numerals::toWestern($this->transactionId)));
        if (preg_match('/^[A-Z0-9\-\/]{4,40}$/', $transactionId) !== 1) {
            throw ValidationException::withMessages(['transactionId' => __('contribute.transaction_invalid')]);
        }
        if ($this->transactionTaken($method, $transactionId)) {
            throw ValidationException::withMessages(['transactionId' => __('contribute.transaction_taken')]);
        }

        $limitKey = 'contribute:'.request()->ip();
        if (RateLimiter::tooManyAttempts($limitKey, self::MAX_PER_HOUR)) {
            throw ValidationException::withMessages(['limit' => __('contribute.too_many')]);
        }

        try {
            $gift = Contribution::query()->create([
                'memorial_id' => $this->memorialId !== null && Memorial::query()->whereKey($this->memorialId)->exists() ? $this->memorialId : null,
                'method' => $method,
                'sender_phone' => $phone,
                'amount_paisa' => $paisa,
                'transaction_id' => $transactionId,
                'donor_name' => filled(trim($this->donorName)) ? trim($this->donorName) : null,
                'show_name' => $this->showName && filled(trim($this->donorName)),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['transactionId' => __('contribute.transaction_taken')]);
        }

        RateLimiter::hit($limitKey, 3600);
        $this->contributionId = $gift->id;

        return ['id' => $gift->id];
    }

    /**
     * Give the browser an address for the receipt of the gift just sent; one receipt each.
     *
     * @return array{id?: int, url?: string, error?: string}
     */
    public function startFile(string $name, int $size, string $type): array
    {
        $gift = $this->openGift();
        $store = ClaimFiles::current();

        if ($gift === null || $store === null || $gift->receipt_path !== null) {
            return ['error' => __('contribute.receipt_failed')];
        }
        if (! in_array($type, ClaimFiles::TYPES, true)) {
            return ['error' => __('heirs.claim.file_type')];
        }
        if ($size < 1 || $size > ClaimFiles::MAX_BYTES) {
            return ['error' => __('heirs.claim.file_big', ['mb' => ClaimFiles::MAX_BYTES / 1024 / 1024])];
        }

        $gift->update([
            'receipt_disk' => $store,
            'receipt_path' => Contribution::RECEIPT_FOLDER.'/'.$gift->id.'/'.Str::random(40),
            'receipt_mime' => $type,
        ]);

        $upload = ClaimFiles::disk($store)->temporaryUploadUrl((string) $gift->receipt_path, now()->addMinutes(ClaimFiles::LINK_MINUTES), ['ContentType' => $type]);

        return ['id' => $gift->id, 'url' => $upload['url']];
    }

    /** The browser says the receipt is there: keep it only if it really is, within the limit. */
    public function finishFile(int $id): void
    {
        $gift = $this->openGift();
        if ($gift === null || $gift->id !== $id || $gift->receipt_path === null || $gift->receipt_uploaded_at !== null) {
            return;
        }

        $disk = ClaimFiles::disk((string) $gift->receipt_disk);
        $size = $disk->exists($gift->receipt_path) ? $disk->size($gift->receipt_path) : 0;

        if ($size < 1 || $size > ClaimFiles::MAX_BYTES) {
            $gift->deleteReceipt();

            return;
        }

        $gift->update(['receipt_uploaded_at' => now()]);
    }

    /** A receipt the browser could not send. */
    public function removeFile(int $id): void
    {
        $gift = $this->openGift();
        if ($gift !== null && $gift->id === $id && $gift->receipt_uploaded_at === null) {
            $gift->deleteReceipt();
        }
    }

    public function done(int $failed = 0): void
    {
        $this->reset(['method', 'senderPhone', 'amount', 'transactionId', 'donorName', 'showName', 'contributionId']);
        $this->resetValidation();
        session()->flash('status', __('contribute.sent').($failed > 0 ? ' '.__('contribute.receipt_some_failed') : ''));
        $this->redirectRoute('contribute');
    }

    public function render(): View
    {
        $bkashNumber = PaymentDetails::bkashNumber();

        return view('livewire.contribute-form', [
            'memorial' => $this->memorialId !== null ? Memorial::query()->find($this->memorialId) : null,
            'bkashNumber' => $bkashNumber !== null ? Phone::local($bkashNumber) : null,
            'bkashType' => PaymentDetails::bkashType(),
            'bankDetails' => PaymentDetails::bankDetails(),
            'filesOffered' => ClaimFiles::current() !== null,
        ]);
    }

    /** Has this transaction been reported already, by a gift not declined? */
    private function transactionTaken(ContributionMethod $method, string $transactionId): bool
    {
        return Contribution::query()->where('method', $method)->where('transaction_id', $transactionId)
            ->where('status', '!=', ContributionStatus::Declined)->exists();
    }

    /** The gift just sent from this form, still waiting and within the hour for its receipt. */
    private function openGift(): ?Contribution
    {
        if ($this->contributionId === null) {
            return null;
        }

        return Contribution::query()->pending()->whereKey($this->contributionId)
            ->where('created_at', '>=', now()->subMinutes(self::RECEIPT_WINDOW_MINUTES))
            ->first();
    }
}
