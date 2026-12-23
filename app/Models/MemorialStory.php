<?php

namespace App\Models;

use App\Enums\Audience;
use Database\Factories\MemorialStoryFactory;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One relative's memory of the person, shown under the main story. The family always sees who
 * wrote it; the public only when the writer ticked that.
 *
 * @property int $id
 * @property int $memorial_id
 * @property int|null $user_id
 * @property string $body
 * @property string|null $author_name
 * @property string|null $author_relation
 * @property bool $show_name
 * @property Audience $audience
 */
#[Unguarded]
class MemorialStory extends Model
{
    /** @use HasFactory<MemorialStoryFactory> */
    use HasFactory;

    public const MAX_LENGTH = 5000;

    /**
     * Everything for the page's family, else only what is for everyone. As Media::visibleTo.
     *
     * @param  Builder<MemorialStory>  $query
     * @return Builder<MemorialStory>
     */
    public function scopeVisibleTo(Builder $query, ?User $user, Memorial $memorial): Builder
    {
        return $memorial->isFamily($user) ? $query : $query->where('audience', Audience::Everyone);
    }

    /** "Name, relation", or "a family member" when the name may not be shown or is not known. */
    public function signature(bool $forFamily): string
    {
        if (blank($this->author_name) || (! $forFamily && ! $this->show_name)) {
            return (string) __('family.someone');
        }

        return implode(', ', array_filter([$this->author_name, $this->author_relation]));
    }

    /** Of what everyone would read, so an owner approves only what they saw. */
    public function fingerprint(): string
    {
        return hash('sha256', ($this->show_name ? '1' : '0').$this->body);
    }

    /** @return BelongsTo<Memorial, $this> */
    public function memorial(): BelongsTo
    {
        return $this->belongsTo(Memorial::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['show_name' => 'boolean', 'audience' => Audience::class];
    }
}
