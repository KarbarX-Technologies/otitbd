<?php

namespace App\Livewire\Admin;

use App\Support\R2;
use App\Support\Settings;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Throwable;

/**
 * An admin saves the Cloudflare R2 connection: the account, an API key (encrypted; never
 * shown back, left empty it stays as saved), the public media bucket and its address,
 * and a separate private bucket for backups. Two buttons check that each bucket works.
 */
class R2Form extends Component
{
    public string $account = '';

    public string $key = '';

    public string $secret = '';

    public string $mediaBucket = '';

    public string $publicUrl = '';

    public string $backupBucket = '';

    public function mount(): void
    {
        Gate::authorize('admin');

        $this->account = (string) Settings::get('r2.account');
        $this->mediaBucket = (string) Settings::get('r2.media_bucket');
        $this->publicUrl = (string) Settings::get('r2.public_url');
        $this->backupBucket = (string) Settings::get('r2.backup_bucket');
    }

    public function save(): void
    {
        Gate::authorize('admin');

        $bucket = ['required', 'string', 'regex:/\A[a-z0-9][a-z0-9-]{1,61}[a-z0-9]\z/'];
        $hasKeys = Settings::secret('r2.key') !== null;
        $this->validate([
            'account' => ['required', 'regex:/\A[a-f0-9]{32}\z/i'],
            'key' => [$hasKeys ? 'nullable' : 'required', 'string', 'max:200'],
            'secret' => [$hasKeys ? 'nullable' : 'required', 'required_with:key', 'string', 'max:200'],
            'mediaBucket' => $bucket,
            'publicUrl' => ['required', 'url:https', 'max:200'],
            'backupBucket' => [...$bucket, Rule::notIn([$this->mediaBucket])],
        ], [
            'account.*' => __('admin.r2.account_invalid'),
            'key.*' => __('admin.r2.keys_required'),
            'secret.*' => __('admin.r2.keys_required'),
            'mediaBucket.*' => __('admin.r2.bucket_invalid'),
            'publicUrl.*' => __('admin.r2.url_invalid'),
            'backupBucket.not_in' => __('admin.r2.backup_not_media'),
            'backupBucket.*' => __('admin.r2.bucket_invalid'),
        ]);

        Settings::set('r2.account', strtolower($this->account));
        Settings::set('r2.media_bucket', $this->mediaBucket);
        Settings::set('r2.public_url', rtrim($this->publicUrl, '/'));
        Settings::set('r2.backup_bucket', $this->backupBucket);
        if (trim($this->key) !== '') {
            Settings::setSecret('r2.key', trim($this->key));
            Settings::setSecret('r2.secret', trim($this->secret));
        }

        session()->flash('status', __('admin.r2.saved'));
        $this->redirectRoute('admin.integrations');
    }

    /** Store a tiny file in the media bucket, open it from the public address, delete it. */
    public function testMedia(): void
    {
        Gate::authorize('admin');

        $this->check(R2::media(), function (string $path, string $word): ?string {
            $response = Http::timeout(15)->get(rtrim((string) Settings::get('r2.public_url'), '/').'/'.$path);

            return $response->successful() && trim($response->body()) === $word ? null : __('admin.r2.media_not_public');
        });
    }

    /** Store a tiny file in the backup bucket, read it back, delete it. */
    public function testBackups(): void
    {
        Gate::authorize('admin');

        $this->check(R2::backups(), fn (string $path, string $word): ?string => null);
    }

    /** @param  callable(string, string): ?string  $verify */
    private function check(?Filesystem $disk, callable $verify): void
    {
        if ($disk === null) {
            $this->addError('r2', __('admin.r2.not_set'));

            return;
        }

        $path = 'check/'.Str::random(16).'.txt';
        $word = Str::random(24);

        try {
            $disk->put($path, $word);
            $problem = $disk->get($path) === $word ? $verify($path, $word) : __('admin.r2.read_back_failed');
        } catch (Throwable $e) {
            $problem = __('admin.r2.test_failed', ['reason' => Str::limit($e->getMessage(), 160)]);
        } finally {
            try {
                $disk->delete($path);
            } catch (Throwable) {
                // One tiny text file left behind: no harm.
            }
        }

        if ($problem !== null) {
            $this->addError('r2', $problem);

            return;
        }

        session()->flash('status', __('admin.r2.test_ok'));
        $this->redirectRoute('admin.integrations');
    }

    public function render(): View
    {
        return view('livewire.admin.r2-form', ['hasKeys' => Settings::secret('r2.key') !== null]);
    }
}
