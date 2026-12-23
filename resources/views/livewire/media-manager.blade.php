@php
    $label = 'text-label font-medium text-ink';
    $hint = 'text-meta leading-[1.6] text-muted';
    $error = 'text-meta leading-[1.6] text-gold';
    $field = 'h-11 w-full rounded-field border border-field bg-surface-raised px-3 text-ui text-ink hover:border-sage-mid';
    $outline = 'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint';
@endphp
<section class="flex flex-col gap-5 border-t border-line pt-8 first:border-t-0 first:pt-0" aria-labelledby="media-heading"
    @if ($busy) wire:poll.4s @endif>
    <div class="flex flex-col gap-2">
        <h2 id="media-heading" class="font-serif text-2xl font-medium text-ink">{{ __('media.heading') }}</h2>
        <p class="max-w-[60ch] leading-[1.7]">{{ __('media.intro') }}</p>
    </div>

    @if ($offered)
        <div x-data="mediaUpload({{ Js::from(['failed' => __('media.send_failed'), 'sending' => __('media.sending')]) }})" class="flex flex-col gap-3">
            <label class="inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark focus-within:outline-2 focus-within:outline-gold md:w-auto md:self-start">
                {{ __($videoOffered ? 'media.pick' : 'media.pick_photos') }}
                <input type="file" accept="{{ $videoOffered ? 'image/*,video/*' : 'image/*' }}" multiple class="sr-only" x-on:change="pick($event)">
            </label>
            <p class="{{ $hint }}">@digits(__('media.limits', ['mb' => $limits['photo_max_mb'], 'count' => $limits['photos_per_page']]))
                @if ($videoOffered)
                    <br>@digits(__('media.video_limits', ['mb' => $limits['video_max_mb'], 'minutes' => $limits['video_max_minutes'], 'count' => $limits['videos_per_page']]))
                @endif
            </p>

            <ul class="flex flex-col gap-2" aria-live="polite">
                <template x-for="item in items" :key="item.key">
                    <li class="flex flex-col gap-1 rounded-card border border-line bg-surface px-4 py-3">
                        <span class="truncate text-ui text-ink" x-text="item.name"></span>
                        <span x-show="!item.error" class="{{ $hint }}" x-text="text.sending + ' ' + item.percent + '%'"></span>
                        <span x-show="item.error" class="{{ $error }}" x-text="item.error"></span>
                    </li>
                </template>
            </ul>
        </div>
    @else
        <p class="{{ $hint }}">{{ __('media.unavailable') }}</p>
    @endif

    @if ($media->isEmpty())
        <p class="{{ $hint }}">{{ __('media.empty') }}</p>
    @else
        <ul class="grid grid-cols-2 gap-4 md:grid-cols-3">
            @foreach ($media as $item)
                <li wire:key="media-{{ $item->id }}" class="flex min-w-0 flex-col gap-2">
                    <div class="relative aspect-square overflow-hidden rounded-card bg-sage-tint">
                        @if ($item->status === \App\Enums\MediaStatus::Ready)
                            <img src="{{ $item->thumbUrl() }}" alt="@digits(__($item->kind === \App\Enums\MediaKind::Video ? 'media.video_alt' : 'media.photo_alt', ['number' => $loop->iteration]))" loading="lazy" class="size-full object-cover"
                                width="{{ $item->width }}" height="{{ $item->height }}">
                            @if ($item->kind === \App\Enums\MediaKind::Video)
                                <span class="absolute bottom-2 left-2 rounded-field bg-ink/75 px-2 py-0.5 text-label text-surface-raised">@digits(__('media.video_length', ['length' => intdiv((int) $item->duration_seconds, 60).':'.str_pad((string) ((int) $item->duration_seconds % 60), 2, '0', STR_PAD_LEFT)]))</span>
                            @endif
                        @elseif ($item->status === \App\Enums\MediaStatus::Processing)
                            <p class="flex size-full items-center justify-center p-3 text-center {{ $hint }}">{{ __('media.processing') }}</p>
                        @else
                            <p class="flex size-full items-center justify-center p-3 text-center {{ $error }}">{{ __('media.error.'.$item->error) }}</p>
                        @endif
                    </div>

                    @if ($item->status === \App\Enums\MediaStatus::Ready)
                        <form wire:submit="saveCaption({{ $item->id }})" class="flex flex-col gap-1.5">
                            <label for="caption-{{ $item->id }}" class="sr-only">{{ __('media.caption') }}</label>
                            <input id="caption-{{ $item->id }}" type="text" maxlength="200" wire:model="captions.{{ $item->id }}" placeholder="{{ __('media.caption') }}" class="{{ $field }}">
                            @error('captions.'.$item->id) <p class="{{ $error }}">@digits($message)</p> @enderror
                            <button type="submit" class="{{ $outline }}">{{ __('media.caption_save') }}</button>
                        </form>
                    @endif

                    @if ($shared && $item->status === \App\Enums\MediaStatus::Ready)
                        <p class="{{ $hint }}">{{ __($item->audience === \App\Enums\Audience::Everyone ? 'family.now_everyone' : 'family.family_only') }}</p>
                        @if ($manages)
                            @php($next = $item->audience === \App\Enums\Audience::Everyone ? 'family' : 'everyone')
                            <button type="button" wire:click="setAudience({{ $item->id }}, '{{ $next }}')" class="{{ $outline }}">{{ __('family.approve_'.$next) }}</button>
                        @endif
                    @endif

                    <button type="button" wire:click="remove({{ $item->id }})" wire:confirm="{{ __('media.remove_confirm') }}"
                        class="min-h-11 cursor-pointer text-ui text-muted underline underline-offset-4 hover:text-ink">{{ __('media.remove') }}</button>
                </li>
            @endforeach
        </ul>
    @endif
</section>
