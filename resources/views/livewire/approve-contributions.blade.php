@php
    use App\Enums\Audience;
    use App\Enums\MediaKind;

    $main = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-4 text-ui font-medium text-surface-raised hover:bg-sage-dark';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui font-medium text-sage hover:bg-sage-tint';
    $quiet = 'min-h-11 cursor-pointer self-center text-ui text-muted underline underline-offset-4 hover:text-ink';
@endphp
<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-1 text-center">
        <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('family.approve_title') }}</h1>
        <p class="leading-[1.7]">{{ $memorial->name }}</p>
    </div>

    @if ($media->isEmpty() && $stories->isEmpty())
        <p class="glass sheet text-center leading-[1.7]">{{ __('family.approve_none') }}</p>
    @else
        <p class="rounded-card bg-sage-tint p-4 leading-[1.7]">{{ __('family.approve_consent') }}</p>

        @foreach ($media as $item)
            @php($by = __('family.given_by', ['name' => $names[$item->uploaded_by] ?? ($item->uploader?->name ?: __('family.someone'))]))
            <article wire:key="media-{{ $item->id }}" class="glass sheet flex flex-col gap-3">
                @if ($item->kind === MediaKind::Video)
                    <video controls playsinline preload="none" poster="{{ $item->thumbUrl() }}" src="{{ $item->url() }}" aria-label="{{ $item->caption ?? $by }}" class="max-h-[70vh] w-full rounded-card bg-black object-contain"></video>
                @else
                    <img src="{{ $item->url() }}" alt="{{ $item->caption ?? $by }}" loading="lazy" width="{{ $item->width }}" height="{{ $item->height }}" class="h-auto w-full rounded-card">
                @endif
                @if ($item->caption)<p class="leading-[1.7]">{{ $item->caption }}</p>@endif
                <p class="text-meta text-muted">{{ $by }}</p>
                @error('media-'.$item->id) <p role="alert" class="text-meta leading-[1.6] text-gold">{{ $message }}</p> @enderror
                <div class="grid grid-cols-2 gap-2.5">
                    <button type="button" wire:click="decide('media', {{ $item->id }}, 'everyone', '{{ $item->fingerprint() }}')" class="{{ $main }}">{{ __('family.approve_everyone') }}</button>
                    <button type="button" wire:click="decide('media', {{ $item->id }}, 'family')" class="{{ $outline }}">{{ __('family.approve_family') }}</button>
                </div>
                <button type="button" wire:click="remove('media', {{ $item->id }})" wire:confirm="{{ __('family.approve_remove_confirm') }}" class="{{ $quiet }}">{{ __('family.approve_remove') }}</button>
            </article>
        @endforeach

        @foreach ($stories as $story)
            <article wire:key="story-{{ $story->id }}" class="glass sheet flex flex-col gap-3">
                <p class="leading-[1.85] break-words">{!! nl2br(e($story->body), false) !!}</p>
                <p class="text-meta text-muted">{{ $story->signature(true) }} · {{ __($story->show_name ? 'family.approve_named' : 'family.approve_unnamed') }}</p>
                @error('story-'.$story->id) <p role="alert" class="text-meta leading-[1.6] text-gold">{{ $message }}</p> @enderror
                <div class="grid grid-cols-2 gap-2.5">
                    <button type="button" wire:click="decide('story', {{ $story->id }}, 'everyone', '{{ $story->fingerprint() }}')" class="{{ $main }}">{{ __('family.approve_everyone') }}</button>
                    <button type="button" wire:click="decide('story', {{ $story->id }}, 'family')" class="{{ $outline }}">{{ __('family.approve_family') }}</button>
                </div>
                <button type="button" wire:click="remove('story', {{ $story->id }})" wire:confirm="{{ __('family.approve_remove_confirm') }}" class="{{ $quiet }}">{{ __('family.approve_remove') }}</button>
            </article>
        @endforeach

        @if ($media->count() + $stories->count() > 1)
            <button type="button" wire:click="approveAll({{ Js::from($media->mapWithKeys(fn ($item) => [$item->id => $item->fingerprint()])) }}, {{ Js::from($stories->mapWithKeys(fn ($story) => [$story->id => $story->fingerprint()])) }})" class="{{ $main }}">{{ __('family.approve_all') }}</button>
        @endif
    @endif

    @if ($decided->isNotEmpty())
        <section class="glass sheet flex flex-col gap-3" aria-labelledby="decided-heading">
            <h2 id="decided-heading" class="font-serif text-xl font-medium text-ink">{{ __('family.approve_stories') }}</h2>
            <ul class="flex flex-col divide-y divide-line">
                @foreach ($decided as $story)
                    @php($next = $story->audience === Audience::Everyone ? 'family' : 'everyone')
                    <li wire:key="decided-{{ $story->id }}" class="flex flex-col gap-2 py-4">
                        <p class="leading-[1.8] break-words">{!! nl2br(e($story->body), false) !!}</p>
                        <p class="text-meta text-muted">{{ $story->signature(true) }} · {{ __($next === 'family' ? 'family.now_everyone' : 'family.family_only') }}</p>
                        <div class="flex flex-wrap items-center gap-x-5">
                            <button type="button" wire:click="decide('story', {{ $story->id }}, '{{ $next }}', '{{ $story->fingerprint() }}')" class="min-h-11 cursor-pointer text-ui font-medium text-sage underline underline-offset-4">{{ __('family.approve_'.$next) }}</button>
                            <button type="button" wire:click="remove('story', {{ $story->id }})" wire:confirm="{{ __('family.approve_remove_confirm') }}" class="{{ $quiet }}">{{ __('family.approve_remove') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    <a href="{{ route('memorials.show', $memorial) }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
</div>
