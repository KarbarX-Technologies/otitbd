<?php

namespace App\Livewire;

use App\Enums\DatePrecision;
use App\Enums\DeathReportStatus;
use App\Models\DeathReport;
use App\Models\DeathReportFile;
use App\Models\User;
use App\Support\ClaimFiles;
use App\Support\Phone;
use App\Support\TypedDate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A claim from someone not named as an heir: a living person (with their own page here) has
 * died. The claimant cannot see that page, and the answer never says whether one exists. They
 * send the person's name and phone, the date, and papers or photos; the browser sends each
 * file straight to private storage. An admin finds the page and decides.
 */
class ClaimForm extends Component
{
    /** Waiting claims one person may have at a time. */
    public const MAX_WAITING = 3;

    /** How long after sending a claim its files may still be added. */
    private const FILES_WINDOW_MINUTES = 60;

    public string $personName = '';

    public string $personPhone = '';

    public string $relation = '';

    public string $deathPrecision = 'day';

    public string $deathValue = '';

    public string $note = '';

    /** The claim just sent, whose files the browser is adding. */
    #[Locked]
    public ?int $claimId = null;

    /**
     * Check and save the claim; the browser then sends its files.
     *
     * @return array{id: int}|null
     */
    public function submitClaim(): ?array
    {
        $user = $this->claimant();

        $this->validate([
            'personName' => ['required', 'string', 'max:120'],
            'personPhone' => ['required', 'string', 'max:30'],
            'relation' => ['nullable', 'string', 'max:80'],
            'deathPrecision' => ['required', Rule::enum(DatePrecision::class)],
            'note' => ['nullable', 'string', 'max:2000'],
        ], [
            'personName.required' => __('heirs.claim.name_required'),
            'personPhone.required' => __('heirs.phone_required'),
            'personPhone.max' => __('heirs.phone_invalid'),
            '*.max' => __('admin.memorial.too_long'),
        ]);

        $phone = Phone::toE164($this->personPhone);
        if ($phone === null) {
            throw ValidationException::withMessages(['personPhone' => __('heirs.phone_invalid')]);
        }
        if ($phone === $user->phone) {
            throw ValidationException::withMessages(['personPhone' => __('heirs.claim.phone_own')]);
        }
        $death = TypedDate::parse($this->deathPrecision, $this->deathValue, 'deathValue');

        $waiting = DeathReport::query()->where('reporter_id', $user->id)->where('is_claim', true)
            ->where('status', DeathReportStatus::Pending)->count();
        if ($waiting >= self::MAX_WAITING) {
            throw ValidationException::withMessages(['personName' => __('heirs.claim.too_many', ['count' => self::MAX_WAITING])]);
        }

        $claim = DeathReport::query()->create([
            'reporter_id' => $user->id,
            'is_claim' => true,
            'claimed_name' => trim($this->personName),
            'claimed_phone' => $phone,
            'relation' => filled($this->relation) ? trim($this->relation) : null,
            'death_date' => $death,
            'death_precision' => $this->deathPrecision,
            'note' => filled($this->note) ? trim($this->note) : null,
        ]);
        $this->claimId = $claim->id;

        return ['id' => $claim->id];
    }

    /**
     * Make a row for one file of the claim just sent and give the browser an address for it.
     *
     * @return array{id?: int, url?: string, error?: string}
     */
    public function startFile(string $name, int $size, string $type): array
    {
        $claim = $this->openClaim();
        $store = ClaimFiles::current();

        if ($claim === null || $store === null) {
            return ['error' => __('heirs.claim.file_failed')];
        }
        if (! in_array($type, ClaimFiles::TYPES, true)) {
            return ['error' => __('heirs.claim.file_type')];
        }
        if ($size < 1 || $size > ClaimFiles::MAX_BYTES) {
            return ['error' => __('heirs.claim.file_big', ['mb' => ClaimFiles::MAX_BYTES / 1024 / 1024])];
        }
        if ($claim->files()->count() >= ClaimFiles::MAX_FILES) {
            return ['error' => __('heirs.claim.file_many', ['count' => ClaimFiles::MAX_FILES])];
        }

        $file = $claim->files()->create([
            'disk' => $store,
            'path' => ClaimFiles::FOLDER.'/'.$claim->id.'/'.Str::random(40),
            'name' => Str::limit(basename(str_replace('\\', '/', $name)), 190, ''),
            'mime' => $type,
        ]);

        $upload = ClaimFiles::disk($store)->temporaryUploadUrl($file->path, now()->addMinutes(ClaimFiles::LINK_MINUTES), ['ContentType' => $type]);

        return ['id' => $file->id, 'url' => $upload['url']];
    }

    /** The browser says the file is there: keep it only if it really is, within the limit. */
    public function finishFile(int $id): void
    {
        $file = $this->claimFile($id);
        if ($file === null || $file->uploaded_at !== null) {
            return;
        }

        $disk = ClaimFiles::disk($file->disk);
        $size = $disk->exists($file->path) ? $disk->size($file->path) : 0;

        if ($size < 1 || $size > ClaimFiles::MAX_BYTES) {
            $file->delete();

            return;
        }

        $file->update(['uploaded_at' => now(), 'size_bytes' => $size]);
    }

    /** A file the browser could not send. */
    public function removeFile(int $id): void
    {
        $file = $this->claimFile($id);
        if ($file !== null && $file->uploaded_at === null) {
            $file->delete();
        }
    }

    /** All sent: the same answer whatever the claim names. */
    public function done(int $failed = 0): void
    {
        $this->reset();
        $this->resetValidation();
        session()->flash('status', __('heirs.claim.sent').($failed > 0 ? ' '.__('heirs.claim.some_failed') : ''));
        $this->redirectRoute('my.heir');
    }

    public function render(): View
    {
        $user = Auth::user();

        return view('livewire.claim-form', [
            'canClaim' => $user !== null && $user->phone !== null && $user->phone_verified_at !== null,
            'filesOffered' => ClaimFiles::current() !== null,
            'waitingClaims' => $user === null ? collect() : DeathReport::query()->where('reporter_id', $user->id)
                ->where('is_claim', true)->where('status', DeathReportStatus::Pending)->latest('id')->get(['id', 'claimed_name']),
        ]);
    }

    /** Signed in with a confirmed phone: a claim must come from someone we can reach. */
    private function claimant(): User
    {
        $user = Auth::user();
        abort_unless($user !== null && $user->phone !== null && $user->phone_verified_at !== null, 403);

        return $user;
    }

    /** The claim just sent by this person, still waiting and within the hour for its files. */
    private function openClaim(): ?DeathReport
    {
        if ($this->claimId === null) {
            return null;
        }

        return DeathReport::query()->whereKey($this->claimId)
            ->where('reporter_id', $this->claimant()->id)->where('is_claim', true)
            ->where('status', DeathReportStatus::Pending)
            ->where('created_at', '>=', now()->subMinutes(self::FILES_WINDOW_MINUTES))
            ->first();
    }

    private function claimFile(int $id): ?DeathReportFile
    {
        return $this->openClaim()?->files()->whereKey($id)->first();
    }
}
