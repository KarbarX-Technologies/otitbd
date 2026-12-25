<?php

namespace App\Livewire;

use App\Enums\MediaStatus;
use App\Jobs\ProcessPersonPhoto;
use App\Models\Media;
use App\Models\Person;
use App\Models\PersonPhoto;
use App\Support\MediaLimits;
use App\Support\MediaStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The photo of one person in a family tree, seen by the family only. The browser works as on
 * MediaManager: start() gives an address, the file goes straight to storage, finish() checks it.
 * Every call checks again that this viewer may do it.
 *
 * For someone who has died and has only a name, the photo starts their family-only page.
 */
class PersonPhotoForm extends Component
{
    /** Photos one person may send in an hour, for anyone. */
    public const PER_HOUR = 20;

    #[Locked]
    public int $personId;

    /** A photo is being made; the screen opens again once it is there. */
    #[Locked]
    public bool $busy = false;

    /** What the screen has told the viewer: this photo starts a page. */
    #[Locked]
    public bool $startsPage = false;

    public function mount(Person $person): void
    {
        $this->startsPage = Gate::allows('makePage', $person);
        abort_unless($this->startsPage || Gate::allows('removePhoto', $person), 403);
        $this->personId = $person->id;
        $this->busy = $this->latest($person)?->status === MediaStatus::Processing;
    }

    /** @return array{id?: int, url?: string, error?: string} */
    public function start(string $kind, int $size, string $type): array
    {
        $person = $this->person($this->sending());
        $store = MediaStore::current();

        if ($store === null) {
            return ['error' => __('media.unavailable')];
        }
        if ($kind !== 'photo' || ! in_array($type, MediaManager::PHOTO_TYPES, true)) {
            return ['error' => __('media.bad_type')];
        }
        if ($size < 1 || $size > MediaLimits::photoMaxBytes()) {
            return ['error' => __('media.too_big', ['mb' => MediaLimits::all()['photo_max_mb']])];
        }
        if (! RateLimiter::attempt('person-photo:'.Auth::id(), self::PER_HOUR, fn () => true, 3600)) {
            return ['error' => __('tree.photo_wait')];
        }

        $photo = $person->photos()->create([
            'uploaded_by' => Auth::id(),
            'status' => MediaStatus::Uploading,
            'disk' => $store,
            'upload_path' => 'uploads/people/'.Str::random(40),
        ]);
        $upload = MediaStore::uploads($store)->temporaryUploadUrl(
            (string) $photo->upload_path,
            now()->addMinutes(MediaManager::UPLOAD_MINUTES),
            ['ContentType' => $type],
        );

        return ['id' => $photo->id, 'url' => $upload['url']];
    }

    /** The browser says the file is there: check it, then make the small copy in the background. */
    public function finish(int $id): void
    {
        $photo = $this->person($this->sending())->photos()->find($id);
        if ($photo === null || $photo->status !== MediaStatus::Uploading || $photo->upload_path === null) {
            return;
        }

        $uploads = MediaStore::uploads($photo->disk);
        $size = $uploads->exists($photo->upload_path) ? $uploads->size($photo->upload_path) : 0;
        if ($size < 1 || $size > MediaLimits::photoMaxBytes()) {
            $uploads->delete($photo->upload_path);
            $photo->update(['status' => MediaStatus::Failed, 'error' => $size < 1 ? Media::ERROR_MISSING : Media::ERROR_TOO_BIG, 'upload_path' => null]);

            return;
        }

        $photo->update(['status' => MediaStatus::Processing]);
        $this->busy = true;
        ProcessPersonPhoto::dispatch($photo->id, $this->startsPage);
    }

    /** Take the photo away, or an upload the browser gave up on. */
    public function remove(int $id): void
    {
        $person = Person::query()->findOrFail($this->personId);
        $photo = $person->photos()->find($id);
        $isOwnUpload = $photo?->status === MediaStatus::Uploading && $photo->uploaded_by === Auth::id();
        abort_unless(Gate::allows('removePhoto', $person) || ($isOwnUpload && Gate::allows($this->sending(), $person)), 403);
        $photo?->delete();

        if ($photo?->status === MediaStatus::Ready) {
            session()->flash('status', __('tree.photo_removed'));
            $this->redirectRoute('people.show', $person);
        }
    }

    public function render(): View
    {
        $person = $this->person($this->startsPage ? 'view' : 'removePhoto');
        $latest = $this->latest($person);

        if ($this->startsPage && $person->memorial_id !== null) {
            $this->busy = false;
            session()->flash('status', __($person->memorial?->owner_id === Auth::id() ? 'tree.photo_page_made' : 'tree.photo_page_exists'));
            $this->redirectRoute('people.show', $person);
        } elseif ($this->busy && $latest?->status !== MediaStatus::Processing) {
            $this->busy = false;
            if ($latest?->status === MediaStatus::Ready) {
                session()->flash('status', __('tree.photo_saved'));
                $this->redirectRoute('people.show', $person);
            }
        }

        return view('livewire.person-photo-form', [
            'photo' => $person->photo,
            'error' => $latest?->status === MediaStatus::Failed ? $latest->error : null,
            'mayAdd' => Gate::allows($this->sending(), $person),
            'mayRemove' => Gate::allows('removePhoto', $person),
            'offered' => MediaStore::current() !== null,
        ]);
    }

    private function sending(): string
    {
        return $this->startsPage ? 'makePage' : 'changePhoto';
    }

    private function person(string $ability): Person
    {
        $person = Person::query()->findOrFail($this->personId);
        Gate::authorize($ability, $person);

        return $person;
    }

    private function latest(Person $person): ?PersonPhoto
    {
        return $person->photos()->where('status', '!=', MediaStatus::Uploading)->latest('id')->first();
    }
}
