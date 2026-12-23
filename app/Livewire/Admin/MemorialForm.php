<?php

namespace App\Livewire\Admin;

use App\Actions\TransferMemorial;
use App\Enums\NotableField;
use App\Enums\TransferKind;
use App\Enums\Visibility;
use App\Livewire\Concerns\MemorialFields;
use App\Models\Memorial;
use App\Models\User;
use App\Support\Numerals;
use App\Support\Phone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * An admin enters or edits a memorial page by hand, for a family that asked for help, or a
 * বরেণ্য page (a field and its sources; such a page has no owner). Only admins set those.
 * A new page starts family-only; a living person's page can never be public without
 * their consent (checked here and again by Memorial::scopePubliclyListed).
 */
class MemorialForm extends Component
{
    use MemorialFields;

    #[Locked]
    public ?int $memorialId = null;

    public bool $isLiving = false;

    public bool $livingConsent = false;

    public string $fundedUntil = '';

    /** The owner's mobile number, or the confirmed email of someone who has an account. */
    public string $ownerPhone = '';

    /** Why the page moves, asked only when it already has an owner. */
    public string $transferReason = '';

    public string $notableField = '';

    /** One source per line: "title | https://link". */
    public string $sourcesText = '';

    public function mount(?Memorial $memorial = null): void
    {
        Gate::authorize('admin');

        if ($memorial === null || ! $memorial->exists) {
            return;
        }

        $this->memorialId = $memorial->id;
        $this->fillFields($memorial);
        $this->isLiving = $memorial->is_living;
        $this->livingConsent = $memorial->living_consent_at !== null;
        $this->fundedUntil = (string) $memorial->funded_until;
        $this->notableField = (string) $memorial->notable_field?->value;
        $this->sourcesText = collect($memorial->sources ?? [])->map(fn (array $source): string => $source['title'].' | '.$source['url'])->implode("\n");
        $owner = $memorial->owner;
        $this->ownerPhone = $owner?->phone !== null ? Phone::local($owner->phone) : (string) $owner?->email;
    }

    public function save(): void
    {
        Gate::authorize('admin');

        $this->fundedUntil = Numerals::toWestern(trim($this->fundedUntil));
        $fields = $this->validatedFields($this->isLiving, [
            'fundedUntil' => ['nullable', 'integer', 'between:2000,2200'],
            'ownerPhone' => ['nullable', 'string', 'max:255'],
            'transferReason' => ['nullable', 'string', 'max:1000'],
            'notableField' => ['nullable', Rule::enum(NotableField::class)],
            'sourcesText' => ['nullable', 'string', 'max:5000'],
        ], [
            'fundedUntil.*' => __('admin.memorial.year_invalid'),
        ]);

        if ($this->isLiving && $this->visibility === Visibility::Public->value && ! $this->livingConsent) {
            throw ValidationException::withMessages(['livingConsent' => __('admin.memorial.consent_needed')]);
        }

        $sources = $this->sources();
        if ($this->notableField !== '' && $sources === []) {
            throw ValidationException::withMessages(['sourcesText' => __('admin.memorial.sources_needed')]);
        }
        if ($this->notableField !== '' && filled($this->ownerPhone)) {
            throw ValidationException::withMessages(['ownerPhone' => __('admin.memorial.notable_no_owner')]);
        }

        $memorial = $this->memorialId !== null ? Memorial::query()->findOrFail($this->memorialId) : new Memorial;

        // Together, so a missing reason leaves no half-saved page and no new account.
        DB::transaction(function () use ($memorial, $fields, $sources): void {
            $owner = $this->owner();
            if ($memorial->owner_id !== null && $memorial->owner_id !== $owner?->id && blank($this->transferReason)) {
                throw ValidationException::withMessages(['transferReason' => __('admin.memorial.transfer_reason_required')]);
            }

            $memorial->fill([
                ...$fields,
                'is_living' => $this->isLiving,
                'living_consent_at' => $this->isLiving && $this->livingConsent ? ($memorial->living_consent_at ?? now()) : null,
                'funded_until' => $this->fundedUntil !== '' ? (int) $this->fundedUntil : null,
                'notable_field' => $this->notableField !== '' ? $this->notableField : null,
                'sources' => $sources !== [] ? $sources : null,
            ])->save();

            app(TransferMemorial::class)->handle($memorial, $owner, TransferKind::Admin, Auth::user(), filled($this->transferReason) ? trim($this->transferReason) : null);
        });

        session()->flash('status', __('admin.memorial.saved', ['name' => $memorial->name_bn]));

        // A new page nobody looks after yet opens again, for its photos.
        if ($memorial->wasRecentlyCreated && Gate::allows('manageMedia', $memorial)) {
            $this->redirectRoute('admin.memorials.edit', $memorial);

            return;
        }

        $this->redirectRoute('admin.memorials.index');
    }

    public function render(): View
    {
        $memorial = $this->memorialId !== null ? Memorial::query()->find($this->memorialId) : null;

        return view('livewire.admin.memorial-form', $this->areaOptions() + [
            'hasOwner' => $memorial?->owner_id !== null,
            // Shown only once the owner is gone: who could look after the page next.
            'nextOwners' => $memorial !== null && $memorial->owner_id === null
                ? $memorial->members()->active()->with('user')->get() : collect(),
        ]);
    }

    /**
     * The sources box as a list; each line is "title | link", and the link must be a web address.
     *
     * @return list<array{title: string, url: string}>
     */
    private function sources(): array
    {
        $sources = [];
        foreach (preg_split('/\R/u', trim($this->sourcesText), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            [$title, $url] = array_map(trim(...), array_pad(explode('|', $line, 2), 2, ''));
            if ($title === '' || preg_match('#^https?://#i', $url) !== 1 || filter_var($url, FILTER_VALIDATE_URL) === false) {
                throw ValidationException::withMessages(['sourcesText' => __('admin.memorial.source_invalid', ['line' => $line])]);
            }
            $sources[] = ['title' => $title, 'url' => $url];
        }

        return $sources;
    }

    /**
     * The owner by phone (a number that has never signed in gets an account to sign in to later),
     * or by an email its account has confirmed; an unconfirmed address could be anyone's.
     */
    private function owner(): ?User
    {
        if (blank($this->ownerPhone)) {
            return null;
        }

        if (str_contains($this->ownerPhone, '@')) {
            $owner = User::query()->where('email', mb_strtolower(trim($this->ownerPhone)))->whereNotNull('email_verified_at')->first();
            if ($owner === null) {
                throw ValidationException::withMessages(['ownerPhone' => __('admin.memorial.owner_email_unknown')]);
            }

            return $owner;
        }

        $phone = Phone::toE164($this->ownerPhone);
        if ($phone === null) {
            throw ValidationException::withMessages(['ownerPhone' => __('auth.phone_invalid')]);
        }

        return User::query()->firstOrCreate(['phone' => $phone]);
    }
}
