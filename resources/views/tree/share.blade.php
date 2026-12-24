{{-- Sending the tree to someone outside the family. What may be sent is decided by FamilyTree::shareUrl(). --}}
@php
    $shareUrl = $tree->shareUrl();
    $canInvite = ($tree->page->visibility === \App\Enums\Visibility::Family || $tree->page->isOwnPageWhileAlive()) && $tree->viewer?->can('invite', $tree->page);
    $button = 'inline-flex min-h-13 w-full items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
@endphp
@if (($tree->hasRelatives() || $tree->page->isOwnPageWhileAlive()) && ($tree->isOpenToGuests() || $canInvite))
    <details class="glass sheet w-full max-w-130 self-center">
        <summary class="min-h-11 cursor-pointer font-medium text-ink">{{ __('tree.share') }}</summary>
        <div class="flex flex-col gap-4 pt-2">
            @if ($shareUrl)
                <a href="https://wa.me/?text={{ rawurlencode(__('tree.share_text', ['of' => \App\Support\Kinship::possessive($tree->page->name)]).' '.$shareUrl) }}" target="_blank" rel="noopener noreferrer" class="{{ $button }}">{{ __('tree.share_send') }}</a>
                <label class="flex flex-col gap-1.5 text-label font-medium text-ink">{{ __('tree.share_address') }}
                    <input type="text" readonly value="{{ $shareUrl }}" onfocus="this.select()" class="min-h-12 w-full rounded-field border border-line bg-surface-raised px-4 text-ui font-normal text-ink">
                </label>
                {{-- Only for the family: a guest is not told that anyone is missing. --}}
                @if ($tree->isFamily())
                    <p class="text-meta leading-[1.6]">{{ __('tree.share_guests') }}</p>
                @endif
                @if ($tree->page->visibility === \App\Enums\Visibility::Link)
                    <p class="text-meta leading-[1.6]">{{ __('tree.share_link_only') }}</p>
                @endif
            @elseif ($canInvite)
                <p class="leading-[1.7]">{{ __('tree.share_family_only') }}</p>
                <a href="{{ route('memorials.members', $tree->page) }}" class="{{ $button }}">{{ __('family.invite') }}</a>
            @else
                <p class="leading-[1.7]">{{ __('tree.share_empty') }}</p>
            @endif
        </div>
    </details>
@endif
